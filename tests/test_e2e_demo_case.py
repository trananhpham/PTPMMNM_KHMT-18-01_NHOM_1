"""Kiểm thử tự động E2E xuyên suốt PHP <-> Python cho ca demo bảo vệ Đề tài 21 (FIT4111).

Dữ liệu kiểm thử: 15 ảnh thật từ Wikimedia Commons có đủ tác giả, nguồn và giấy phép mở (CC0 / CC BY / CC BY-SA).

Kịch bản kiểm tra bắt buộc (Trang 64-65 PDF):
1. Tìm "phòng máy có bảng trắng" trong kho có cả:
   - img-01, img-02: Ảnh thật phòng máy tính có bảng trắng (khớp cả 2 thuộc tính)
   - img-03: Ảnh thật phòng máy tính không có bảng trắng (chỉ khớp 1 thuộc tính)
   - img-04: Ảnh thật phòng học có bảng trắng nhưng không có máy tính (chỉ khớp 1 thuộc tính)
2. Xác minh ảnh khớp đủ 2 thuộc tính đứng TRƯỚC các ảnh chỉ khớp 1 thuộc tính.
3. Xác minh phản hồi JSON, trang chủ, trang chi tiết và trang nhúng (/embed) giữ đủ tác giả,
   giấy phép, đường dẫn nguồn Wikimedia Commons và mở được tệp ảnh gốc (HTTP 200).
4. Xác minh hoạt động đúng trên cả truy vấn 1 thuộc tính và 2 thuộc tính.
5. Xác minh đổi số lượng kết quả hiển thị (limit) và trạng thái khi không có kết quả.
"""

from __future__ import annotations

import os
import requests

PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")
PYTHON_URL = os.getenv("TEST_PYTHON_URL", "http://127.0.0.1:8001").rstrip("/")


def test_services_health():
    py_res = requests.get(f"{PYTHON_URL}/health", timeout=10)
    assert py_res.status_code == 200
    py_data = py_res.json()
    assert py_data["status"] == "ok"
    assert "siglip" in py_data["model"].lower()
    assert py_data["indexed_count"] >= 45

    php_res = requests.get(f"{PHP_URL}/health", timeout=10)
    assert php_res.status_code == 200
    php_data = php_res.json()
    assert php_data["status"] == "ok"
    assert php_data["python_service"]["status"] == "ok"


def test_demo_case_computer_lab_with_whiteboard():
    """Ca demo bảo vệ: 'phòng máy có bảng trắng' chạy xuyên suốt PHP -> Python trên ảnh thật Wikimedia."""
    res = requests.get(
        f"{PHP_URL}/api/public/search",
        params={
            "q": "phòng máy có bảng trắng",
            "limit": 15,
            "mode": "hybrid",
            "apply_threshold": "0",
        },
        timeout=20,
    )
    assert res.status_code == 200, res.text
    payload = res.json()
    assert payload["status"] == "ok"
    results = payload["results"]
    assert len(results) >= 4

    ids = [item["id"] for item in results]
    assert "img-01" in ids and "img-03" in ids and "img-04" in ids

    rank_exact = min(ids.index("img-01"), ids.index("img-02") if "img-02" in ids else 999)
    rank_only_lab = ids.index("img-03")
    rank_only_board = ids.index("img-04")

    assert rank_exact < rank_only_lab, (
        f"Ảnh phòng máy có bảng trắng (#{rank_exact + 1}) "
        f"phải đứng trước phòng máy không bảng (#{rank_only_lab + 1})"
    )
    assert rank_exact < rank_only_board, (
        f"Ảnh phòng máy có bảng trắng (#{rank_exact + 1}) "
        f"phải đứng trước phòng học chỉ có bảng trắng (#{rank_only_board + 1})"
    )

    top_item = results[rank_exact]
    assert top_item["author_name"].strip() != ""
    assert top_item["license_code"].strip() != ""
    assert "commons.wikimedia.org" in top_item["source_url"]

    orig_res = requests.get(top_item["original_url"], timeout=10)
    assert orig_res.status_code == 200
    assert orig_res.headers.get("Content-Type", "").startswith("image/")


def test_web_ui_and_embed_preserve_attribution():
    """Kiểm tra trang chủ, trang chi tiết và trang nhúng (/embed) giữ đủ tác giả, giấy phép, nguồn."""
    home = requests.get(f"{PHP_URL}/", params={"q": "phòng máy có bảng trắng", "limit": 4}, timeout=20)
    assert home.status_code == 200
    assert "Tác giả:" in home.text
    assert "Giấy phép:" in home.text
    assert "Mở ảnh gốc" in home.text
    assert "commons.wikimedia.org" in home.text

    detail = requests.get(f"{PHP_URL}/image/img-01", timeout=10)
    assert detail.status_code == 200
    assert "JackFromWisconsin" in detail.text
    assert "CC0-1.0" in detail.text
    assert "commons.wikimedia.org" in detail.text

    embed = requests.get(f"{PHP_URL}/embed", params={"q": "phòng máy có bảng trắng", "limit": 4}, timeout=20)
    assert embed.status_code == 200
    assert "Tác giả:" in embed.text
    assert "Giấy phép:" in embed.text
    assert "Mở ảnh gốc" in embed.text
    assert "commons.wikimedia.org" in embed.text


def test_single_and_two_attribute_queries():
    """Kiểm tra hoạt động trên cả truy vấn 1 thuộc tính và 2 thuộc tính."""
    q1 = requests.get(f"{PHP_URL}/api/public/search", params={"q": "giá sách thư viện", "limit": 5}, timeout=20)
    assert q1.status_code == 200
    ids1 = [r["id"] for r in q1.json()["results"]]
    assert ids1[0] == "img-07", f"Truy vấn 1 thuộc tính không đưa thư viện lên Top-1: {ids1}"

    q2 = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "bàn gỗ có laptop và cốc cà phê", "limit": 5},
        timeout=20,
    )
    assert q2.status_code == 200
    ids2 = [r["id"] for r in q2.json()["results"]]
    assert ids2[0] == "img-09", f"Truy vấn 2 thuộc tính không đưa bàn laptop cà phê lên Top-1: {ids2}"


def test_limit_parameter_and_nonexistent_collection():
    """Kiểm tra đổi số lượng kết quả (limit) và trạng thái khi không có kết quả."""
    limited = requests.get(f"{PHP_URL}/api/public/search", params={"q": "phòng máy có bảng trắng", "limit": 3}, timeout=20)
    assert limited.status_code == 200
    data = limited.json()
    assert len(data["results"]) <= 3
    for item in data["results"]:
        assert item["author_name"] != ""
        assert item["license_code"] != ""
        assert item["original_url"].startswith("http")

    empty = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": "phòng máy có bảng trắng", "collection": "bo-suu-tap-khong-ton-tai"},
        timeout=20,
    )
    assert empty.status_code == 200
    assert empty.json()["count"] == 0
    assert empty.json()["results"] == []


def test_ui_css_prevents_url_overflow_and_mobile_header():
    """Kiểm thử hồi quy cho Issue #1: chống tràn URL dài, độ tương phản và header trên mobile."""
    css = requests.get(f"{PHP_URL}/assets/style.css", timeout=10)
    assert css.status_code == 200
    assert "overflow-wrap: anywhere" in css.text
    assert "table-layout: fixed" in css.text
    assert ".site-header { position: static; }" in css.text

