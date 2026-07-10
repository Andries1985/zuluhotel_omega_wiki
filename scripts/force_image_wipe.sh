#!/bin/bash
CONTAINER_NAME="zuluhotelomega-wiki"
DB_CONTAINER="zuluhotelomega-wiki-db"
DB_USER="Nagash"
DB_PASS="t3H84x!@Dt5i5CEM"
DB_NAME="zhowikidb"

# 1. Strip the target filename to match MediaWiki database syntax (Capitalized, underscores instead of spaces)
TARGET_FILE="Alligator.png"
DB_TITLE=$(echo "$TARGET_FILE" | sed 's/ /_/g')

echo "💥 Purging metadata footprint for File:$DB_TITLE from database registers..."
# Clean out image metadata, logging hits, and link tracking maps entirely
sudo docker exec -i "$DB_CONTAINER" mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" <<EOF
DELETE FROM image WHERE img_name = '$DB_TITLE';
DELETE FROM page WHERE page_namespace = 6 AND page_title = '$DB_TITLE';
DELETE FROM imagelinks WHERE il_to = '$DB_TITLE';
EOF

echo "🧽 Clearing staging path inside workspace..."
sudo docker exec -it "$CONTAINER_NAME" rm -rf /var/www/html/maintenance/recursive_image_import/
sudo docker exec -it "$CONTAINER_NAME" mkdir -p /var/www/html/maintenance/recursive_image_import/

echo "📦 Delivering clean asset payload..."
sudo docker cp "$HOME/git/zuluhotel_omega_wiki/assets/npcs/$TARGET_FILE" "$CONTAINER_NAME:/var/www/html/maintenance/recursive_image_import/$TARGET_FILE"

echo "📥 Forcing clean pipeline upload sequence..."
sudo docker exec -u www-data -it "$CONTAINER_NAME" php /var/www/html/maintenance/run.php importImages.php /var/www/html/maintenance/recursive_image_import/ --extensions=png --overwrite

echo "🚀 Evicting cached visual layers..."
echo "File:$DB_TITLE" | sudo docker exec -u www-data -i "$CONTAINER_NAME" php /var/www/html/maintenance/run.php purgePage.php > /dev/null

echo "🧹 Clean workspace extraction..."
sudo docker exec -it "$CONTAINER_NAME" rm -rf /var/www/html/maintenance/recursive_image_import
echo "✅ Force re-import complete!"
