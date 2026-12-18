#!/usr/bin/env bash
# Khởi tạo CSDL SecurePC: tạo DB, login shop_app (quyền tối thiểu), bảng, dữ liệu mẫu, quản trị viên ban đầu.
# Dùng: scripts/setup_db.sh [--reset]   (--reset xóa dữ liệu cũ, cần xác nhận của artisan)
set -euo pipefail

cd "$(dirname "$0")/.."

if [ ! -f .env ] || [ ! -f .env.admin ]; then
  echo "Thiếu .env hoặc .env.admin. Chạy: python scripts/gen_secrets.py" >&2
  exit 1
fi

docker compose up -d db
docker compose --profile setup run --rm setup php artisan db:setup "$@"
