---
name: vietnamese-image-vault
description: >-
  Workflow, architecture rules, and operational runbook for the Vietnamese Image
  Retrieval Vault (Đề tài 21 — FIT4111: PHP 8.2+ MVC + Python FastAPI SigLIP
  Multilingual + PostgreSQL/MySQL/MongoDB). Use when installing, running,
  modifying, seeding, re-indexing, evaluating, or troubleshooting this project.
---

# Vietnamese Image Retrieval Vault (Đề tài 21 — FIT4111)

## 1. Phạm vi & Bối cảnh đề tài
Dự án xây dựng **Kho ảnh tra cứu bằng mô tả tiếng Việt** với 5 nhóm chức năng bắt buộc:
1. Quản lý bộ sưu tập, tải ảnh chống trùng (MIME, kích thước, SHA-256) và bắt buộc ghi công chuẩn TASL (`author_name`, `source_url`, `license_code`).
2. Duyệt kho ảnh, xem chi tiết ghi công và mở tệp ảnh gốc độ phân giải đầy đủ.
3. Tìm kiếm bằng mô tả tiếng Việt (1 thuộc tính và đa thuộc tính) qua dịch vụ AI **SigLIP Multilingual**.
4. Rà soát chất lượng tìm kiếm (`/admin/eval`), đối chiếu ảnh khớp đủ vs khớp 1 phần, sửa metadata và dựng lại chỉ mục (`Re-index`).
5. Nhúng thư viện sang trang web độc lập qua `/embed` (iframe) và `/api/public/search` (CORS), luôn giữ đầy đủ ghi công.

---

## 2. Quy trình Cài đặt & Khởi chạy chuẩn

### Bước 1 — Chuẩn bị môi trường & cấu hình `.env`
1. Tạo `.env` từ `.env.example` ở thư mục gốc dự án.
2. Chọn `DB_DRIVER`:
   - `pgsql` hoặc `mysql`: dùng PDO trực tiếp ([PdoConnection.php](../../../php-app/src/Repositories/Sql/PdoConnection.php)), nạp schema từ `database/schema_pgsql.sql` hoặc `database/schema_mysql.sql`.
   - `mongodb`: khởi động `mongod` (`127.0.0.1:27017`) hoặc cấu hình `MONGODB_URI`; dịch vụ Python tự gắn internal bridge `/_internal/mongo`.
3. Đảm bảo PHP 8.2+ đã bật đủ extension: `curl`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo` (kèm `pdo_pgsql`/`pdo_mysql` nếu dùng SQL).
4. Tạo thư mục lưu trữ ảnh:
   - `php-app/public/storage/uploads/originals`
   - `php-app/public/storage/uploads/thumbs`

### Bước 2 — Khởi động dịch vụ AI Python (cổng `8001`)
```bash
cd python-service
uvicorn app.main:app --host 127.0.0.1 --port 8001
```
- Chờ `GET http://127.0.0.1:8001/health` trả `{"status": "ok"}`.
- **Xử lý sự cố tải model:** Nếu `hf-xet` lỗi kết nối `xethub.hf.co`, đặt `HF_HUB_DISABLE_XET=1` hoặc tải trọng số về thư mục cục bộ rồi trỏ `SIGLIP_MODEL_NAME` tới đường dẫn thư mục đó.

### Bước 3 — Nạp dữ liệu mẫu & Lập chỉ mục
```bash
php database/seed.php
```
- Tạo tài khoản admin mặc định (`DEMO_ADMIN_USER` / `DEMO_ADMIN_PASS`), 5 bộ sưu tập, 45 ảnh Wikimedia Commons từ `data/metadata.csv`, 20 câu đánh giá từ `data/eval_queries.csv` và đồng bộ vector lên Python.

### Bước 4 — Khởi động Web PHP (cổng `8080`)
```bash
php -S 127.0.0.1:8080 -t php-app/public php-app/public/index.php
```

---

## 3. Ràng buộc kỹ thuật bắt buộc khi sửa mã nguồn

### A. Tầng AI Python (`python-service/app/`)
- **SigLIP tokenization (`model.py`):** Khi gọi `processor(text=...)` **bắt buộc** giữ `padding="max_length"` và `truncation=True` để khớp phân phối huấn luyện của `google/siglip-base-patch16-256-multilingual`.
- **Tương thích `transformers` v4 & v5:** Luôn trích tensor qua helper `_extract_feature_tensor()` (`pooler_output` / `image_embeds` / `text_embeds` / `last_hidden_state[:, 0]`) và chuẩn hóa L2.
- **Xếp hạng đa thuộc tính (`index_store.py`):**
  - Tách mệnh đề tiếng Việt theo từ nối tự nhiên (`có`, `với`, `và`, `kèm`, `cùng`) và áp dụng phép hội mờ Gödel t-norm (`min`) chống thiên lệch 1 thuộc tính.
  - Khi trộn `hybrid` (thị giác + metadata), luôn chuẩn hóa z-score để khử modality gap giữa cross-modal và intra-modal, đồng thời giữ ngưỡng lọc (`apply_threshold`) dựa trên điểm gốc.

### B. Tầng Web PHP (`php-app/src/`)
- **Độc lập CSDL (`RepositoryFactory`):** Mọi thao tác đọc/ghi dữ liệu chỉ đi qua 5 interface trong `php-app/src/Repositories/Contracts/`. Không viết câu truy vấn SQL hay Mongo trực tiếp trong Controller/View.
- **Kiểm soát quyền hiển thị (`published`):** PHP luôn gửi `candidate_ids` của ảnh `published` sang Python và lọc lại một lần nữa bằng `findByIds($rankedIds, true)` khi nhận kết quả để ảnh `hidden`/`deleted` không bao giờ lọt ra ngoài.
- **Khả năng chịu lỗi (Resilience):** Mọi lời gọi sang Python phải qua `PythonClientService` (có timeout rõ ràng). Khi upload mà Python lỗi/timeout, vẫn lưu ảnh với `index_status = 'failed'` và hiển thị nút **Thử lập chỉ mục lại** thay vì tạo bản ghi trùng.
- **Bảo mật & Ghi công:** Mọi form POST trong `/admin/*` phải kiểm tra `verify_csrf()`; mọi thẻ ảnh ở `/`, `/image/{id}`, `/embed`, `/api/public/search` phải hiển thị đủ `author_name`, `license_code`, `source_url` và đường dẫn mở tệp gốc.

---

## 4. Quy trình Kiểm thử & Xác minh sau thay đổi
1. **Kiểm thử 5 lớp SQL Repository (PDO / SQLite in-memory):**
   ```bash
   php tests/test_sql_repositories.php
   ```
2. **Kiểm thử Health check hai dịch vụ:**
   - `GET http://127.0.0.1:8001/health` (`indexed_count >= 45`)
   - `GET http://127.0.0.1:8080/health` (`python_service.status == "ok"`)
3. **Kiểm thử E2E, Workflow & Bảo mật (12 ca):**
   ```bash
   pytest -v tests/
   ```
   - Xác minh ca demo bảo vệ `"phòng máy có bảng trắng"` xếp `img-01`/`img-02` đứng trước ảnh khớp 1 phần (`img-03`, `img-04`).
4. **Đo Benchmark 1 & 2 thuộc tính (20 truy vấn / 45 ảnh):**
   ```bash
   python python-service/scripts/benchmark.py
   ```
   - Kiểm tra Top-1, Top-3, MRR và tỷ lệ đứng trước ảnh khớp 1 phần ở cả 2 chế độ `vision_only` và `hybrid`.
