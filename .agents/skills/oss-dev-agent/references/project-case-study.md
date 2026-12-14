# Case Study Áp dụng Thực tế: Đề tài 21 — FIT4111 (Kho ảnh tra cứu tiếng Việt)

Tài liệu minh họa cách AI Agent sử dụng Skill `oss-dev-agent` trên dự án thực tế **Kho ảnh tra cứu bằng mô tả tiếng Việt** (`PTPMMNM_KHMT-18-01_NHOM_1`).

---

## 1. Bối cảnh dự án
- **Repository:** `https://github.com/trananhpham/PTPMMNM_KHMT-18-01_NHOM_1`
- **Giấy phép dự án:** `MIT License`
- **Kiến trúc đa ngôn ngữ:**
  - **Web PHP 8.2+ (MVC + Repository Pattern):** Giao diện người dùng, quản trị kho ảnh, phân quyền công bố (`published`), trang nhúng `/embed`, Public CORS API `/api/public/search`, chuyển đổi CSDL linh hoạt (`pgsql` / `mysql` / `mongodb`).
  - **Dịch vụ AI Python (FastAPI + Uvicorn):** Tải mô hình `google/siglip-base-patch16-256-multilingual` (**Apache-2.0**), tách mệnh đề tiếng Việt đa thuộc tính (`có`, `với`, `và`, `kèm`, `cùng`) + phép hội mờ Gödel t-norm + chuẩn hóa z-score khử modality gap.
  - **Dữ liệu mẫu:** 45 ảnh thật từ Wikimedia Commons (`CC0-1.0`, `CC-BY-4.0`, `CC-BY-SA-4.0`) có đầy đủ ghi công chuẩn TASL trong `data/metadata.csv` và `THIRD_PARTY_LICENSES.md`.

---

## 2. Cách Skill `oss-dev-agent` kiểm soát các rủi ro đặc thù

| Rủi ro thường gặp khi AI code dự án OSS | Cơ chế kiểm soát của Skill `oss-dev-agent` |
| :--- | :--- |
| AI đẩy nhầm `.env` (chứa mật khẩu DB) hoặc `.venv` (~500 MB) lên GitHub | Bước 4 chạy `check_oss_readiness.py` + `git status` phát hiện tệp nhạy cảm và kiểm tra `.gitignore` |
| Người dùng/giảng viên khó cài đặt vì `README.md` đặt lý thuyết/kiến trúc lên trước | Quy chuẩn tài liệu đặt **Mục 1: Cài đặt & Chạy nhanh** lên đầu (hỗ trợ cả Linux & Windows), kiến trúc để sau |
| Dùng ảnh mẫu không rõ bản quyền hoặc mất ghi công khi nhúng `<iframe>` | Ràng buộc TASL bắt buộc (`author_name`, `source_url`, `license_code`) ở cả DB, Web, `/embed` và API |
| Sửa code AI làm sai lệch phân phối SigLIP (quên `padding="max_length"`) | Yêu cầu chạy `pytest -v tests/` (ca demo `"phòng máy có bảng trắng"`) & `benchmark.py` trước khi mở PR |
| Lỗi tải trọng số HuggingFace trên mạng chặn `xethub.hf.co` | Ghi nhận giải pháp chuẩn (`HF_HUB_DISABLE_XET=1` / mirror / local path) vào README và runbook |

---

## 3. Lệnh kiểm chứng đầy đủ trên dự án mẫu
```bash
# 1. Đánh giá độ sẵn sàng mã nguồn mở
python scripts/check_oss_readiness.py /path/to/PTPMMNM_KHMT-18-01_NHOM_1

# 2. Kiểm thử 5 lớp SQL Repository (PDO)
php tests/test_sql_repositories.php

# 3. Kiểm thử E2E PHP <-> Python (ca demo bảo vệ, bảo mật, ghi công)
pytest -v tests/

# 4. Benchmark 20 truy vấn tiếng Việt (1 & 2 thuộc tính)
python python-service/scripts/benchmark.py
```
