#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Script dựng môi trường Linux từ CSDL rỗng — Đề tài 21 (FIT4111)
# Yêu cầu hệ thống: php (>=8.2), php-pdo, php-pgsql/php-mysql, php-curl, php-gd,
# php-mbstring, python3 (>=3.10), python3-venv, postgresql hoặc mysql-server.
# ==============================================================================

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

echo "=== [1/5] Kiểm tra cấu hình .env ==="
if [ ! -f ".env" ]; then
  cp .env.example .env
  echo "[OK] Đã tạo .env từ .env.example. Hãy kiểm tra thông số DB trong .env trước khi chạy nếu khác mặc định."
fi

# Nạp biến môi trường từ .env
set -a
# shellcheck disable=SC1091
source .env
set +a

echo "=== [2/5] Tạo thư mục lưu trữ ảnh ==="
mkdir -p php-app/public/storage/uploads/originals php-app/public/storage/uploads/thumbs
chmod -R 775 php-app/public/storage

echo "=== [3/5] Thiết lập Python venv & cài đặt thư viện AI ==="
if [ ! -d "python-service/.venv" ]; then
  python3 -m venv python-service/.venv
fi
# shellcheck disable=SC1091
source python-service/.venv/bin/activate
pip install --upgrade pip
pip install -r python-service/requirements.txt

echo "=== [4/5] Tải trước trọng số mô hình SigLIP Multilingual ==="
python -c "from transformers import AutoModel, AutoProcessor; AutoProcessor.from_pretrained('${SIGLIP_MODEL_NAME:-google/siglip-base-patch16-256-multilingual}'); AutoModel.from_pretrained('${SIGLIP_MODEL_NAME:-google/siglip-base-patch16-256-multilingual}'); print('SigLIP ready!')"

echo "=== [5/5] Khởi tạo schema CSDL rỗng (DB_DRIVER=${DB_DRIVER:-pgsql}) ==="
if [ "${DB_DRIVER:-pgsql}" = "pgsql" ]; then
  PGPASSWORD="${DB_PASS:-postgres}" psql -h "${DB_HOST:-127.0.0.1}" -p "${DB_PORT:-5432}" -U "${DB_USER:-postgres}" -d "${DB_NAME:-vietnamese_image_vault}" -f database/schema_pgsql.sql
elif [ "${DB_DRIVER:-pgsql}" = "mysql" ]; then
  mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "${DB_USER:-root}" "-p${DB_PASS:-}" "${DB_NAME:-vietnamese_image_vault}" < database/schema_mysql.sql
elif [ "${DB_DRIVER:-pgsql}" = "mongodb" ]; then
  echo "[INFO] DB_DRIVER=mongodb (chế độ phát triển tạm): index sẽ tự khởi tạo khi bật dịch vụ Python."
else
  echo "[LỖI] DB_DRIVER không hợp lệ: ${DB_DRIVER}"
  exit 1
fi

echo "=== Hoàn tất cài đặt! Bước tiếp theo: ==="
echo "  1) Khởi chạy ứng dụng:  bash scripts/run.sh"
echo "  2) Nạp dữ liệu mẫu:     php database/seed.php"
echo "  3) Chạy kiểm thử E2E:   bash scripts/test.sh"
