#!/bin/bash
# ==============================================================================
# Zuluhotel Omega Docker Wiki Synchronizer Script - Complete Namespace Purge
# ==============================================================================

OUTPUT_DIR="$HOME/git/zuluhotel_omega_wiki/scripts/output"
HOST_STAGE_DIR="$HOME/wiki_import"
CONTAINER_NAME="zuluhotelomega-wiki"
CONTAINER_TARGET_DIR="/var/www/html/maintenance/wiki_import"

if [ ! -f "$OUTPUT_DIR/current_npcs.list" ]; then
    echo "❌ Error: output/current_npcs.list is missing. Run the python parser first."
    exit 1
fi

echo "🧽 Auditing database namespaces to sweep away legacy duplicates..."

# 1. Direct database erasure for any titles containing 'Category' in main namespace OR category namespace
# 2. Clears legacy pages ending with numerical variations (e.g., Centaur1) out of main namespace
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php < /dev/null > /dev/null 2>&1 <<EOF
DELETE FROM page WHERE (page_namespace = 14 AND page_title LIKE 'Category%');
DELETE FROM page WHERE (page_namespace = 0 AND page_title LIKE 'Category%');
DELETE FROM page WHERE (page_namespace = 0 AND page_title REGEXP '[a-zA-Z]+[0-9]+$');
EOF

echo "📦 Transferring pristine datasets directly into Container workspace..."
rm -rf "$HOST_STAGE_DIR"
mkdir -p "$HOST_STAGE_DIR/articles"
mkdir -p "$HOST_STAGE_DIR/categories"

# Isolate normal NPC articles and category files
cp "$OUTPUT_DIR"/*.txt "$HOST_STAGE_DIR/articles/" 2>/dev/null || true

# Move 'Category:' files over to their separate category layout dir
# We temporarily strip out the literal colon during host file moves to protect system paths
for file in "$HOST_STAGE_DIR/articles"/Category:*.txt; do
    [ -e "$file" ] || continue
    base=$(basename "$file")
    clean_name=${base#Category:}
    mv "$file" "$HOST_STAGE_DIR/categories/$clean_name"
done

sudo docker exec -i "$CONTAINER_NAME" rm -rf "$CONTAINER_TARGET_DIR"
sudo docker cp "$HOST_STAGE_DIR" "${CONTAINER_NAME}:$CONTAINER_TARGET_DIR"

echo "📥 Launching NPC profiles execution matrix..."
sudo docker exec -u www-data -i "$CONTAINER_NAME" \
    php /var/www/html/maintenance/run.php importTextFiles \
    --prefix "" \
    --overwrite \
    "$CONTAINER_TARGET_DIR/articles"/*.txt > /dev/null

echo "📥 Injecting clean category layouts..."
# FIX: Inject files into the Category namespace (14) using the explicit --prefix flag to prevent double-prefix issues
sudo docker exec -u www-data -i "$CONTAINER_NAME" \
    php /var/www/html/maintenance/run.php importTextFiles \
    --prefix "Category:" \
    --overwrite \
    "$CONTAINER_TARGET_DIR/categories"/*.txt > /dev/null

echo "🔄 Executing Category link updates and structural syncs..."
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php refreshLinks --namespace 14 > /dev/null

echo "⚙️ Flushing backlogged system jobs..."
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php runJobs > /dev/null

echo "🚀 Evicting cache layers to live-update layouts..."
echo "Main Page" | sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php purgePage > /dev/null
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php --query "TRUNCATE TABLE parsercache;" < /dev/null > /dev/null 2>&1 || true
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php --query "TRUNCATE TABLE objectcache;" < /dev/null > /dev/null 2>&1 || true

echo "✅ Clean database synchronization complete!"
