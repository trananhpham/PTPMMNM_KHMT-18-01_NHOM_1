"""Kiểm thử chuyên sâu về An toàn dữ liệu, Xác thực đầu vào, Bảo mật (XSS/CSRF/MIME) và Toàn vẹn 45 ảnh."""

from __future__ import annotations

import os
import re
import requests

PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")
ADMIN_USER = os.getenv("DEMO_ADMIN_USER", "admin")
ADMIN_PASS = os.getenv("DEMO_ADMIN_PASS", "admin123")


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


def test_all_45_images_have_valid_attribution_and_http200_files():
    """Kiểm tra 100% ảnh công bố trong kho có đủ tác giả, nguồn, giấy phép, thumb & ảnh gốc HTTP 200."""
    r = requests.get(f"{PHP_URL}/api/public/search", params={"limit": 100}, timeout=15)
    assert r.status_code == 200
    data = r.json()
    assert data["count"] >= 45, f"Kỳ vọng >= 45 ảnh công bố, nhận {data['count']}"

    for item in data["results"]:
        assert item["author_name"].strip() != "", f"Thiếu tác giả ở {item['id']}"
        assert item["license_code"].strip() != "", f"Thiếu mã giấy phép ở {item['id']}"
        assert item["license_url"].startswith("http"), f"Thiếu URL giấy phép ở {item['id']}"
        assert item["source_url"].strip() != "", f"Thiếu nguồn ở {item['id']}"

        # Kiểm tra tệp ảnh gốc & thumbnail đều tải được HTTP 200 và đúng MIME image/*
        orig = requests.head(item["original_url"], timeout=10)
        assert orig.status_code == 200, f"Lỗi mở ảnh gốc {item['id']}: {item['original_url']}"
        assert orig.headers.get("Content-Type", "").startswith("image/")

        thumb = requests.head(item["thumb_url"], timeout=10)
        assert thumb.status_code == 200, f"Lỗi mở thumbnail {item['id']}: {item['thumb_url']}"
        assert thumb.headers.get("Content-Type", "").startswith("image/")


def test_csrf_protection_blocks_forged_posts():
    """Mọi yêu cầu ghi quản trị thiếu hoặc sai CSRF token đều phải bị từ chối."""
    s = _login_admin()
    r = s.post(
        f"{PHP_URL}/admin/collections/create",
        data={"_csrf": "invalid-token-123", "name": "BST CSRF Hack", "is_public": "1"},
        allow_redirects=True,
        timeout=10,
    )
    assert r.status_code == 200
    assert "BST CSRF Hack" not in r.text
    assert "CSRF" in r.text or "không hợp lệ" in r.text.lower()


def test_upload_rejects_fake_mime_and_missing_attribution():
    """Kiểm tra từ chối tệp giả mạo định dạng (.php/.txt đổi đuôi .jpg) và thiếu trường ghi công."""
    s = _login_admin()
    up = s.get(f"{PHP_URL}/admin/images/upload", timeout=10)
    csrf = _extract_csrf(up.text)
    m_col = re.search(r'<option value="(col-[^"]+)"', up.text)
    assert m_col, "Không tìm thấy bộ sưu tập"
    col_id = m_col.group(1)

    # 1. Tệp PHP/text giả danh .jpg -> finfo_file phải chặn
    fake_payload = b"<?php echo 'hacked'; ?>"
    r_fake = s.post(
        f"{PHP_URL}/admin/images/upload",
        data={
            "_csrf": csrf,
            "title": "Ảnh giả mạo PHP",
            "collection_id": col_id,
            "author_name": "Tester",
            "source_url": "Test",
            "license_code": "CC0-1.0",
            "status": "published",
        },
        files={"image_file": ("shell.jpg", fake_payload, "image/jpeg")},
        allow_redirects=True,
        timeout=15,
    )
    assert r_fake.status_code == 200
    assert "không được hỗ trợ" in r_fake.text.lower()

    # 2. Thiếu tác giả & nguồn -> bắt buộc từ chối
    up2 = s.get(f"{PHP_URL}/admin/images/upload", timeout=10)
    r_missing = s.post(
        f"{PHP_URL}/admin/images/upload",
        data={
            "_csrf": _extract_csrf(up2.text),
            "title": "Ảnh thiếu ghi công",
            "collection_id": col_id,
            "author_name": "",
            "source_url": "",
            "license_code": "CC-BY-4.0",
        },
        files={"image_file": ("fake.jpg", b"not-an-image", "image/jpeg")},
        allow_redirects=True,
        timeout=15,
    )
    assert r_missing.status_code == 200
    assert "tên tác giả" in r_missing.text.lower() or "nguồn ảnh" in r_missing.text.lower()


def test_xss_escaping_in_collection_and_search_query():
    """Đảm bảo chuỗi XSS trong câu tìm kiếm và tên bộ sưu tập được escape hoàn toàn."""
    payload = '<script>window.__xss=1</script>'

    # 1. XSS trên ô tìm kiếm công khai
    r_search = requests.get(f"{PHP_URL}/", params={"q": payload}, timeout=15)
    assert r_search.status_code == 200
    assert payload not in r_search.text
    assert "&lt;script&gt;window.__xss=1&lt;/script&gt;" in r_search.text

    # 2. XSS trên tên bộ sưu tập (tạo rồi xóa ngay)
    s = _login_admin()
    cp = s.get(f"{PHP_URL}/admin/collections", timeout=10)
    r_create = s.post(
        f"{PHP_URL}/admin/collections/create",
        data={"_csrf": _extract_csrf(cp.text), "name": payload, "description": payload, "is_public": "1"},
        allow_redirects=True,
        timeout=10,
    )
    assert r_create.status_code == 200
    assert payload not in r_create.text
    assert "&lt;script&gt;" in r_create.text

    # Dọn bộ sưu tập test vừa tạo
    m_del = re.search(r'action="/admin/collections/([^/"]+)/delete"', r_create.text)
    all_del = re.findall(r'action="/admin/collections/([^/"]+)/delete"', r_create.text)
    if all_del:
        last_id = all_del[-1]
        s.post(
            f"{PHP_URL}/admin/collections/{last_id}/delete",
            data={"_csrf": _extract_csrf(r_create.text)},
            allow_redirects=True,
            timeout=10,
        )
