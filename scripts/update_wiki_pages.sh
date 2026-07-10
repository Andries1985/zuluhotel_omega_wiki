#!/bin/bash
# ==============================================================================
# Zuluhotel Omega Docker Wiki Synchronizer Script - Fast Non-Blocking Execution
# ==============================================================================

OUTPUT_DIR="$HOME/git/zuluhotel_omega_wiki/scripts/output"
HOST_STAGE_DIR="$HOME/wiki_import"
CONTAINER_NAME="zuluhotelomega-wiki"
CONTAINER_TARGET_DIR="/var/www/html/maintenance/wiki_import"

# Guard check: guarantee compiled baseline text files exist before executing transfers
if [ ! -f "$OUTPUT_DIR/current_npcs.list" ]; then
    echo "❌ Error: output/current_npcs.list is missing. Run the python parser first."
    exit 1
fi

echo "🧽 Auditing database namespaces to sweep away legacy duplicates and tracking artifacts..."

# 1. Direct SQL execution layout to wipe out broken duplicate prefixes, variation trails,
# and clear out any old references from the structural category mapping tables.
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php < /dev/null > /dev/null 2>&1 <<EOF
DELETE FROM page WHERE (page_namespace = 14 AND page_title LIKE 'Category%');
DELETE FROM page WHERE (page_namespace = 0 AND page_title LIKE 'Category%');
DELETE FROM page WHERE (page_namespace = 0 AND page_title REGEXP '[a-zA-Z]+[0-9]+$');
DELETE FROM page WHERE (page_namespace = 0 AND LOWER(page_title) IN ('current_npcs.list', 'current_npcs', 'current_npcs.txt', 'current_total_manifest.tmp', 'to_delete.list', 'to_delete.txt', 'to_delete', 'current_total_manifest'));
EOF

# 2. TARGETED MEDIAWIKI DELETION BATCH
echo "🧹 Triggering absolute deleteBatch for the 11 legacy text pages..."
TMP_DEL=$(mktemp)
cat << 'EOF' > "$TMP_DEL"
Npcs
Ratmen
Vanity Donator Horse
Vanity Donator Llama
Vanity Donator Ostard
Vanity Giant Beetle
Vanity Hai Riyo
Vanity Ki-Rin
Vanity Polar Bear
Vanity Raptalon
Vanity Storm Wolf
EOF

sudo docker cp "$TMP_DEL" "${CONTAINER_NAME}:/tmp/targeted_deletions.list"
sudo docker exec -i "$CONTAINER_NAME" chmod 644 /tmp/targeted_deletions.list
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php deleteBatch /tmp/targeted_deletions.list > /dev/null || true
sudo docker exec -i "$CONTAINER_NAME" rm -f /tmp/targeted_deletions.list
rm -f "$TMP_DEL"

echo "📦 Transferring pristine datasets directly into Container workspace..."
rm -rf "$HOST_STAGE_DIR"
mkdir -p "$HOST_STAGE_DIR/articles"
mkdir -p "$HOST_STAGE_DIR/categories"

for filepath in "$OUTPUT_DIR"/*.txt; do
    [ -e "$filepath" ] || continue
    filename=$(basename "$filepath")
    
    if [[ "$filename" == *.list || "$filename" == *.tmp || "$filename" == *delete* || "$filename" == current_npcs* ]]; then
        continue
    fi
    
    if [[ "$filename" == Category:* ]]; then
        clean_cat_name=${filename#Category:}
        cp "$filepath" "$HOST_STAGE_DIR/categories/$clean_cat_name"
    else
        cp "$filepath" "$HOST_STAGE_DIR/articles/"
    fi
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
sudo docker exec -u www-data -i "$CONTAINER_NAME" \
    php /var/www/html/maintenance/run.php importTextFiles \
    --prefix "Category:" \
    --overwrite \
    "$CONTAINER_TARGET_DIR/categories"/*.txt > /dev/null

# REVISED: Category link updates without the --quick flag
echo "🔄 Executing Category link updates and structural syncs..."
# Running specific namespace refreshes without unsupported flags
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php refreshLinks.php --namespace 14
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php refreshLinks.php --namespace 0

echo "⚙️ Flushing backlogged system jobs..."
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php runJobs > /dev/null

echo "🚀 Evicting cache layers to live-update layouts..."
echo "Main Page" | sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php purgePage > /dev/null
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php --query "TRUNCATE TABLE parsercache;" < /dev/null > /dev/null 2>&1 || true
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php --query "TRUNCATE TABLE objectcache;" < /dev/null > /dev/null 2>&1 || true

echo "✅ Clean database synchronization complete!"
