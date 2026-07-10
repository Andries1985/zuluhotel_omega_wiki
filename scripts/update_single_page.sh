#!/usr/bin/env bash
# ==============================================================================
# Zuluhotel Omega Docker Wiki Synchronizer - Single Page Deployment Variant
# ==============================================================================

set -e

OUTPUT_DIR="$HOME/git/zuluhotel_omega_wiki/scripts/output"
HOST_STAGE_DIR="$HOME/wiki_import_single"
CONTAINER_NAME="zuluhotelomega-wiki"
CONTAINER_TARGET_DIR="/var/www/html/maintenance/wiki_import_single"

TARGET_ARG="${1:-alligator}"
CLEAN_ARG=$(echo "$TARGET_ARG" | tr '[:upper:]' '[:lower:]' | tr -d ' _')

FILE_PATH=""
for file in "$OUTPUT_DIR"/*.txt; do
    [ -e "$file" ] || continue
    base_name=$(basename "$file" .txt)
    if [[ "$base_name" == Category:* ]]; then continue; fi

    clean_file=$(echo "$base_name" | tr '[:upper:]' '[:lower:]' | tr -d ' _')
    if [ "$clean_file" = "$CLEAN_ARG" ]; then
        FILE_PATH="$file"
        break
    fi
done

if [ -z "$FILE_PATH" ] || [ ! -f "$FILE_PATH" ]; then
    echo "❌ Error: Expected parsed text payload file for '$TARGET_ARG' is missing in output directory."
    exit 1
fi

TARGET_NPC=$(basename "$FILE_PATH" .txt)
echo "🎯 Target matching template resolved: [$TARGET_NPC]"

CATEGORY_EXTRACTED=$(grep -m 1 -oP '\[\[Category:\K[^\]]+' "$FILE_PATH" | tr ' ' '_')

echo "🧽 Running targeted main-namespace safety scan..."
if [ ! -z "$CATEGORY_EXTRACTED" ]; then
    LEGACY_BAD_TITLE="Category:${CATEGORY_EXTRACTED//_/ }"
    echo "$LEGACY_BAD_TITLE" > "$OUTPUT_DIR/single_delete.tmp"
    sudo docker cp "$OUTPUT_DIR/single_delete.tmp" "${CONTAINER_NAME}:/tmp/single_delete.tmp"
    
    # FIX: Using deleteBatch for single-page clutter removal stability
    sudo docker exec -u www-data -i "$CONTAINER_NAME" \
        php /var/www/html/maintenance/run.php deleteBatch --reason="Purging localized root clutter" /tmp/single_delete.tmp > /dev/null 2>&1 || true
    
    sudo docker exec -i "$CONTAINER_NAME" rm -f /tmp/single_delete.tmp
    rm -f "$OUTPUT_DIR/single_delete.tmp"
fi

echo "📦 Organizing deployment blocks..."
rm -rf "$HOST_STAGE_DIR"
mkdir -p "$HOST_STAGE_DIR/articles"
mkdir -p "$HOST_STAGE_DIR/categories"

cp "$FILE_PATH" "$HOST_STAGE_DIR/articles/"
if [ ! -z "$CATEGORY_EXTRACTED" ] && [ -f "$OUTPUT_DIR/Category:$CATEGORY_EXTRACTED.txt" ]; then
    cp "$OUTPUT_DIR/Category:$CATEGORY_EXTRACTED.txt" "$HOST_STAGE_DIR/categories/"
fi

sudo docker exec -i "$CONTAINER_NAME" rm -rf "$CONTAINER_TARGET_DIR"
sudo docker cp "$HOST_STAGE_DIR" "${CONTAINER_NAME}:$CONTAINER_TARGET_DIR"

echo "📥 Syncing target profile page..."
sudo docker exec -u www-data -i "$CONTAINER_NAME" \
    php /var/www/html/maintenance/run.php importTextFiles \
    --prefix "" \
    --overwrite \
    "$CONTAINER_TARGET_DIR/articles/$TARGET_NPC.txt" > /dev/null

if [ ! -z "$CATEGORY_EXTRACTED" ] && [ -f "$OUTPUT_DIR/Category:$CATEGORY_EXTRACTED.txt" ]; then
    echo "📥 Injecting companion index to MediaWiki Category Space..."
    sudo docker exec -u www-data -i "$CONTAINER_NAME" \
        php /var/www/html/maintenance/run.php importTextFiles \
        --prefix "" \
        --overwrite \
        "$CONTAINER_TARGET_DIR/categories/Category:$CATEGORY_EXTRACTED.txt" > /dev/null
fi

echo "🔄 Purging structural cache layouts..."
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php runJobs > /dev/null
echo "$TARGET_NPC" | sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php purgePage > /dev/null

if [ ! -z "$CATEGORY_EXTRACTED" ]; then
    CLEAN_CAT_NAME="Category:${CATEGORY_EXTRACTED//_/ }"
    echo "$CLEAN_CAT_NAME" | sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php purgePage > /dev/null
fi

sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php --query "TRUNCATE TABLE parsercache;" < /dev/null > /dev/null 2>&1 || true
sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php sql.php --query "TRUNCATE TABLE objectcache;" < /dev/null > /dev/null 2>&1 || true

rm -rf "$HOST_STAGE_DIR"
echo "✅ Single page deploy completed cleanly!"
