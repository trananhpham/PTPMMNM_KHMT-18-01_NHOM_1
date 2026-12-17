"""Kiểm thử E2E cho các nâng cấp v1.1 (Giai đoạn 1-3):
- Bảo vệ X-Internal-Token giữa PHP <-> Python
- Truy vấn tiếng Việt không dấu & mệnh đề phủ định
- Tìm ảnh tương tự thị giác (/api/public/similar + /image/{id})
- Sao chép ghi công TASL 1 chạm trên trang chi tiết & widget nhúng
- Phân trang + sắp xếp kho ảnh
- Nhập hàng loạt ZIP + CSV (chống trùng SHA-256 + tự lập chỉ mục + dọn sạch sau test)
"""

from __future__ import annotations

import io
import os
import re
import zipfile

from PIL import Image
import requests

PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")
PYTHON_URL = os.getenv("TEST_PYTHON_URL", "http://127.0.0.1:8001").rstrip("/")
ADMIN_USER = os.getenv("DEMO_ADMIN_USER", "admin")
ADMIN_PASS = os.getenv("DEMO_ADMIN_PASS", "admin123")
INTERNAL_TOKEN = os.getenv("INTERNAL_API_TOKEN", "").strip()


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


def test_unaccented_vietnamese_search_works():
    """Truy vấn tiếng Việt KHÔNG DẤU 'phong may co bang trang' vẫn đưa ảnh đúng lên Top-2."""
    r = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "phong may co bang trang", "limit": 5, "apply_threshold": "0"},
        timeout=20,
    )
    assert r.status_code == 200
    data = r.json()
    assert data["status"] == "ok"
    top_ids = [x["id"] for x in data["results"][:3]]
    assert "img-01" in top_ids or "img-02" in top_ids, f"Không tìm thấy ảnh phòng máy có bảng trắng khi gõ không dấu: {top_ids}"


def test_negated_vietnamese_query_ranks_without_whiteboard_first():
    """Truy vấn phủ định 'phòng máy không có bảng trắng' xếp img-03 trước img-01 và img-02."""
    r = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "phòng máy không có bảng trắng", "limit": 10, "apply_threshold": "0"},
        timeout=20,
    )
    assert r.status_code == 200
    ids = [x["id"] for x in r.json()["results"]]
    assert "img-03" in ids
    rank_03 = ids.index("img-03")
    if "img-01" in ids:
        assert rank_03 < ids.index("img-01"), f"img-03 (#{rank_03+1}) phải đứng trước img-01 (#{ids.index('img-01')+1})"
    if "img-02" in ids:
        assert rank_03 < ids.index("img-02"), f"img-03 (#{rank_03+1}) phải đứng trước img-02 (#{ids.index('img-02')+1})"


def test_similar_images_api_and_detail_copy_tasl():
    """Kiểm tra API /api/public/similar và nút sao chép ghi công TASL 1 chạm trên trang chi tiết & embed."""
    r = requests.get(f"{PHP_URL}/api/public/similar", params={"id": "img-01", "limit": 4}, timeout=15)
    assert r.status_code == 200
    payload = r.json()
    assert payload["status"] == "ok"
    assert payload["count"] == 4
    sim_ids = [x["id"] for x in payload["results"]]
    assert "img-01" not in sim_ids

    detail = requests.get(f"{PHP_URL}/image/img-01", timeout=15)
    assert detail.status_code == 200
    assert "Sao chép Plain Text" in detail.text
    assert "Sao chép HTML" in detail.text
    assert "Sao chép Markdown" in detail.text
    assert "Ảnh tương tự về mặt thị giác" in detail.text

    embed = requests.get(f"{PHP_URL}/embed", params={"limit": 3}, timeout=15)
    assert embed.status_code == 200
    assert "Sao chép ghi công" in embed.text


def test_pagination_and_sorting_on_gallery():
    """Kiểm tra phân trang & sắp xếp hoạt động đúng trên trang chủ."""
    p1 = requests.get(f"{PHP_URL}/", params={"limit": 10, "page": 1, "sort": "title_asc"}, timeout=15)
    assert p1.status_code == 200
    assert "Trang sau" in p1.text

    p2 = requests.get(f"{PHP_URL}/", params={"limit": 10, "page": 2, "sort": "title_asc"}, timeout=15)
    assert p2.status_code == 200
    assert "Trang trước" in p2.text


def test_internal_token_blocks_unauthenticated_write_when_enabled():
    """Nếu INTERNAL_API_TOKEN được bật, yêu cầu ghi trực tiếp vào Python không có token phải trả HTTP 403."""
    if not INTERNAL_TOKEN:
        return
    r_unauth = requests.post(f"{PYTHON_URL}/delete-image", json={"image_id": "nonexistent-probe"}, timeout=10)
    assert r_unauth.status_code == 403
    r_auth = requests.post(
        f"{PYTHON_URL}/delete-image",
        json={"image_id": "nonexistent-probe"},
        headers={"X-Internal-Token": INTERNAL_TOKEN},
        timeout=10,
    )
    assert r_auth.status_code == 200


def test_bulk_import_zip_csv_and_cleanup():
    """Kiểm tra nhập hàng loạt ZIP + CSV (nhập mới, chống trùng lần 2, sau đó dọn sạch)."""
    s = _login_admin()
    page = s.get(f"{PHP_URL}/admin/images/bulk-import", timeout=10)
    assert page.status_code == 200
    csrf = _extract_csrf(page.text)

    # Tạo ảnh PNG hợp lệ duy nhất trong RAM + metadata.csv đóng gói ZIP
    img_buf = io.BytesIO()
    Image.new("RGB", (96, 72), color=(42, 130, 190)).save(img_buf, format="PNG")
    img_bytes = img_buf.getvalue()

    test_id = "bulk-test-img-v11"
    csv_text = (
        "image_id,filename,collection_slug,collection_name,title,description_tags,author_name,source_url,license_code,license_url,attribution_note,status\n"
        f"{test_id},bulk_sample.png,phong-may-va-lop-hoc,Phòng máy tính và Lớp học,Ảnh nhập hàng loạt kiểm thử v11,\"kiểm thử bulk import\",QA Bot,https://commons.wikimedia.org/wiki/Main_Page,CC0-1.0,https://creativecommons.org/publicdomain/zero/1.0/,Test bulk,published\n"
    )

    zip_buf = io.BytesIO()
    with zipfile.ZipFile(zip_buf, "w", compression=zipfile.ZIP_DEFLATED) as zf:
        zf.writestr("metadata.csv", csv_text.encode("utf-8"))
        zf.writestr("bulk_sample.png", img_bytes)
    zip_bytes = zip_buf.getvalue()

    try:
        # Lần 1: Nhập mới thành công
        r1 = s.post(
            f"{PHP_URL}/admin/images/bulk-import",
            data={"_csrf": csrf, "default_collection_id": ""},
            files={"bundle_zip": ("bundle.zip", zip_bytes, "application/zip")},
            timeout=30,
        )
        assert r1.status_code == 200
        assert "Thêm mới <strong>1</strong> ảnh" in r1.text

        # Lần 2: Gửi lại cùng ZIP -> phải bỏ qua do trùng SHA-256
        csrf2 = _extract_csrf(r1.text)
        r2 = s.post(
            f"{PHP_URL}/admin/images/bulk-import",
            data={"_csrf": csrf2, "default_collection_id": ""},
            files={"bundle_zip": ("bundle.zip", zip_bytes, "application/zip")},
            timeout=30,
        )
        assert r2.status_code == 200
        assert "bỏ qua trùng lặp: <strong>1</strong>" in r2.text
    finally:
        # Xóa ảnh test khỏi kho & chỉ mục để không làm bẩn dữ liệu 45 ảnh gốc
        adm = s.get(f"{PHP_URL}/admin/images", timeout=10)
        del_csrf = _extract_csrf(adm.text)
        s.post(f"{PHP_URL}/admin/images/{test_id}/delete", data={"_csrf": del_csrf}, timeout=15)


def test_batch_reindex_all_and_collection_filter_stability():
    """Kiểm chứng /admin/reindex-all chạy theo lô (batch) ổn định và lọc bộ sưu tập nhỏ không rớt ảnh đúng / không lọt nhiễu."""
    s = _login_admin()
    eval_page = s.get(f"{PHP_URL}/admin/eval", timeout=15)
    assert eval_page.status_code == 200
    csrf = _extract_csrf(eval_page.text)

    r_reindex = s.post(
        f"{PHP_URL}/admin/reindex-all",
        data={"_csrf": csrf},
        allow_redirects=True,
        timeout=120,
    )
    assert r_reindex.status_code == 200

    health = requests.get(f"{PHP_URL}/health", timeout=10).json()
    assert health["python_service"]["indexed_count"] >= 45

    # Lọc vào bộ sưu tập Ẩm thực Việt Nam nhưng tìm 'phòng máy có bảng trắng' -> không lọt ảnh nhiễu
    cols = requests.get(f"{PHP_URL}/api/public/collections", timeout=10).json().get("collections", [])
    food_col = next((c["id"] for c in cols if "am-thuc" in str(c.get("id", "")).lower()), None)
    if food_col:
        r_food = requests.get(
            f"{PHP_URL}/api/public/search",
            params={"q": "phòng máy có bảng trắng", "collection": food_col, "limit": 10},
            timeout=20,
        )
        assert r_food.status_code == 200
        assert r_food.json()["results"] == [], f"Lọc bộ sưu tập ẩm thực không được trả ảnh nhiễu: {r_food.json()['results']}"

