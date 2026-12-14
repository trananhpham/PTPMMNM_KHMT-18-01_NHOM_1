# Phân công Vai trò, Quy tắc Nhánh & Sơ đồ Kiến trúc — Nhóm 1 (FIT4111)

- **Lớp / Nhóm:** KHMT 18-01 — **Nhóm 1** (3 thành viên)
- **Đề tài:** Đề tài 21 (FIT4111) — **Kho ảnh tra cứu bằng mô tả tiếng Việt** (`PHP 8.3 MVC + Python FastAPI SigLIP Multilingual + MongoDB / MySQL 8 / PostgreSQL`)
- **Repository:** https://github.com/trananhpham/PTPMMNM_KHMT-18-01_NHOM_1

---

## 1. Bảng phân công tổng quan & Quy ước màu sắc

| Thành viên | Vai trò chính | Màu đánh dấu | Quy tắc nhánh cá nhân | Tỷ trọng |
| :--- | :--- | :--- | :--- | :---: |
| **Phạm Vũ Trần Anh** *(Nhóm trưởng)* | Kiến trúc lõi, Dịch vụ AI SigLIP, Bảo mật & DevOps / OSS | **Xanh dương đậm** (`#1D4ED8` / nền `#DBEAFE`) | `trananhpv/*`, `trananhpv/feat/*`, `trananhpv/fix/*`, `trananhpv/docs/*`, `trananhpv/ci/*` | ~33,3% |
| **Nguyễn Đức Dũng** | Backend PHP, CSDL Đa Driver (MySQL/PgSQL/SQLite/Mongo), Quản trị & Bulk Import | **Xanh lá đậm** (`#15803D` / nền `#DCFCE7`) | `dungnd/*`, `dungnd/feat/*`, `dungnd/fix/*`, `dungnd/db/*`, `dungnd/test/*` | ~33,3% |
| **Đào Văn Huy Bình** | Frontend/UX, Tra cứu & Nhúng Embed, Màn hình Eval, Dữ liệu Wikimedia & Benchmark | **Cam đậm** (`#C2410C` / nền `#FFEDD5`) | `binhdvh/*`, `binhdvh/feat/*`, `binhdvh/fix/*`, `binhdvh/ui/*`, `binhdvh/data/*` | ~33,3% |

---

## 2. Sơ đồ Kiến trúc Tổng thể 3 màu (Nhóm 1)

![Sơ đồ kiến trúc tổng thể Nhóm 1 (3 màu)](architecture/00_so_do_kien_truc_tong_the_Nhom_1.png)

---

## 3. Chi tiết Đóng góp & Sơ đồ Đánh màu từng thành viên

### 3.1. Phạm Vũ Trần Anh — Màu Xanh dương (`#1D4ED8`) · Nhánh `trananhpv/*`

**Quy tắc nhánh:**
```text
trananhpv/*
trananhpv/feat/*
trananhpv/fix/*
trananhpv/docs/*
trananhpv/ci/*
```

**Phạm vi đóng góp & tệp phụ trách:**
- **2A. Core, Xác thực & Bảo mật PHP:** `php-app/public/index.php`, `php-app/src/bootstrap.php`, `AppConfig.php`, `AuthController.php` (đăng nhập/đăng xuất, CSRF, session), `RateLimiterService.php` (chống brute-force `/login` & spam `/api/public/search`), `PythonClientService.php` (`CURLOPT_NOPROXY`, timeout safe, `X-Internal-Token`).
- **3A & 3B. Dịch vụ AI Python (FastAPI + SigLIP Multilingual):** `python-service/app/main.py`, `schemas.py`, `config.py`, `model.py` (`padding="max_length"`, tách mệnh đề đa thuộc tính & phủ định `không có ...`), `index_store.py` (Gödel t-norm `min`, z-score khử modality gap, tìm tiếng Việt không dấu, `POST /similar` Image-to-Image), `tests/test_unit_index_store.py`.
- **4A. DevOps, CI/CD & Chuẩn hóa Mã nguồn mở:** `.github/workflows/ci.yml` (PHP lint, SQLite & MySQL 8.0 CI, kiểm toán OSS), `docker-compose.yml`, `docker/*.Dockerfile`, `README.md`, `SECURITY.md`, `CHANGELOG.md`, `CODE_OF_CONDUCT.md`, `.agents/skills/*`.

![Sơ đồ kiến trúc phần Phạm Vũ Trần Anh](architecture/01_so_do_kien_truc_Pham_Vu_Tran_Anh.png)

---

### 3.2. Nguyễn Đức Dũng — Màu Xanh lá (`#15803D`) · Nhánh `dungnd/*`

**Quy tắc nhánh:**
```text
dungnd/*
dungnd/feat/*
dungnd/fix/*
dungnd/db/*
dungnd/test/*
```

**Phạm vi đóng góp & tệp phụ trách:**
- **1C & 2C. Quản trị Kho ảnh, Lưu trữ & Đồng bộ chỉ mục:** `AdminController.php`, `Views/admin/collections.php`, `images.php`, `image_form.php`, `bulk_import.php` (nhập hàng loạt ZIP + CSV chống Zip-Slip), `ImageStorageService.php` (kiểm tra MIME thực, SHA-256 chống trùng, sinh thumbnail GD), `IndexSyncService.php` (đồng bộ vector DB ↔ Python, retry index, re-index toàn kho).
- **2D. Tầng Repository Đa Driver:** `RepositoryFactory.php`, 5 hợp đồng `Contracts/*RepositoryInterface.php`, `PdoConnection.php` (MySQL 8 / PostgreSQL / SQLite auto-init), 5 lớp `Sql*Repository.php` (tương thích MySQL 8 strict mode `PARAM_INT`, phân trang `listPaginated` với `LIMIT/OFFSET`), 5 lớp `Mongo*Repository.php` và `MongoBridgeClient.php`.
- **3C & 4C. MongoDB Dev Bridge, CSDL 6 bảng & Kiểm thử:** `python-service/app/mongo_bridge.py`, `database/schema_mysql.sql`, `database/schema_pgsql.sql`, `database/seed.php`, `tests/test_sql_repositories.php`, `tests/test_mysql_repositories.php`, `tests/test_full_workflow.py`, `tests/test_security_and_resilience.py`.

![Sơ đồ kiến trúc phần Nguyễn Đức Dũng](architecture/02_so_do_kien_truc_Nguyen_Duc_Dung.png)

---

### 3.3. Đào Văn Huy Bình — Màu Cam (`#C2410C`) · Nhánh `binhdvh/*`

**Quy tắc nhánh:**
```text
binhdvh/*
binhdvh/feat/*
binhdvh/fix/*
binhdvh/ui/*
binhdvh/data/*
```

**Phạm vi đóng góp & tệp phụ trách:**
- **1A, 1B & 1D. Giao diện Web, Copy TASL 1 chạm, Nhúng Embed & Eval UI:** `Views/layouts/main.php`, `Views/gallery/*` (phân trang, sắp xếp, chi tiết ghi công TASL 3 định dạng Plain/HTML/Markdown, lưới ảnh tương tự thị giác), `Views/embed/*` (`/embed`, `/embed/code`), `Views/admin/eval.php`, `public/assets/style.css` (`--iv-*` chống tràn URL mobile), `public/assets/app.js`, `examples/embed-demo.html`.
- **2B. Controllers Tra cứu, Nhúng & Rà soát Eval:** `GalleryController.php` (`/`, `/image/{id}`, `/api/public/search`, `/api/public/similar`, `/api/public/collections` với lọc 2 lớp `published` & CORS), `EmbedController.php`, `EvalController.php`.
- **4B. Bộ dữ liệu Wikimedia Commons & Đánh giá thực nghiệm:** 45 ảnh thật trong `data/sample_images/` (5 bộ sưu tập), `data/metadata.csv` (chuẩn TASL), `data/eval_queries.csv` (20 câu truy vấn 1 & 2 thuộc tính), `THIRD_PARTY_LICENSES.md`, `scripts/fetch_wikimedia_samples.py`, `python-service/scripts/benchmark.py`, `tests/test_e2e_demo_case.py`, `tests/test_v11_enhancements.py`.

![Sơ đồ kiến trúc phần Đào Văn Huy Bình](architecture/03_so_do_kien_truc_Dao_Van_Huy_Binh.png)
