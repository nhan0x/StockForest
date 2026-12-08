#!/usr/bin/env bash
# Chép CSS/JS/font của Filament từ image app ra thư mục public mà nginx phục vụ trực tiếp.
# Các file này không có trong git (src/.gitignore), nên rsync lúc deploy không mang theo; thiếu chúng thì
# mọi trang mất giao diện và nút bấm (404) với máy chưa lưu bản cũ.
#
# Cách dùng: scripts/chep-tai-nguyen-filament.sh <image> [thư mục public, mặc định src/public]
set -euo pipefail

IMAGE="${1:?Thiếu tên hoặc ID image}"
DICH="${2:-src/public}"
TAM="$(mktemp -d)"
trap 'rm -rf "$TAM"' EXIT

docker run --rm --entrypoint tar "$IMAGE" -C /var/www/html/public -cf - css/filament js/filament fonts/filament \
  | tar -xf - --no-same-owner -C "$TAM"

for f in js/filament/filament/app.js css/filament/filament/app.css fonts/filament/filament/inter/index.css; do
  [ -f "$TAM/$f" ] || { echo "Image $IMAGE thiếu $f." >&2; exit 1; }
done

# Thay hẳn từng thư mục để không sót file của phiên bản Filament cũ.
for d in css js fonts; do
  mkdir -p "$DICH/$d"
  rm -rf "$DICH/$d/filament"
  mv "$TAM/$d/filament" "$DICH/$d/filament"
done

echo "Đã chép CSS/JS/font Filament từ $IMAGE vào $DICH"
