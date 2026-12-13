#!/usr/bin/env bash
set -euo pipefail
umask 077
wiki=${1:-zuluhotelomega-wiki}
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT

docker exec -u www-data "$wiki" php maintenance/run.php \
    /var/www/html/extensions/ZhoPolSync/maintenance/exportNpcSearchPreviewSources.php > "$work/manifest"
{
    IFS= read -r -d '' destination
    mapfile -d '' -t entries
} < "$work/manifest"
if (( ${#entries[@]} == 0 )); then
    printf 'NPC search previews are current.\n'
    exit 0
fi

mkdir "$work/source" "$work/output"
for ((index=1; index<${#entries[@]}; index+=2)); do
    printf '%s\0' "${entries[index]}"
done | docker exec -i -u www-data "$wiki" tar -C / -cf - --null -T - | tar -xf - -C "$work/source"

built=0
failed=0
for ((index=0; index<${#entries[@]}; index+=2)); do
    name=${entries[index]}
    source=${entries[index+1]}
    if nice -n 10 ffmpeg -hide_banner -loglevel error -nostdin -threads 1 -filter_threads 1 \
        -i "$work/source/$source" -frames:v 1 \
        -vf "scale=w='min(60,iw)':h='min(60,ih)':force_original_aspect_ratio=decrease:flags=neighbor" \
        -pix_fmt bgra -c:v libwebp -lossless 1 "$work/output/$name" &&
        [[ -s "$work/output/$name" ]]; then
        built=$((built + 1))
    else
        rm -f -- "$work/output/$name"
        printf 'Could not generate a preview for %s\n' "${source##*/}" >&2
        failed=$((failed + 1))
    fi
done

if (( built )); then
    tar -C "$work/output" -cf - . | docker exec -i -u www-data "$wiki" sh -eu -c '
        destination=$1
        mkdir -p "$destination"
        pending=$(mktemp -d "$destination/.preview-batch.XXXXXXXX")
        trap '\''rm -rf -- "$pending"'\'' EXIT
        tar --no-same-owner -xf - -C "$pending"
        for file in "$pending"/*.webp; do
            chmod 0644 "$file"
            mv -f -- "$file" "$destination/"
        done
    ' sh "$destination"
fi
printf '%d still previews generated, %d failed.\n' "$built" "$failed"
test "$failed" -eq 0
