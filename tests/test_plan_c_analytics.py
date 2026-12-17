"""Kiểm thử tự động cho Phương án C: Bộ lọc Khổ ảnh (Orientation) & Phân tích Truy vấn (/admin/analytics)."""

from __future__ import annotations

import os
import re
import uuid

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


def test_gallery_orientation_filter_pages_and_detail_badge():
    """C.1: Lọc /gallery theo 3 khổ ảnh (landscape/portrait/square) trả HTTP 200 và hiển thị đúng bộ lọc."""
    for ori in ("landscape", "portrait", "square"):
        r = requests.get(f"{PHP_URL}/gallery", params={"orientation": ori, "limit": 12}, timeout=15)
        assert r.status_code == 200, f"Lỗi /gallery?orientation={ori}: HTTP {r.status_code}"
        assert 'id="filter-orientation"' in r.text
        assert f'value="{ori}" selected' in r.text

    # Trang gốc /?orientation=landscape cũng tự chuyển sang chế độ kho ảnh (không redirect về landing)
    r_home_ori = requests.get(f"{PHP_URL}/", params={"orientation": "landscape", "limit": 6}, timeout=15)
    assert r_home_ori.status_code == 200
    assert 'id="filter-orientation"' in r_home_ori.text

    # Trang chi tiết ảnh có badge khổ ảnh & kích thước thực
    r_detail = requests.get(f"{PHP_URL}/image/img-01", timeout=15)
    assert r_detail.status_code == 200
    assert "badge-orientation" in r_detail.text
    assert "×" in r_detail.text


def test_public_search_api_supports_orientation_and_returns_dimensions():
    """C.1: /api/public/search?q=phòng máy&orientation=landscape trả JSON chuẩn kèm width, height, orientation."""
    r = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "phòng máy", "orientation": "landscape", "limit": 8},
        timeout=20,
    )
    assert r.status_code == 200, r.text
    payload = r.json()
    assert payload["status"] == "ok"
    assert payload["orientation"] == "landscape"
    assert payload["count"] >= 1

    for item in payload["results"]:
        assert item["orientation"] == "landscape", f"Ảnh {item['id']} sai khổ ảnh: {item['orientation']}"
        assert isinstance(item["width"], int) and item["width"] > 0
        assert isinstance(item["height"], int) and item["height"] > 0
        assert item["width"] > item["height"]

    # Trang nhúng /embed và /embed/code cũng nhận tham số orientation
    r_gen = requests.get(f"{PHP_URL}/embed/code", params={"orientation": "portrait", "limit": 4}, timeout=15)
    assert r_gen.status_code == 200
    assert "orientation=portrait" in r_gen.text
    r_embed = requests.get(f"{PHP_URL}/embed", params={"orientation": "landscape", "limit": 4}, timeout=15)
    assert r_embed.status_code == 200
    assert 'id="embed-orientation"' in r_embed.text


def test_admin_analytics_auth_logging_dashboard_and_csv_export():
    """C.2: Bảo vệ đăng nhập /admin/analytics, tự động ghi log có kết quả & 0 kết quả, và xuất CSV UTF-8."""
    # 1. Chưa đăng nhập -> bị chặn chuyển về /login
    anon_dash = requests.get(f"{PHP_URL}/admin/analytics", allow_redirects=False, timeout=10)
    assert anon_dash.status_code in (301, 302)
    assert "/login" in anon_dash.headers.get("Location", "")

    anon_csv = requests.get(f"{PHP_URL}/admin/analytics/export", allow_redirects=False, timeout=10)
    assert anon_csv.status_code in (301, 302)
    assert "/login" in anon_csv.headers.get("Location", "")

    # 2. Thực hiện 1 truy vấn có kết quả và 1 truy vấn 0 kết quả độc nhất
    hit_query = "phòng máy có bảng trắng"
    zero_query = f"truy-van-khong-ton-tai-plan-c-{uuid.uuid4().hex[:8]}"

    r_hit = requests.get(f"{PHP_URL}/api/public/search", params={"q": hit_query, "limit": 5}, timeout=20)
    assert r_hit.status_code == 200 and r_hit.json()["count"] >= 1

    r_zero = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": zero_query, "license": "EDU-INTERNAL", "limit": 5},
        timeout=20,
    )
    assert r_zero.status_code == 200 and r_zero.json()["count"] == 0

    # 3. Đăng nhập admin kiểm tra màn hình /admin/analytics trên cả 3 mốc thời gian (7 ngày / 30 ngày / Tất cả)
    admin = _login_admin()
    dash7 = admin.get(f"{PHP_URL}/admin/analytics?days=7", timeout=15)
    assert dash7.status_code == 200
    assert "Thống kê &amp; Phân tích Truy vấn" in dash7.text
    assert "Xu hướng tìm kiếm 7 ngày gần nhất" in dash7.text
    assert "Phân bố theo Khổ ảnh" in dash7.text
    assert hit_query in dash7.text
    assert zero_query in dash7.text

    dash30 = admin.get(f"{PHP_URL}/admin/analytics?days=30", timeout=15)
    assert dash30.status_code == 200
    assert "Xu hướng tìm kiếm 30 ngày gần nhất" in dash30.text

    dash_all = admin.get(f"{PHP_URL}/admin/analytics?days=0", timeout=15)
    assert dash_all.status_code == 200
    assert "Xu hướng tìm kiếm toàn bộ lịch sử" in dash_all.text

    # 4. Kiểm tra xuất CSV chuẩn UTF-8
    csv_res = admin.get(f"{PHP_URL}/admin/analytics/export?days=7", timeout=15)
    assert csv_res.status_code == 200
    assert "text/csv" in csv_res.headers.get("Content-Type", "").lower()
    csv_text = csv_res.content.decode("utf-8-sig")
    assert "created_at,search_type,query_text" in csv_text
    assert hit_query in csv_text
    assert zero_query in csv_text
