#!/usr/bin/env bash
set -euo pipefail

# Chạy kiểm thử tự động E2E PHP <-> Python và in báo cáo benchmark 1 & 2 thuộc tính.
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [ -f "python-service/.venv/bin/activate" ]; then
  # shellcheck disable=SC1091
  source python-service/.venv/bin/activate
fi

echo "=== [1/2] Chạy pytest E2E (ca 'phòng máy có bảng trắng' qua PHP -> Python) ==="
pytest -v tests/test_e2e_demo_case.py

echo "=== [2/2] Chạy benchmark 1 thuộc tính & 2 thuộc tính ==="
python python-service/scripts/benchmark.py
