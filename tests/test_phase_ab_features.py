"""Kiểm thử tự động cho Phase A (Reverse Image Search & AI Auto-Tagging) và Phase B (TASL Tray & Lightbox)."""

from __future__ import annotations

import os
from pathlib import Path
import re

import requests

PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")
ADMIN_USER = os.getenv("DEMO_ADMIN_USER", "admin")
ADMIN_PASS = os.getenv("DEMO_ADMIN_PASS", "admin123")
PROJECT_ROOT = Path(__file__).resolve().parents[1]


def _extract_csrf(html: str) -> str:
    m = re.search(r'name="_csrf"\s+value="([^"]+)"', html)
    assert m, "Không tìm thấy CSRF token"
    return m.group(1)


def _login_admin() -> requests.Session:
    s = requests.Session()
    p = s.get(f"{PHP_URL}/login", timeout=10)
    assert p.status_code == 200
    r = s.post(
        f"{PHP_URL}/login",
        data={"_csrf": _extract_csrf(p.text), "username": ADMIN_USER, "password": ADMIN_PASS},
        allow_redirects=True,
        timeout=10,
    )
    assert "/admin/images" in r.url
    return s


def test_reverse_image_search_returns_exact_match_and_tasl():
    """Phase A1: Tải lên ảnh thật (img-01) vào /api/public/search-by-image phải đưa img-01 lên Top-1 kèm đủ TASL."""
    sample_img = PROJECT_ROOT / "data" / "sample_images" / "wiki_computer_lab_baraboo.jpg"
    assert sample_img.is_file(), f"Thiếu ảnh mẫu: {sample_img}"

    with sample_img.open("rb") as fh:
        res = requests.post(
            f"{PHP_URL}/api/public/search-by-image",
            data={"limit": "6"},
            files={"image_file": ("probe.jpg", fh, "image/jpeg")},
            timeout=30,
        )
    assert res.status_code == 200, res.text
    payload = res.json()
    assert payload["status"] == "ok"
    assert payload["mode"] == "reverse_image"
    assert payload["count"] >= 1

    top = payload["results"][0]
    assert top["id"] == "img-01", f"Kỳ vọng Top-1 là img-01, nhận {top['id']}"
    assert top["author_name"].strip() != ""
    assert top["license_code"].strip() != ""
    assert top["source_url"].startswith("http")
    assert top["original_url"].startswith("http")


def test_reverse_image_search_rejects_fake_file():
    """Phase A1 Bảo mật: Tệp văn bản giả mạo đuôi .jpg phải bị chặn HTTP 422."""
    res = requests.post(
        f"{PHP_URL}/api/public/search-by-image",
        files={"image_file": ("fake.jpg", b"NOT A REAL IMAGE FILE CONTENT", "image/jpeg")},
        timeout=15,
    )
    assert res.status_code == 422
    assert res.json()["status"] == "error"


def test_admin_ai_auto_tagging_requires_auth_and_suggests_tags():
    """Phase A2: /admin/api/suggest-tags chặn khách (401) và trả về Bộ sưu tập + từ khóa tiếng Việt khi là Admin."""
    unauth = requests.post(
        f"{PHP_URL}/admin/api/suggest-tags",
        files={"image_file": ("probe.jpg", b"abc", "image/jpeg")},
        timeout=10,
    )
    assert unauth.status_code == 401

    s = _login_admin()
    up_page = s.get(f"{PHP_URL}/admin/images/upload", timeout=10)
    assert up_page.status_code == 200
    assert "btn-ai-suggest-tags" in up_page.text
    csrf = _extract_csrf(up_page.text)

    sample_img = PROJECT_ROOT / "data" / "sample_images" / "wiki_computer_lab_baraboo.jpg"
    with sample_img.open("rb") as fh:
        r = s.post(
            f"{PHP_URL}/admin/api/suggest-tags",
            data={"_csrf": csrf},
            files={"image_file": ("probe.jpg", fh, "image/jpeg")},
            timeout=40,
        )
    assert r.status_code == 200, r.text
    data = r.json()
    assert data["status"] == "ok"
    assert data["best_collection_id"]
    assert data["best_collection_name"]
    assert isinstance(data["suggested_tags"], list) and len(data["suggested_tags"]) >= 3


def test_phase_b_tasl_drawer_and_lightbox_ui_present():
    """Phase B: Xác nhận giao diện /gallery và /image/img-01 có đủ nút Lưu ghi công, Drawer xuất TASL và Lightbox."""
    gal = requests.get(f"{PHP_URL}/gallery", timeout=15)
    assert gal.status_code == 200
    for token in (
        "reverse-search-toggle",
        "btn-open-tasl-drawer",
        "tasl-drawer",
        "btn-export-tasl-plain",
        "btn-export-tasl-md",
        "btn-export-tasl-html",
        "iv-lightbox",
        "data-save-tasl",
        "data-lightbox-item",
    ):
        assert token in gal.text, f"Thiếu thành phần Phase A/B trên /gallery: {token}"

    detail = requests.get(f"{PHP_URL}/image/img-01", timeout=15)
    assert detail.status_code == 200
    assert "data-save-tasl" in detail.text
    assert "data-lightbox-item" in detail.text
