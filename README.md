# Kho ảnh tra cứu bằng mô tả tiếng Việt (Đề tài 21 — FIT4111)

Ứng dụng web cho phép người dùng tra cứu ảnh trong kho bằng **mô tả tiếng Việt tự nhiên**, xem trước, mở tệp ảnh gốc và luôn nắm rõ **tác giả, nguồn và giấy phép tái sử dụng** (chuẩn TASL của Wikimedia Commons) của từng tệp — kể cả khi nhúng sang trang web độc lập và trên điện thoại.

---

## 1. Hướng dẫn Cài đặt & Chạy ứng dụng

### Yêu cầu môi trường đã kiểm chứng
- **PHP:** 8.2+ (đã kiểm chứng trên **8.3.37**; các extension bắt buộc: `pdo`, `pdo_pgsql` hoặc `pdo_mysql`, `curl`, `gd`, `mbstring`, `fileinfo`, `openssl`).
- **Python:** 3.10+ (tương thích 3.10–3.14) — các gói trong [python-service/requirements.txt](python-service/requirements.txt): `fastapi`, `uvicorn`, `torch`, `transformers`, `sentencepiece`, `protobuf`, `Pillow`, `numpy`, `pymongo`, `python-dotenv`, `requests`, `pytest`.
- **Cơ sở dữ liệu:** PostgreSQL 15+ hoặc MySQL 8.0+ (bản bàn giao Linux từ CSDL rỗng; hỗ trợ MongoDB cục bộ/Atlas khi phát triển qua `DB_DRIVER=mongodb`).
- **Phần cứng:** CPU đa nhân (không bắt buộc GPU; tự dùng CUDA nếu có), RAM ≥ 8 GB, dung lượng trống ≥ 4 GB (lưu trọng số SigLIP Multilingual ~1,5 GB).

### A. Cài đặt & chạy từ CSDL rỗng trên Linux (Ubuntu/Debian)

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

3. **Tạo tệp `.env` và dựng môi trường bằng script Shell:**
```bash
cp .env.example .env
# Chỉnh DB_DRIVER=pgsql (hoặc mysql) và DB_USER / DB_PASS trong .env
bash scripts/setup.sh
```

4. **Khởi chạy ứng dụng (tự chạy Python AI, nạp dữ liệu mẫu và bật Web PHP):**
```bash
bash scripts/run.sh
```

### B. Cài đặt & chạy nhanh trên Windows (PowerShell)

1. **Tạo tệp cấu hình `.env` từ [.env.example](.env.example):**
   - Nếu dùng **MongoDB cục bộ**: đặt `DB_DRIVER=mongodb`, `MONGODB_URI=mongodb://127.0.0.1:27017`, `MONGODB_DB=vietnamese_image_vault` và khởi động `mongod`.
   - Nếu dùng **PostgreSQL/MySQL**: đặt `DB_DRIVER=pgsql` (hoặc `mysql`), nạp schema từ [database/schema_pgsql.sql](database/schema_pgsql.sql) hoặc [database/schema_mysql.sql](database/schema_mysql.sql).

2. **Tạo môi trường ảo Python và cài thư viện AI:**
```powershell
python -m venv python-service\.venv
.\python-service\.venv\Scripts\pip install -r python-service\requirements.txt
```
*(Nếu gặp lỗi kết nối `xethub.hf.co` khi tải trọng số HuggingFace, đặt biến môi trường `HF_HUB_DISABLE_XET=1` trước khi khởi động dịch vụ Python.)*

3. **Bật extension PHP trong `php.ini`:** bỏ dấu `;` ở `extension_dir = "ext"` và các extension `curl`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_pgsql`, `pdo_mysql`, `pdo_sqlite`.

4. **Khởi chạy toàn bộ hệ thống:**
```powershell
powershell -ExecutionPolicy Bypass -File scripts\run_windows.ps1
```

### C. Chạy nhanh 1 chạm bằng Docker Compose (MySQL 8.0 + Python AI + PHP 8.3)
```bash
docker compose up --build
```
*(Tự khởi tạo CSDL MySQL 8.0 từ [database/schema_mysql.sql](database/schema_mysql.sql), nạp 45 ảnh mẫu và chạy trọn bộ không phụ thuộc hệ điều hành. Nếu cần chạy cục bộ không cài DB server, đặt `DB_DRIVER=sqlite` trong `.env`.)*

### D. Địa chỉ truy cập & Kiểm thử tự động
- **Trang chủ giới thiệu (giao diện sidebar dọc navy hiện đại):** `http://127.0.0.1:8080/`
- **Kho ảnh & Tra cứu AI tiếng Việt (gợi ý từ khóa liên quan động, tự động lọc ảnh theo độ khớp cao, phân trang, sắp xếp, tìm không dấu & phủ định):** `http://127.0.0.1:8080/gallery`
- **Đăng nhập quản trị demo:** `http://127.0.0.1:8080/login` (tài khoản mặc định trong `.env`: `admin` / `admin123`)
- **Nhập hàng loạt (ZIP + CSV):** `http://127.0.0.1:8080/admin/images/bulk-import`
- **Trang nhúng (iframe, kèm nút sao chép ghi công):** `http://127.0.0.1:8080/embed`
- **API công khai (CORS):** `/api/public/search`, `/api/public/suggest?q=nhà`, `/api/public/similar?id=img-01`, `/api/public/collections`
- **Tài liệu API Python (Swagger):** `http://127.0.0.1:8001/docs`
- **Chạy kiểm thử tự động PHP–Python & Benchmark:**
```bash
bash scripts/test.sh
```

---

## 2. Người dùng & Chức năng chính

### Vai trò người dùng
- **Người dùng cuối (Viewer):** Xem trang chủ giới thiệu (`/`), duyệt kho ảnh (`/gallery`) theo bộ sưu tập/giấy phép, nhập mô tả tiếng Việt với gợi ý từ khóa liên quan động và tự động lọc ảnh theo độ khớp cao, xem trang chi tiết đầy đủ ghi công (chuẩn TASL) và mở tệp ảnh gốc.
- **Người quản trị / phụ trách kho (Admin):** Quản lý bộ sưu tập, tải ảnh kèm thông tin ghi công bắt buộc, sửa/ẩn/gỡ ảnh (đồng bộ ngay với chỉ mục tìm kiếm), rà soát chất lượng tìm kiếm trên tập mô tả thử (1 & 2 thuộc tính), dựng lại chỉ mục (Re-index) và tạo mã nhúng.

### 5 nhóm chức năng bắt buộc
1. **Quản lý kho ảnh và giấy phép:** Tạo bộ sưu tập, tải ảnh (kiểm tra MIME/kích thước/SHA-256 chống trùng), bắt buộc khai báo tác giả, nguồn, giấy phép; sửa, ẩn hoặc gỡ ảnh tự động đồng bộ chỉ mục; khi dịch vụ AI lỗi/timeout vẫn giữ ảnh đã lưu kèm nút **Thử lập chỉ mục lại** mà không tạo bản ghi trùng.
2. **Duyệt và mở ảnh:** Lọc theo bộ sưu tập/giấy phép, xem ảnh thu nhỏ, mở tệp ảnh gốc độ phân giải đầy đủ và xem trang chi tiết ghi công.
3. **Tìm theo mô tả tiếng Việt:** Hỗ trợ **gợi ý từ khóa liên quan động** (`/api/public/suggest`) ngay khi người dùng đang gõ (chỉ hiển thị các cụm từ liên quan trực tiếp, hỗ trợ phím điều hướng và phân biệt tiếng Việt có dấu/không dấu); đồng thời **tự động lọc trực tiếp lưới ảnh** theo ngưỡng độ khớp cao (`SEARCH_MIN_HYBRID_SCORE`, mặc định `0.85` trong `.env`) bằng **SigLIP Multilingual** (`google/siglip-base-patch16-256-multilingual`) và ẩn chỉ số điểm kỹ thuật dưới thẻ ảnh người dùng cuối để giao diện gọn gàng. PHP luôn lọc lại quyền công bố (`published`) và hiển thị trạng thái rõ ràng khi đang xử lý, lỗi hoặc không có kết quả.
4. **Rà soát kết quả (`/admin/eval`):** Đưa bộ mô tả thử (phân loại **1 thuộc tính** và **2 thuộc tính**) vào hệ thống, xem hạng (Rank) và điểm số chi tiết của ảnh đúng, đối chiếu trực tiếp với ảnh chỉ khớp 1 thuộc tính, sửa metadata hoặc bấm **Dựng lại chỉ mục (Re-index)** rồi kiểm tra lại.
5. **Nhúng thư viện:** Cung cấp trang nhúng `/embed` (iframe) và Public Read API `/api/public/search` (bật CORS), đi kèm ví dụ trang HTML độc lập [examples/embed-demo.html](examples/embed-demo.html) giữ nguyên tác giả, giấy phép và nút mở ảnh gốc.

---

## 3. Kiến trúc hệ thống & Hợp đồng HTTP/JSON (PHP ↔ Python)

### Kiến trúc tổng thể
- **PHP 8.2+ (MVC nhẹ + Repository Pattern):** Xử lý giao diện sidebar dọc navy đồng bộ (`/` trang chủ giới thiệu, `/gallery` kho ảnh & tra cứu live-filter, `/admin/*` quản trị), gợi ý từ khóa liên quan `/api/public/suggest`, kiểm tra dữ liệu, phân quyền, nghiệp vụ, ghi CSDL qua `RepositoryFactory` (chuyển đổi linh hoạt giữa `pgsql`/`mysql`/`sqlite` qua PDO và `mongodb` qua internal bridge mà không sửa Controller/View).
- **Python 3.10+ (FastAPI + Uvicorn):** Dịch vụ AI độc lập tải mô hình `google/siglip-base-patch16-256-multilingual`, tách thuộc tính tiếng Việt (`có`, `với`, `và`, `kèm`, `cùng`) bằng phép hội mờ Gödel t-norm (`min`), hỗ trợ phủ định (`không có ...`), so khớp từ vựng phân biệt có dấu/không dấu ưu tiên tiêu đề và lọc ngưỡng độ khớp kết hợp (`min_hybrid_score`, dùng chuẩn hóa z-score khử modality gap; hỗ trợ đối chiếu trực tiếp với chế độ `vision_only` và `meta_only`).
- **Kho tệp ảnh:** Ảnh gốc lưu tại `php-app/public/storage/uploads/originals/`, ảnh thu nhỏ tại `php-app/public/storage/uploads/thumbs/`, tham chiếu đường dẫn & vector đặc trưng 768 chiều trong CSDL.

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
  "alpha": 0.5,
  "apply_threshold": true
}

// Response (200 OK)
{
  "query": "phòng máy có bảng trắng",
  "mode": "hybrid",
  "alpha": 0.5,
  "total_candidates": 3,
  "results": [
    {
      "image_id": "demo-img-01",
      "score": 0.926,
      "vision_score": 0.2180,
      "meta_score": 0.8850,
      "siglip_prob": 0.784
    }
  ],
  "latency_ms": 148
}
```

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

---

## 6. AI Agent Skills & Kiểm toán Mã nguồn mở

Dự án tích hợp sẵn 2 Workspace Skill theo chuẩn **Agent Skills** trong `.agents/skills/`:
- **[vietnamese-image-vault](.agents/skills/vietnamese-image-vault/SKILL.md):** Hướng dẫn vận hành, ràng buộc SigLIP/PHP và kiểm thử riêng cho Đề tài 21.
- **[oss-dev-agent](.agents/skills/oss-dev-agent/SKILL.md):** Quy trình 6 bước phát triển phần mềm mã nguồn mở, bảng kiểm tra giấy phép & ghi công TASL ([references/license-and-attribution.md](.agents/skills/oss-dev-agent/references/license-and-attribution.md)), chuẩn Git/SemVer ([references/git-oss-workflow.md](.agents/skills/oss-dev-agent/references/git-oss-workflow.md)), biểu mẫu Issue/PR (đồng bộ với `.github/`) và script kiểm toán tự động:

```bash
python .agents/skills/oss-dev-agent/scripts/check_oss_readiness.py .
```

---

## 7. Phân công Nhóm 1 & Sơ đồ Kiến trúc đánh màu

| Thành viên | Màu đánh dấu | Quy tắc nhánh | Phần phụ trách chính |
| :--- | :--- | :--- | :--- |
| **Phạm Vũ Trần Anh** *(Nhóm trưởng)* | **Xanh dương** (`#1D4ED8`) | `trananhpv/*` | Kiến trúc lõi, Xác thực & Bảo mật (`X-Internal-Token`, Rate Limit), Dịch vụ AI Python SigLIP, CI/CD & Docker |
| **Nguyễn Đức Dũng** | **Xanh lá** (`#15803D`) | `dungnd/*` | CSDL 6 bảng (MySQL 8 / PgSQL / SQLite / MongoDB), tầng Repository Đa Driver, Quản trị kho ảnh & Bulk Import ZIP+CSV |
| **Đào Văn Huy Bình** | **Cam** (`#C2410C`) | `binhdvh/*` | Giao diện Frontend/UX (`--iv-*`, Copy TASL 1 chạm), Tra cứu & Trang nhúng `/embed`, Màn hình Eval, 45 ảnh Wikimedia & Benchmark |

Xem chi tiết ánh xạ tệp nguồn và từng sơ đồ đánh màu cá nhân tại **[docs/TEAM_CONTRIBUTIONS.md](docs/TEAM_CONTRIBUTIONS.md)**:

![Sơ đồ kiến trúc tổng thể Nhóm 1 (3 màu)](docs/architecture/00_so_do_kien_truc_tong_the_Nhom_1.png)
