#!/usr/bin/env bash
set -euo pipefail

# Chạy toàn bộ bộ kiểm thử tự động: SQL PDO Repositories + Pytest E2E/Workflow/Security + Benchmark 1 & 2 thuộc tính.
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [ -f "python-service/.venv/bin/activate" ]; then
  # shellcheck disable=SC1091
  source python-service/.venv/bin/activate
fi

echo "=== [1/3] Kiểm thử trực tiếp 5 lớp Sql*Repository (PDO) trên schema_pgsql.sql ==="
php tests/test_sql_repositories.php

echo "=== [2/3] Chạy pytest E2E, Full Workflow & Security (12 ca kiểm thử PHP <-> Python) ==="
pytest -v tests/

echo "=== [3/3] Chạy benchmark 1 thuộc tính & 2 thuộc tính (20 mô tả trên 45 ảnh thật) ==="
python python-service/scripts/benchmark.py
