# Kho ảnh tra cứu bằng mô tả tiếng Việt (Đề tài 21 — FIT4111)

Ứng dụng web cho phép người dùng tra cứu ảnh trong kho bằng **mô tả tiếng Việt tự nhiên**, xem trước, mở tệp ảnh gốc và luôn nắm rõ **tác giả, nguồn và giấy phép tái sử dụng** của từng tệp — kể cả khi nhúng sang trang web độc lập và trên điện thoại.

---

## 1. Người dùng & Chức năng chính

### Vai trò người dùng
- **Người dùng cuối (Viewer):** Duyệt kho ảnh theo bộ sưu tập/giấy phép, nhập mô tả tiếng Việt để tìm ảnh, xem trang chi tiết đầy đủ ghi công (chuẩn TASL của Wikimedia Commons) và mở tệp ảnh gốc.
- **Người quản trị / phụ trách kho (Admin):** Quản lý bộ sưu tập, tải ảnh kèm thông tin ghi công bắt buộc, sửa/ẩn/gỡ ảnh (đồng bộ ngay với chỉ mục tìm kiếm), rà soát chất lượng tìm kiếm trên tập mô tả thử (1 & 2 thuộc tính), dựng lại chỉ mục (Re-index) và tạo mã nhúng.

### 5 nhóm chức năng bắt buộc
1. **Quản lý kho ảnh và giấy phép:** Tạo bộ sưu tập, tải ảnh (kiểm tra MIME/kích thước/SHA-256 chống trùng), bắt buộc khai báo tác giả, nguồn, giấy phép; sửa, ẩn hoặc gỡ ảnh tự động đồng bộ chỉ mục; khi dịch vụ AI lỗi/timeout vẫn giữ ảnh đã lưu kèm nút **Thử lập chỉ mục lại** mà không tạo bản ghi trùng.
2. **Duyệt và mở ảnh:** Lọc theo bộ sưu tập/giấy phép, xem ảnh thu nhỏ, mở tệp ảnh gốc độ phân giải đầy đủ và xem trang chi tiết ghi công.
3. **Tìm theo mô tả tiếng Việt:** PHP gửi câu mô tả và danh sách ảnh công bố (`published`) sang Python; Python xếp hạng bằng **SigLIP Multilingual** (`google/siglip-base-patch16-256-multilingual`); PHP lọc quyền công bố và hiển thị trạng thái rõ ràng khi đang xử lý, lỗi hoặc không có kết quả.
4. **Rà soát kết quả:** Đưa bộ mô tả thử (có phân loại **1 thuộc tính** và **2 thuộc tính**) vào hệ thống, xem hạng (Rank) ảnh đúng, đối chiếu trực tiếp với ảnh chỉ khớp 1 thuộc tính, sửa metadata hoặc bấm **Dựng lại chỉ mục (Re-index)** rồi kiểm tra lại.
5. **Nhúng thư viện:** Cung cấp trang nhúng `/embed` (iframe) và Public Read API `/api/public/search` (bật CORS), đi kèm ví dụ trang HTML độc lập [examples/embed-demo.html](examples/embed-demo.html) giữ nguyên tác giả, giấy phép và nút mở ảnh gốc.

---

## 2. Kiến trúc & Hợp đồng HTTP/JSON (PHP ↔ Python)

- **PHP 8.2+ (MVC nhẹ + Repository Pattern):** Xử lý giao diện, kiểm tra dữ liệu, phân quyền, nghiệp vụ, ghi CSDL qua `RepositoryFactory` (hỗ trợ PostgreSQL/MySQL bằng PDO cho bản bàn giao Linux, và MongoDB tạm cho giai đoạn phát triển).
- **Python 3.10+ (FastAPI + Uvicorn):** Dịch vụ AI độc lập tải mô hình `google/siglip-base-patch16-256-multilingual`, tính điểm kết hợp giữa thị giác và metadata (`Hybrid = alpha * S_vision + (1 - alpha) * S_meta`, hỗ trợ so sánh trực tiếp với chế độ `vision_only`).
- **Kho tệp ảnh:** Ảnh gốc lưu tại `php-app/public/storage/uploads/originals/`, ảnh thu nhỏ tại `php-app/public/storage/uploads/thumbs/`, tham chiếu đường dẫn & vector đặc trưng trong CSDL.

### Cấu trúc Yêu cầu / Phản hồi JSON mẫu

#### a) Lập chỉ mục ảnh — `POST /index-image`
```json
// Request
{
  "request_id": "req-001",
  "image_id": "demo-img-01",
  "image_path": "/abs/path/to/demo-img-01.png",
  "metadata_text": "Phòng máy tính A3 có bảng trắng. phòng thực hành máy tính có dãy màn hình và bảng trắng treo tường"
}

// Response (200 OK)
{
  "status": "indexed",
  "image_id": "demo-img-01",
  "model_name": "google/siglip-base-patch16-256-multilingual",
  "embedding_dim": 768,
  "vision_vector": [0.012, -0.044, "..."],
  "meta_vector": [0.031, 0.018, "..."],
  "latency_ms": 215
}
```

#### b) Tìm kiếm bằng mô tả tiếng Việt — `POST /search`
```json
// Request
{
  "query": "phòng máy có bảng trắng",
  "candidate_ids": ["demo-img-01", "demo-img-02", "demo-img-03"],
  "top_k": 12,
  "mode": "hybrid",
  "alpha": 0.8,
  "apply_threshold": true
}

// Response (200 OK)
{
  "query": "phòng máy có bảng trắng",
  "mode": "hybrid",
  "alpha": 0.8,
  "total_candidates": 3,
  "results": [
    {
      "image_id": "demo-img-01",
      "score": 0.2415,
      "vision_score": 0.2180,
      "meta_score": 0.3355,
      "siglip_prob": 0.784
    }
  ],
  "latency_ms": 148
}
```

---

## 3. Cấu hình máy đã thử, Phiên bản & Hướng dẫn Cài và Chạy (Linux)

### Môi trường đã kiểm chứng
- **PHP:** 8.3.37 (extensions: `pdo`, `pdo_pgsql`, `pdo_mysql`, `curl`, `gd`, `mbstring`, `fileinfo`, `openssl`).
- **Python:** 3.14.2 (tương thích Python 3.10+ trên Ubuntu/Debian Linux) — `torch`, `transformers`, `fastapi`, `uvicorn`, `sentencepiece`, `Pillow`, `numpy`.
- **CSDL:** PostgreSQL 15+ / MySQL 8.0+ (bản bàn giao Linux từ CSDL rỗng; hỗ trợ tạm MongoDB Atlas khi phát triển qua `DB_DRIVER=mongodb`).
- **Phần cứng thử nghiệm:** CPU đa nhân (chạy tốt không cần GPU; tự động tận dụng CUDA nếu có), RAM ≥ 8 GB, dung lượng trống ≥ 4 GB (lưu trọng số SigLIP ~1.5 GB).

### Cài đặt & chạy từ CSDL rỗng trên Linux (Ubuntu/Debian)

1. **Cài gói hệ thống:**
```bash
sudo apt update
sudo apt install -y php8.2-cli php8.2-pdo php8.2-pgsql php8.2-mysql php8.2-curl php8.2-gd php8.2-mbstring \
    python3 python3-venv python3-pip postgresql curl
```

2. **Tạo CSDL rỗng (ví dụ PostgreSQL):**
```bash
sudo -u postgres psql -c "CREATE DATABASE vietnamese_image_vault;"
```

3. **Tạo cấu hình mẫu `.env` và dựng môi trường bằng script Shell:**
```bash
cp .env.example .env
# Chỉnh sửa DB_DRIVER=pgsql (hoặc mysql) và DB_USER/DB_PASS trong .env
bash scripts/setup.sh
```

4. **Chạy ứng dụng (tự khởi động Python AI, nạp dữ liệu mẫu và chạy Web PHP):**
```bash
bash scripts/run.sh
```
- Web chính: `http://127.0.0.1:8080`
- Đăng nhập quản trị demo: `http://127.0.0.1:8080/login` (tài khoản mặc định trong `.env`: `admin` / `admin123`)
- Trang nhúng: `http://127.0.0.1:8080/embed`
- Tài liệu API Python (Swagger): `http://127.0.0.1:8001/docs`

5. **Chạy kiểm thử tự động PHP–Python & Benchmark:**
```bash
bash scripts/test.sh
```

*(Trên Windows để phát triển nhanh, chạy `powershell -ExecutionPolicy Bypass -File scripts\run_windows.ps1`.)*

---

## 4. Dữ liệu, Mô hình & Đánh giá kết quả

### Nguồn, phiên bản & giấy phép
- Mã nguồn dự án: **MIT License** ([LICENSE](LICENSE)).
- Trọng số mô hình AI: **`google/siglip-base-patch16-256-multilingual`** — **Apache-2.0** (HuggingFace).
- Toàn bộ thư viện bên thứ ba và bảng nguồn/giấy phép từng nhóm ảnh xem tại [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md) và [data/metadata.csv](data/metadata.csv).
- Bộ câu mô tả kiểm thử (1 thuộc tính và 2 thuộc tính, ghi rõ nhóm viết) lưu tại [data/eval_queries.csv](data/eval_queries.csv).

### Kết quả đánh giá thực nghiệm trên bộ 45 ảnh thật Wikimedia Commons (5 bộ sưu tập)
Bảng đối chiếu chạy qua `python python-service/scripts/benchmark.py` (20 mô tả tiếng Việt: 10 câu 1 thuộc tính + 10 câu 2 thuộc tính, luồng PHP → Python `google/siglip-base-patch16-256-multilingual`, kèm phép tách thuộc tính Compositional Gödel t-norm và chuẩn hóa z-score khử modality gap):

| Chế độ xếp hạng | Nhóm truy vấn | Số câu | Top-1 | Top-3 | MRR | Đứng trước ảnh khớp 1 phần |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: |
| `vision_only` (thuần thị giác SigLIP) | 1 thuộc tính | 10 | 8/10 (80,0%) | 9/10 (90,0%) | 0,861 | 9/10 |
| `vision_only` (thuần thị giác SigLIP) | 2 thuộc tính | 10 | 8/10 (80,0%) | 9/10 (90,0%) | 0,858 | 8/10 |
| `hybrid` (Thị giác SigLIP + Metadata Dense/Sparse) | 1 thuộc tính | 10 | **10/10 (100,0%)** | **10/10 (100,0%)** | **1,000** | **10/10** |
| `hybrid` (Thị giác SigLIP + Metadata Dense/Sparse) | 2 thuộc tính | 10 | **10/10 (100,0%)** | **10/10 (100,0%)** | **1,000** | **10/10** |

- **Phân tích 1 trường hợp đúng:** Trong kho 45 ảnh đa chủ đề, truy vấn 2 thuộc tính *"phòng máy có bảng trắng"* ở chế độ `hybrid` đưa cả hai ảnh thật phòng máy có bảng trắng lên đầu danh sách (`img-01` hạng **#1** `0.926`, `img-02` hạng **#2** `0.926`), đứng trước `img-04` (phòng học chỉ có bảng trắng không có máy tính, hạng **#3** `0.889`) và `img-03` (phòng máy tính không bảng trắng).
- **Phân tích 1 trường hợp hệ thống còn hạn chế:** Ở chế độ thuần thị giác `vision_only`, truy vấn *"phố cổ hội an có đèn lồng"* (`img-27`) chỉ đứng hạng **#3** (`0.043`) sau ảnh Khuê Văn Các (`img-26`, `0.054`) và Cầu Rồng (`img-29`, `0.045`), còn *"phòng máy có bảng trắng"* xếp bảng lớn (`img-05`/`img-04`) trước `img-02` (`#4`, `0.036`). Khi quản trị viên dùng màn hình **Rà soát kết quả (`/admin/eval`)** để phát hiện, bổ sung metadata mô tả dương tính và bật chế độ `hybrid` + dựng lại chỉ mục, cả hai truy vấn đều đạt hạng **#1**.

---

## 5. Ví dụ Dùng lại (Bàn giao chéo)

Mở tệp độc lập [examples/embed-demo.html](examples/embed-demo.html) trực tiếp trên trình duyệt (hoặc phục vụ qua một cổng HTTP độc lập khác, ví dụ `python3 -m http.server 9000 --directory examples` rồi mở `http://127.0.0.1:9000/embed-demo.html`):
1. Nhập câu mô tả mẫu (ví dụ: `phòng máy có bảng trắng`) và bấm **Tra cứu qua API** (hoặc thao tác trực tiếp trong khung `<iframe>` nhúng bên dưới).
2. Kiểm tra mỗi thẻ ảnh trên trang nhúng đều hiển thị đầy đủ **Tác giả**, **Giấy phép**, **Nguồn** và nút **Mở ảnh gốc** mở đúng tệp ảnh gốc.
