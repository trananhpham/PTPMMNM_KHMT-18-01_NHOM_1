"""Kiểm thử chức năng toàn diện (Full Workflow E2E) bao phủ cả 5 nhóm chức năng, bảo mật và xử lý lỗi.

Chạy xuyên suốt: HTTP Client -> PHP Web App (Session, CSRF, Upload, GD Thumbnail, CRUD, Embed, Eval)
-> Python FastAPI (SigLIP Multilingual) -> CSDL.
Tự động dọn sạch toàn bộ dữ liệu test tạm sau khi chạy xong.
"""

from __future__ import annotations

import io
import os
import re
from PIL import Image
import pytest
import requests

PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")
ADMIN_USER = os.getenv("DEMO_ADMIN_USER", "admin")
ADMIN_PASS = os.getenv("DEMO_ADMIN_PASS", "admin123")


def _extract_csrf(html: str) -> str:
    m = re.search(r'name="_csrf"\s+value="([^"]+)"', html)
    assert m, "Không tìm thấy CSRF token trong biểu mẫu HTML"
    return m.group(1)


def _make_unique_jpeg_bytes(seed_color: tuple[int, int, int]) -> bytes:
    img = Image.new("RGB", (640, 480), color=seed_color)
    # Vẽ một hình chữ nhật trắng ở giữa để ảnh có cấu trúc rõ ràng
    for x in range(180, 460):
        for y in range(120, 320):
            img.putpixel((x, y), (245, 245, 245))
    buf = io.BytesIO()
    img.save(buf, format="JPEG", quality=88)
    return buf.getvalue()


@pytest.fixture()
def admin_session():
    s = requests.Session()
    # 1. Chưa đăng nhập truy cập trang quản trị phải bị chuyển hướng tới /login
    r_unauth = s.get(f"{PHP_URL}/admin/images", allow_redirects=False, timeout=10)
    assert r_unauth.status_code in (301, 302)
    assert "/login" in r_unauth.headers.get("Location", "")

    # 2. Mở /login lấy CSRF và thử đăng nhập sai mật khẩu trước
    login_page = s.get(f"{PHP_URL}/login", timeout=10)
    assert login_page.status_code == 200
    csrf = _extract_csrf(login_page.text)

    bad_login = s.post(
        f"{PHP_URL}/login",
        data={"_csrf": csrf, "username": ADMIN_USER, "password": "wrong-password"},
        allow_redirects=True,
        timeout=10,
    )
    assert "không chính xác" in bad_login.text.lower()

    # 3. Đăng nhập đúng tài khoản quản trị
    csrf2 = _extract_csrf(bad_login.text)
    ok_login = s.post(
        f"{PHP_URL}/login",
        data={"_csrf": csrf2, "username": ADMIN_USER, "password": ADMIN_PASS},
        allow_redirects=True,
        timeout=10,
    )
    assert ok_login.status_code == 200
    assert "/admin/images" in ok_login.url
    assert "Quản lý kho ảnh" in ok_login.text
    return s


def test_full_admin_lifecycle_upload_dedup_hide_edit_delete(admin_session: requests.Session):
    """Kiểm tra trọn vòng đời Chức năng 1: Tạo BST -> Upload -> Chống trùng SHA-256 -> Ẩn/Hiện -> Sửa -> Gỡ."""
    # 1. Tạo bộ sưu tập test
    col_page = admin_session.get(f"{PHP_URL}/admin/collections", timeout=10)
    assert col_page.status_code == 200
    csrf = _extract_csrf(col_page.text)

    col_name = "Bộ sưu tập kiểm thử tự động E2E"
    r_col = admin_session.post(
        f"{PHP_URL}/admin/collections/create",
        data={"_csrf": csrf, "name": col_name, "description": "Kiểm thử tự động", "is_public": "1"},
        allow_redirects=True,
        timeout=10,
    )
    assert r_col.status_code == 200
    assert col_name in r_col.text

    # Lấy collection_id từ trang upload
    up_page = admin_session.get(f"{PHP_URL}/admin/images/upload", timeout=10)
    assert up_page.status_code == 200
    m_col = re.search(rf'<option value="([^"]+)"[^>]*>\s*{re.escape(col_name)}\s*</option>', up_page.text)
    assert m_col, "Không tìm thấy bộ sưu tập vừa tạo trong form upload"
    col_id = m_col.group(1)
    csrf_up = _extract_csrf(up_page.text)

    # 2. Upload ảnh thật (JPEG hợp lệ)
    img_bytes = _make_unique_jpeg_bytes((42, 95, 160))
    unique_title = "Ảnh kiểm thử vòng đời E2E độc nhất 98765"
    r_upload = admin_session.post(
        f"{PHP_URL}/admin/images/upload",
        data={
            "_csrf": csrf_up,
            "title": unique_title,
            "collection_id": col_id,
            "description_tags": "bảng trắng kiểm thử tự động e2e",
            "author_name": "Kiểm thử viên Nhóm 1",
            "source_url": "Tự tạo cho kiểm thử tự động E2E",
            "license_code": "CC-BY-4.0",
            "license_url": "",
            "attribution_note": "Ghi công kiểm thử",
            "status": "published",
        },
        files={"image_file": ("e2e_test_photo.jpg", img_bytes, "image/jpeg")},
        allow_redirects=True,
        timeout=45,
    )
    assert r_upload.status_code == 200
    assert unique_title in r_upload.text
    assert "lập chỉ mục SigLIP thành công" in r_upload.text

    # Tìm image_id mới tạo từ link edit
    m_img = re.search(
        rf'{re.escape(unique_title)}.*?/admin/images/([^/"]+)/edit',
        r_upload.text,
        flags=re.DOTALL,
    )
    assert m_img, "Không tìm thấy ID ảnh vừa tải lên"
    image_id = m_img.group(1)

    try:
        # 3. Thử upload lại ĐÚNG TỆP ẢNH ĐÓ -> phải chặn chống trùng SHA-256 (không tạo bản ghi trùng)
        up_page2 = admin_session.get(f"{PHP_URL}/admin/images/upload", timeout=10)
        r_dup = admin_session.post(
            f"{PHP_URL}/admin/images/upload",
            data={
                "_csrf": _extract_csrf(up_page2.text),
                "title": "Bản sao trùng lặp",
                "collection_id": col_id,
                "author_name": "Kiểm thử viên Nhóm 1",
                "source_url": "Tự tạo",
                "license_code": "CC-BY-4.0",
                "status": "published",
            },
            files={"image_file": ("e2e_test_photo_copy.jpg", img_bytes, "image/jpeg")},
            allow_redirects=True,
            timeout=20,
        )
        assert r_dup.status_code == 200
        assert "đã tồn tại trong kho" in r_dup.text.lower()
        assert f"/admin/images/{image_id}/edit" in r_dup.url

        # 4. Ẩn ảnh -> ảnh phải biến mất ngay khỏi API tìm kiếm công khai và trả 404 với khách
        list_page = admin_session.get(f"{PHP_URL}/admin/images", timeout=10)
        r_hide = admin_session.post(
            f"{PHP_URL}/admin/images/{image_id}/toggle",
            data={"_csrf": _extract_csrf(list_page.text)},
            allow_redirects=True,
            timeout=15,
        )
        assert r_hide.status_code == 200
        assert "Đã ẩn ảnh" in r_hide.text

        pub_after_hide = requests.get(
            f"{PHP_URL}/api/public/search",
            params={"q": "bảng trắng kiểm thử tự động e2e", "limit": 50, "apply_threshold": "0"},
            timeout=15,
        ).json()
        assert image_id not in [x["id"] for x in pub_after_hide["results"]]

        guest_detail = requests.get(f"{PHP_URL}/image/{image_id}", timeout=10)
        assert guest_detail.status_code == 404

        # 5. Công bố lại ảnh -> ảnh quay lại tìm kiếm công khai
        r_pub = admin_session.post(
            f"{PHP_URL}/admin/images/{image_id}/toggle",
            data={"_csrf": _extract_csrf(r_hide.text)},
            allow_redirects=True,
            timeout=30,
        )
        assert r_pub.status_code == 200
        assert "Đã công bố lại" in r_pub.text

        pub_after_show = requests.get(
            f"{PHP_URL}/api/public/search",
            params={"q": "bảng trắng kiểm thử tự động e2e", "limit": 50, "apply_threshold": "0"},
            timeout=15,
        ).json()
        assert image_id in [x["id"] for x in pub_after_show["results"]]

        # 6. Chỉnh sửa metadata & tác giả -> cập nhật đúng trên trang chi tiết
        edit_page = admin_session.get(f"{PHP_URL}/admin/images/{image_id}/edit", timeout=10)
        r_edit = admin_session.post(
            f"{PHP_URL}/admin/images/{image_id}/edit",
            data={
                "_csrf": _extract_csrf(edit_page.text),
                "title": unique_title + " (Đã sửa)",
                "collection_id": col_id,
                "description_tags": "metadata đã cập nhật e2e",
                "author_name": "Tác giả Đã Cập Nhật",
                "source_url": "Nguồn đã cập nhật",
                "license_code": "CC0-1.0",
                "license_url": "",
                "attribution_note": "Ghi công mới",
                "status": "published",
            },
            allow_redirects=True,
            timeout=30,
        )
        assert r_edit.status_code == 200
        detail_after_edit = requests.get(f"{PHP_URL}/image/{image_id}", timeout=10)
        assert detail_after_edit.status_code == 200
        assert "Tác giả Đã Cập Nhật" in detail_after_edit.text
        assert "CC0-1.0" in detail_after_edit.text
    finally:
        # 7. Gỡ ảnh test và xóa bộ sưu tập test để giữ kho sạch 15 ảnh chuẩn
        lp = admin_session.get(f"{PHP_URL}/admin/images", timeout=10)
        admin_session.post(
            f"{PHP_URL}/admin/images/{image_id}/delete",
            data={"_csrf": _extract_csrf(lp.text)},
            allow_redirects=True,
            timeout=15,
        )
        cp = admin_session.get(f"{PHP_URL}/admin/collections", timeout=10)
        admin_session.post(
            f"{PHP_URL}/admin/collections/{col_id}/delete",
            data={"_csrf": _extract_csrf(cp.text)},
            allow_redirects=True,
            timeout=10,
        )

    # Xác nhận ảnh đã bị gỡ hoàn toàn khỏi tìm kiếm
    pub_after_del = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "bảng trắng", "limit": 50, "apply_threshold": "0"},
        timeout=15,
    ).json()
    assert image_id not in [x["id"] for x in pub_after_del["results"]]


def test_eval_screen_and_embed_cors(admin_session: requests.Session):
    """Kiểm tra Chức năng 4 (Rà soát kết quả 1 & 2 thuộc tính) và Chức năng 5 (CORS API nhúng)."""
    # Chức năng 4: chạy đánh giá toàn bộ mô tả thử trên màn hình web quản trị
    r_eval = admin_session.get(f"{PHP_URL}/admin/eval", params={"run": "1", "mode": "hybrid"}, timeout=60)
    assert r_eval.status_code == 200
    assert "Truy vấn 1 thuộc tính" in r_eval.text
    assert "Truy vấn 2 thuộc tính" in r_eval.text
    assert "Top-1:" in r_eval.text and "MRR:" in r_eval.text
    assert "Đạt: Đứng trước ảnh khớp 1 thuộc tính" in r_eval.text

    # Chức năng 5: kiểm tra CORS header của Public API nhúng
    r_api = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "phòng máy có bảng trắng", "limit": 4},
        timeout=15,
    )
    assert r_api.status_code == 200
    assert r_api.headers.get("Access-Control-Allow-Origin") == "*"
    data = r_api.json()
    assert data["count"] >= 2
    assert data["results"][0]["id"] in ("img-01", "img-02")

    # Kiểm tra trang sinh mã nhúng
    r_gen = requests.get(f"{PHP_URL}/embed/code", timeout=10)
    assert r_gen.status_code == 200
    assert "<iframe" in r_gen.text or "&lt;iframe" in r_gen.text
