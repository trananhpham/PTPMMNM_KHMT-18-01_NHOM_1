"""Cấu hình dịch vụ Python AI đọc từ biến môi trường (.env ở thư mục gốc)."""

from __future__ import annotations

import os
from pathlib import Path
from dotenv import load_dotenv

# Tự động nạp .env từ thư mục gốc dự án (nếu tồn tại)
PROJECT_ROOT = Path(__file__).resolve().parents[2]
ENV_PATH = PROJECT_ROOT / ".env"
if ENV_PATH.exists():
    load_dotenv(ENV_PATH)


class Settings:
    PROJECT_ROOT: Path = PROJECT_ROOT
    MODEL_NAME: str = os.getenv(
        "SIGLIP_MODEL_NAME", "google/siglip-base-patch16-256-multilingual"
    )
    DEFAULT_TOP_K: int = int(os.getenv("SEARCH_DEFAULT_TOP_K", "12"))
    DEFAULT_ALPHA: float = float(os.getenv("SEARCH_HYBRID_ALPHA", "0.80"))
    MIN_SCORE: float = float(os.getenv("SEARCH_MIN_SCORE", "0.04"))
    MIN_SIGLIP_PROB: float = float(os.getenv("SEARCH_MIN_SIGLIP_PROB", "0.003"))
    MIN_HYBRID_SCORE: float = float(os.getenv("SEARCH_MIN_HYBRID_SCORE", "0.85"))

    DB_DRIVER: str = os.getenv("DB_DRIVER", "pgsql").lower()
    MONGODB_URI: str = os.getenv("MONGODB_URI", "")
    MONGODB_DB: str = os.getenv("MONGODB_DB", "vietnamese_image_vault")
    INTERNAL_API_TOKEN: str = os.getenv("INTERNAL_API_TOKEN", "").strip()

    # Dùng cho kiểm thử không tải model thật (chỉ dùng nội bộ unit test nếu cần)
    MOCK_MODEL: bool = os.getenv("SIGLIP_MOCK_MODEL", "false").lower() == "true"


settings = Settings()
