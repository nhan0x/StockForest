#!/usr/bin/env bash
# Deploy DỰ PHÒNG: build image ngay trên VPS (tốn RAM VPS lúc build).
# Cách chính là GitHub → Actions → Deploy → Run workflow (xem docs/DEPLOY.md).
#
# Chạy từ một bản clone sạch của main (KHÔNG chạy trong thư mục đang sửa dở):
#   VPS_HOST=14.225.207.161 VPS_USER=root bash scripts/deploy-vps.sh
# Biến tuỳ chọn:
#   FORCE=1       bỏ qua kiểm tra "thư mục sạch và đúng bằng origin/main"
#   UPDATE_ENV=1  ghi đè .env trên VPS bằng .env.production ở máy này
# Cần: SSH key đã được thêm vào VPS, VPS đã cài Docker + docker compose plugin.
set -euo pipefail

: "${VPS_HOST:?Đặt VPS_HOST, ví dụ 14.225.207.161}"
VPS_USER="${VPS_USER:-root}"
VPS_DIR="${VPS_DIR:-/opt/stockforest}"
SSH="ssh -o StrictHostKeyChecking=accept-new ${VPS_USER}@${VPS_HOST}"

cd "$(dirname "$0")/.."

# Script đẩy nguyên thư mục này lên VPS và xoá trên VPS những gì không có ở đây,
# nên thư mục phải đúng bằng main trên GitHub, không có file sửa dở.
if [ "${FORCE:-0}" != "1" ]; then
  git fetch -q origin main
  if [ -n "$(git status --porcelain)" ]; then
    echo "Thư mục có file sửa dở hoặc file lạ (git status không sạch). Dùng bản clone sạch của main, hoặc FORCE=1." >&2
    exit 1
  fi
  if [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ]; then
    echo "Thư mục đang ở $(git rev-parse --short HEAD), không phải origin/main ($(git rev-parse --short origin/main)). Chạy git pull trước, hoặc FORCE=1." >&2
    exit 1
  fi
fi
echo "==> Deploy commit $(git log -1 --format='%h %s')"

echo "==> Đồng bộ mã nguồn lên ${VPS_HOST}:${VPS_DIR}"
$SSH "mkdir -p ${VPS_DIR}"
rsync -az --delete \
  --exclude '.git' --exclude '.github' --exclude '.claude' \
  --exclude '/.env*' \
  --exclude 'src/vendor' --exclude 'src/node_modules' \
  --exclude 'src/.env' --exclude 'src/storage/logs/*' --exclude 'src/storage/framework/*/*' \
  --exclude 'src/tests' --exclude 'e2e' --exclude 'docs' \
  --exclude 'src/public/css/filament' --exclude 'src/public/js/filament' --exclude 'src/public/fonts/filament' \
  ./ "${VPS_USER}@${VPS_HOST}:${VPS_DIR}/"

# .env trên VPS là bản đang chạy (mật khẩu, APP_KEY, token bot). Chỉ chép lên khi VPS chưa có, hoặc khi UPDATE_ENV=1.
if $SSH "test -f ${VPS_DIR}/.env"; then
  if [ "${UPDATE_ENV:-0}" = "1" ]; then
    [ -f .env.production ] || { echo "Thiếu .env.production để ghi đè." >&2; exit 1; }
    echo "==> Ghi đè .env trên VPS bằng .env.production (UPDATE_ENV=1)"
    scp .env.production "${VPS_USER}@${VPS_HOST}:${VPS_DIR}/.env"
  else
    echo "==> Giữ nguyên .env đang có trên VPS"
  fi
else
  [ -f .env.production ] || { echo "VPS chưa có .env và máy này thiếu .env.production. Sao chép từ .env.production.example rồi điền mật khẩu." >&2; exit 1; }
  echo "==> VPS chưa có .env, chép .env.production lên"
  scp .env.production "${VPS_USER}@${VPS_HOST}:${VPS_DIR}/.env"
fi

echo "==> Build & khởi động (4 container, giới hạn RAM)"
$SSH "cd ${VPS_DIR} && docker compose -f compose.yaml -f compose.prod.yaml up -d --build --remove-orphans && docker image prune -f"

echo "==> Chép CSS/JS Filament từ image ra src/public (nginx phục vụ thư mục này, các file không có trong git)"
$SSH "cd ${VPS_DIR} && bash scripts/chep-tai-nguyen-filament.sh stockforest-app:current"

echo "==> Trạng thái"
$SSH "cd ${VPS_DIR} && docker compose -f compose.yaml -f compose.prod.yaml ps && docker stats --no-stream --format '{{.Name}} {{.MemUsage}}'"
echo "Xong: https://kho.forestbooking.name.vn/admin"
