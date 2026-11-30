#!/usr/bin/env bash
# Triển khai StockForest lên VPS (Docker). Chạy từ máy local:
#   VPS_HOST=14.225.207.161 VPS_USER=root bash scripts/deploy-vps.sh
# Cần: SSH key đã được thêm vào VPS, VPS đã cài Docker + docker compose plugin.
set -euo pipefail

: "${VPS_HOST:?Đặt VPS_HOST, ví dụ 14.225.207.161}"
VPS_USER="${VPS_USER:-root}"
VPS_DIR="${VPS_DIR:-/opt/stockforest}"
SSH="ssh -o StrictHostKeyChecking=accept-new ${VPS_USER}@${VPS_HOST}"

cd "$(dirname "$0")/.."

if [ ! -f .env.production ]; then
  echo "Thiếu .env.production. Sao chép từ .env.production.example rồi điền mật khẩu." >&2
  exit 1
fi

echo "==> Đồng bộ mã nguồn lên ${VPS_HOST}:${VPS_DIR}"
$SSH "mkdir -p ${VPS_DIR}"
rsync -az --delete \
  --exclude '.git' --exclude 'src/vendor' --exclude 'src/node_modules' \
  --exclude 'src/.env' --exclude 'src/storage/logs/*' --exclude 'src/storage/framework/*/*' \
  --exclude 'src/tests' --exclude 'e2e' --exclude 'docs' --exclude '.env.production' \
  ./ "${VPS_USER}@${VPS_HOST}:${VPS_DIR}/"
scp .env.production "${VPS_USER}@${VPS_HOST}:${VPS_DIR}/.env"

echo "==> Build & khởi động (4 container, giới hạn RAM)"
$SSH "cd ${VPS_DIR} && docker compose -f compose.yaml -f compose.prod.yaml up -d --build --remove-orphans && docker image prune -f"

echo "==> Trạng thái"
$SSH "cd ${VPS_DIR} && docker compose ps && docker stats --no-stream --format '{{.Name}} {{.MemUsage}}'"
echo "Xong: https://kho.forestbooking.name.vn/admin"
