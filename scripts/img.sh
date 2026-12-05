#!/usr/bin/env bash
# Картинки для сайта: webp нескольких ширин (srcset) в site/assets/images/<раздел>/.
#   bash scripts/img.sh <файл|папка> <раздел> [--widths 480,960,1600] [--quality 80]
# Исходники только читаются. Работает в контейнере web (GD), от www-data.
set -euo pipefail
cd "$(dirname "$0")/.."
src="${1:?файл или папка}"; section="${2:?раздел (папка в assets/images)}"; shift 2
widths=480,960,1600; quality=80
while [ $# -gt 0 ]; do case "$1" in --widths) widths="$2"; shift 2;; --quality) quality="$2"; shift 2;; *) echo "неизвестный параметр $1" >&2; exit 2;; esac; done
[ -e "$src" ] || { echo "нет $src" >&2; exit 1; }
tmp="site/assets/images/.in-$$"; mkdir -p "$tmp"; trap 'rm -rf "$tmp"' EXIT
if [ -d "$src" ]; then find "$src" -maxdepth 1 -type f \( -iname '*.jpg' -o -iname '*.jpeg' -o -iname '*.png' -o -iname '*.webp' \) -exec cp -t "$tmp" {} +
else cp "$src" "$tmp/"; fi
chmod -R a+rX "$tmp"
docker compose exec -T -u www-data web sh -c \
  "php /scripts/img.php /var/www/html/assets/images/$section $quality $widths /var/www/html/assets/images/.in-$$/*"
