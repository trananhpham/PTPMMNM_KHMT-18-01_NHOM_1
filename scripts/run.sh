#!/usr/bin/env bash
set -euo pipefail

# Khởi chạy đồng thời Dịch vụ Python AI (cổng 8001) và Ứng dụng PHP (cổng 8080) trên Linux.
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [ -f "python-service/.venv/bin/activate" ]; then
  # shellcheck disable=SC1091
  source python-service/.venv/bin/activate
fi

cleanup() {
  echo ""
  echo "Đang dừng dịch vụ Python và PHP..."
  kill "${PY_PID:-}" "${PHP_PID:-}" 2>/dev/null || true
}
trap cleanup EXIT INT TERM

echo "Khởi động Python FastAPI (SigLIP Multilingual) tại http://127.0.0.1:8001 ..."
(cd python-service && uvicorn app.main:app --host 127.0.0.1 --port 8001) &
PY_PID=$!

# Chờ Python sẵn sàng
for i in $(seq 1 60); do
  if curl -fsS http://127.0.0.1:8001/health >/dev/null 2>&1; then
    echo "[OK] Python AI đã sẵn sàng!"
    break
  fi
  sleep 1
done

echo "Nạp dữ liệu mẫu nếu kho còn rỗng..."
php database/seed.php

echo "Khởi động Ứng dụng PHP tại http://127.0.0.1:8080 ..."
php -S 127.0.0.1:8080 -t php-app/public php-app/public/index.php &
PHP_PID=$!

echo "================================================================"
echo "  Web chính:        http://127.0.0.1:8080"
echo "  Trang quản trị:   http://127.0.0.1:8080/login (admin / admin123)"
echo "  Trang nhúng:      http://127.0.0.1:8080/embed"
echo "  Python AI docs:   http://127.0.0.1:8001/docs"
echo "================================================================"
wait
