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
sudo apt install -y php-cli php-mysql php-pgsql php-sqlite3 php-curl php-gd php-mbstring php-zip \
    python3 python3-venv python3-pip mysql-server curl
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
   - **Chạy nhanh không cần cài DB server (khuyến nghị khi demo cục bộ):** đặt `DB_DRIVER=sqlite` và `DB_SQLITE_PATH=database/vault.sqlite`.
   - Nếu dùng **PostgreSQL/MySQL:** đặt `DB_DRIVER=pgsql` (hoặc `mysql`), nạp schema từ [database/schema_pgsql.sql](database/schema_pgsql.sql) hoặc [database/schema_mysql.sql](database/schema_mysql.sql).
   - Nếu dùng **MongoDB cục bộ:** đặt `DB_DRIVER=mongodb`, `MONGODB_URI=mongodb://127.0.0.1:27017`, `MONGODB_DB=vietnamese_image_vault` và khởi động `mongod`.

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

5. **(Tuỳ chọn) Nạp trọn bộ 1.000 ảnh thật Wikimedia Commons (45 ảnh lõi + 955 ảnh mở rộng) và dữ liệu thống kê mẫu:**
```bash
# Nạp 45 ảnh lõi (mặc định đã tự chạy trong scripts/run.sh)
php database/seed.php

# Nạp thêm 955 ảnh mở rộng (tổng đúng 1.000 ảnh, 8 bộ sưu tập, 100% rõ tác giả & giấy phép CC)
php database/seed.php --csv=data/metadata_expanded.csv --img-dir=data/expanded_images

# (Tuỳ chọn) Nạp 61 bản ghi nhật ký tìm kiếm mẫu cho bảng điều khiển /admin/analytics
php database/seed_analytics_demo.php
```

### C. Chạy nhanh 1 chạm bằng Docker Compose (MySQL 8.0 + Python AI + PHP 8.3)
```bash
docker compose up --build
```
*(Tự khởi tạo CSDL MySQL 8.0 từ [database/schema_mysql.sql](database/schema_mysql.sql), nạp 45 ảnh lõi để khởi động nhanh và sẵn sàng mở rộng lên **1.000 ảnh thật Wikimedia Commons** qua lệnh `seed.php --csv=data/metadata_expanded.csv --img-dir=data/expanded_images`. Có sẵn `.dockerignore` để không đóng gói `.env` cục bộ vào image.)*

### D. Địa chỉ truy cập & Kiểm thử tự động
- **Trang chủ giới thiệu (giao diện Apple / Big Tech Studio — WebGL2 3D Concave Tunnel, Neural Vault FLIP & 3D Folder Albums):** `http://127.0.0.1:8080/`
- **Kho ảnh & Tra cứu AI tiếng Việt (SigLIP Multilingual + BM25/Bigram/Đồng nghĩa/Typo + Vision-Floor Fusion, phân trang tìm kiếm, tìm ngược bằng ảnh, lọc khổ ảnh, Lightbox & ngăn xuất ghi công TASL):** `http://127.0.0.1:8080/gallery`
- **Đăng nhập quản trị demo:** `http://127.0.0.1:8080/login` (tài khoản mặc định trong `.env`: `admin` / `admin123`)
- **Quản trị kho ảnh & Gợi ý thẻ AI (Zero-shot Auto-Tagging):** `http://127.0.0.1:8080/admin/images` và `http://127.0.0.1:8080/admin/images/upload`
- **Nhập hàng loạt (ZIP + CSV):** `http://127.0.0.1:8080/admin/images/bulk-import`
- **Thống kê tìm kiếm & Nhật ký truy vấn (KPI + biểu đồ 7d/30d/Tất cả + xuất CSV UTF-8):** `http://127.0.0.1:8080/admin/analytics`
- **Rà soát chất lượng tìm kiếm (Eval 1 & 2 thuộc tính):** `http://127.0.0.1:8080/admin/eval`
- **Trang nhúng (`iframe`) & trình tạo mã nhúng:** `http://127.0.0.1:8080/embed` và `http://127.0.0.1:8080/embed/code`
- **API công khai (CORS):**
  - `GET /api/public/search` (hỗ trợ `q`, `collection`, `license`, `orientation=landscape|portrait|square`, `page`, `limit`; trả kèm `total_matches`, `page`, `total_pages`)
  - `POST /api/public/search-by-image` (tìm kiếm ngược bằng ảnh tải lên)
  - `GET /api/public/suggest?q=nhà`, `GET /api/public/similar?id=img-01`, `GET /api/public/collections`
- **Tài liệu API Python (Swagger):** `http://127.0.0.1:8001/docs`
- **Chạy kiểm thử tự động PHP–Python & Benchmark định lượng:**
```bash
bash scripts/test.sh
python scripts/benchmark_eval.py
```
Hoặc chạy từng nhóm kiểm thử riêng lẻ:
```bash
php tests/test_sql_repositories.php
pytest -q tests/test_unit_index_store.py tests/test_phase_ab_features.py tests/test_plan_c_analytics.py
```

---

## 2. Người dùng & Chức năng chính

### Vai trò người dùng
- **Người dùng cuối (Viewer):** Xem trang chủ giới thiệu (`/`), duyệt kho **1.000 ảnh thật** (`/gallery`) theo 8 bộ sưu tập/giấy phép/**hướng ảnh** (`landscape`, `portrait`, `square`), tìm kiếm bằng **mô tả tiếng Việt tự nhiên** (gợi ý từ khóa liên quan động, hỗ trợ không dấu/phủ định/đồng nghĩa/sửa lỗi gõ) hoặc **tìm kiếm ngược bằng hình ảnh tải lên**, xem phóng to ảnh trong **Lightbox**, lưu nhiều ảnh vào **ngăn xuất ghi công TASL** và mở tệp ảnh gốc.
- **Người quản trị / phụ trách kho (Admin):** Quản lý bộ sưu tập, tải ảnh kèm thông tin ghi công bắt buộc với trợ lý **Zero-shot AI Auto-Tagging** (tự gợi ý bộ sưu tập & từ khóa từ nội dung ảnh), nhập hàng loạt **ZIP + CSV**, sửa/ẩn/gỡ ảnh (đồng bộ ngay với chỉ mục), theo dõi **Thống kê tìm kiếm (`/admin/analytics`)** theo mốc `7 ngày / 30 ngày / Tất cả` + xuất CSV UTF-8, rà soát chất lượng tìm kiếm (`/admin/eval`), dựng lại chỉ mục (Re-index) và tạo mã nhúng.

### 5 nhóm chức năng bắt buộc & tính năng mở rộng
1. **Quản lý kho ảnh, giấy phép & AI Auto-Tagging:** Tạo bộ sưu tập, tải ảnh (kiểm tra MIME/kích thước/kích cỡ pixel/hướng ảnh/SHA-256 chống trùng), bắt buộc khai báo tác giả, nguồn, giấy phép; hỗ trợ **Zero-shot AI Auto-Tagging** (`POST /admin/api/suggest-tags`) tự phân loại bộ sưu tập & gợi ý thẻ; nhập hàng loạt ZIP + CSV; sửa/ẩn/gỡ ảnh tự động đồng bộ chỉ mục; khi dịch vụ AI lỗi/timeout vẫn giữ ảnh đã lưu kèm nút **Thử lập chỉ mục lại** mà không tạo bản ghi trùng.
2. **Duyệt, lọc hướng ảnh, Lightbox & Xuất TASL:** Lọc theo bộ sưu tập, giấy phép và **hướng ảnh** (`Ngang`, `Dọc`, `Vuông`), xem ảnh thu nhỏ, phóng to bằng **Lightbox**, lưu nhiều ảnh vào **Saved TASL Export Drawer** (sao chép/xuất ghi công hàng loạt chuẩn Wikimedia TASL) và mở tệp ảnh gốc độ phân giải đầy đủ.
3. **Tìm theo mô tả tiếng Việt & Tìm kiếm ngược bằng ảnh:**
   - **Gợi ý từ khóa liên quan động** (`/api/public/suggest`) kèm live visual preview ngay khi gõ, tự động lọc trực tiếp lưới ảnh theo ngưỡng độ khớp cao (`SEARCH_MIN_HYBRID_SCORE`, mặc định `0.85` trong `.env`) và ẩn điểm kỹ thuật dưới thẻ ảnh người dùng cuối.
   - Kết hợp **SigLIP Multilingual** (`google/siglip-base-patch16-256-multilingual`) với bộ chấm điểm văn bản tiếng Việt chuyên sâu (**BM25 + bigram từ ghép + từ điển đồng nghĩa + sửa lỗi chính tả**, phân biệt có dấu/không dấu, hỗ trợ phủ định `không có ...`) và **Vision-Floor Fusion 2 tầng** giúp ảnh khớp thị giác mạnh vẫn xuất hiện dù đặt tiêu đề không liên quan; kết quả hỗ trợ **phân trang** mượt mà cả SSR và live-search AJAX.
   - **Tìm kiếm ngược bằng hình ảnh** (`POST /api/public/search-by-image`): tải ảnh lên để truy hồi các ảnh tương đồng thị giác 768 chiều trong kho.
   - PHP luôn lọc lại quyền công bố (`published`), ghi nhận nhật ký tìm kiếm (`search_logs`) và hiển thị trạng thái rõ ràng khi đang xử lý, lỗi hoặc không có kết quả.
4. **Rà soát kết quả (`/admin/eval`) & Thống kê tìm kiếm (`/admin/analytics`):**
   - `/admin/eval`: Đưa bộ mô tả thử (1 thuộc tính và 2 thuộc tính) vào hệ thống, xem hạng (Rank) và điểm số chi tiết của ảnh đúng, đối chiếu với ảnh chỉ khớp 1 thuộc tính, sửa metadata hoặc bấm **Dựng lại chỉ mục (Re-index)** rồi kiểm tra lại.
   - `/admin/analytics`: Theo dõi KPI tổng lượt tìm, tỷ lệ tìm thấy, độ trễ trung bình, biểu đồ xu hướng đồng bộ theo `7 ngày / 30 ngày / Tất cả`, top từ khóa phổ biến, danh sách truy vấn **0 kết quả** (giúp bổ sung ảnh/metadata còn thiếu) và xuất báo cáo CSV UTF-8 (`/admin/analytics/export`).
5. **Nhúng thư viện:** Cung cấp trang nhúng `/embed` (`iframe`), trình tạo mã `/embed/code` và Public Read API `/api/public/search` (bật CORS, hỗ trợ lọc `orientation`), đi kèm ví dụ trang HTML độc lập [examples/embed-demo.html](examples/embed-demo.html) giữ nguyên tác giả, giấy phép, nút sao chép ghi công và nút mở ảnh gốc.

---

## 3. Kiến trúc hệ thống & Hợp đồng HTTP/JSON (PHP ↔ Python)

### Kiến trúc tổng thể
- **PHP 8.2+ (MVC nhẹ + Repository Pattern):** Xử lý giao diện **Apple / Big Tech Studio** đồng bộ (`/` landing page WebGL2 3D + Neural Vault FLIP + 3D Folder Albums, `/gallery` kho ảnh & tra cứu phân trang + reverse search + Lightbox + ngăn TASL + thẻ tối giản 3 nút thẳng 1 hàng, `/admin/*` quản trị & `/admin/analytics`), gợi ý từ khóa `/api/public/suggest`, kiểm tra dữ liệu, phân quyền, nghiệp vụ, ghi CSDL qua `RepositoryFactory` quản lý **7 bảng/collection** (`users`, `collections`, `images`, `image_embeddings`, `eval_queries`, `eval_query_targets`, `search_logs`), chuyển đổi linh hoạt giữa `pgsql`/`mysql`/`sqlite` (PDO) và `mongodb` (internal bridge) mà không sửa Controller/View.
- **Python 3.10+ (FastAPI + Uvicorn):**
  - Dịch vụ AI độc lập tải mô hình `google/siglip-base-patch16-256-multilingual` (vector 768 chiều).
  - Bộ xử lý ngôn ngữ tiếng Việt ([python-service/app/vi_text.py](python-service/app/vi_text.py)): **BM25 + bigram từ ghép + từ đồng nghĩa + sửa lỗi chính tả**, kết hợp tách thuộc tính (`có`, `với`, `và`, `kèm`, `cùng`) bằng phép hội mờ Gödel t-norm (`min`), hỗ trợ phủ định (`không có ...`), **Vision-Floor Fusion 2 tầng** cho ảnh đặt tên lệch và lọc ngưỡng độ khớp kết hợp (`min_hybrid_score`, chuẩn hóa z-score neo toàn kho khử modality gap; đối chiếu trực tiếp với `vision_only` và `meta_only`).
  - Tối ưu hiệu năng: ma trận vector gộp sẵn (`pre-stacked matrices`) trong [python-service/app/index_store.py](python-service/app/index_store.py) và bộ nhớ đệm văn bản LRU không phụ thuộc `torch` (`TextEmbeddingCache` trong [python-service/app/text_cache.py](python-service/app/text_cache.py)) giúp CI nhẹ chạy nhanh không cần GPU.
  - Hỗ trợ bảo vệ API nội bộ bằng header `X-Internal-Token` cho các endpoint ghi/đồng bộ, tìm kiếm bằng ảnh và auto-tagging.
- **Kho tệp ảnh:** Ảnh gốc lưu tại `php-app/public/storage/uploads/originals/`, ảnh thu nhỏ tại `php-app/public/storage/uploads/thumbs/`, tham chiếu đường dẫn, kích thước (`width`, `height`, `orientation`) & vector đặc trưng 768 chiều trong CSDL.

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

#### c) Các endpoint AI bổ sung
- `POST /search-by-image` *(yêu cầu `X-Internal-Token` nếu cấu hình)*: nhận `image_base64`, `candidate_ids`, `top_k` → trả về danh sách ảnh tương đồng thị giác 768 chiều.
- `POST /suggest-tags-for-image` *(yêu cầu `X-Internal-Token` nếu cấu hình)*: nhận `image_base64`, `collections`, `candidate_tags`, `top_k_tags` → trả về `best_collection_id`, `collection_scores`, `suggested_tags`, `similar_image_ids`.
- `POST /similar`: tìm ảnh tương tự theo `image_id` đã lập chỉ mục.
- `POST /load-vectors` & `POST /reindex-all`: nạp nhanh vector đã lưu từ CSDL vào RAM hoặc dựng lại toàn bộ chỉ mục.

---

## 4. Dữ liệu, Mô hình & Đánh giá kết quả

### Nguồn, phiên bản & giấy phép
- Mã nguồn dự án: **MIT License** ([LICENSE](LICENSE)).
- Trọng số mô hình AI: **`google/siglip-base-patch16-256-multilingual`** — **Apache-2.0** (HuggingFace).
- **Kho dữ liệu 1.000 ảnh thật Wikimedia Commons (8 bộ sưu tập, 100% rõ tác giả & giấy phép CC — 0 ảnh `Unknown`/không rõ nguồn):**
  - **45 ảnh lõi:** [data/metadata.csv](data/metadata.csv) & `data/sample_images/`
  - **955 ảnh mở rộng** (phủ 87 chủ đề đa dạng, tiêu đề & thẻ tiếng Việt duy nhất, chống trùng 4 lớp URL/SHA-256/dHash/tác giả): [data/metadata_expanded.csv](data/metadata_expanded.csv) & `data/expanded_images/` (tạo bằng [scripts/expand_wikimedia_500.py](scripts/expand_wikimedia_500.py)).
  - **Phân bổ 8 bộ sưu tập sau chuẩn hóa (tổng 1.000 ảnh · `0` tiêu đề trùng · `0` nhóm thẻ trùng):** Công nghệ, Giao thông & Đô thị (`183`), Đời sống & Đồ vật quen thuộc (`169`), Động vật & Thiên nhiên hoang dã (`168`), Ẩm thực Việt Nam & Đồ uống (`106`), Khuôn viên & Hội trường (`102`), Phòng máy tính & Lớp học (`97`), Thiên nhiên & Kiến trúc Việt Nam (`94`), Thư viện & Góc học tập (`81`).
  - **Phân bổ giấy phép mở:** `CC-BY-SA-4.0` (`596`), `CC-BY-4.0` (`225`), `CC0-1.0` (`179`).
- Toàn bộ thư viện bên thứ ba và bảng nguồn/giấy phép từng nhóm ảnh xem tại [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md).
- Bộ câu mô tả kiểm thử (1 thuộc tính và 2 thuộc tính, ghi rõ nhóm viết) lưu tại [data/eval_queries.csv](data/eval_queries.csv).

### Kết quả đánh giá thực nghiệm trên MySQL 8.4.9

#### a) Trên bộ 45 ảnh lõi Wikimedia Commons (5 bộ sưu tập)
Bảng đối chiếu chạy qua `python python-service/scripts/benchmark.py` (20 mô tả tiếng Việt: 10 câu 1 thuộc tính + 10 câu 2 thuộc tính, luồng PHP → Python `google/siglip-base-patch16-256-multilingual`, kèm phép tách thuộc tính Compositional Gödel t-norm và chuẩn hóa Z-score neo toàn kho):

| Chế độ xếp hạng | Nhóm truy vấn | Số câu | Top-1 | Top-3 | MRR | Đứng trước ảnh khớp 1 phần |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: |
| `vision_only` (thuần thị giác SigLIP) | 1 thuộc tính | 10 | 8/10 (80,0%) | 9/10 (90,0%) | 0,861 | 9/10 |
| `vision_only` (thuần thị giác SigLIP) | 2 thuộc tính | 10 | 8/10 (80,0%) | 9/10 (90,0%) | 0,858 | 8/10 |
| `hybrid` (Thị giác SigLIP + Metadata BM25/Dense) | 1 thuộc tính | 10 | **10/10 (100,0%)** | **10/10 (100,0%)** | **1,000** | **10/10** |
| `hybrid` (Thị giác SigLIP + Metadata BM25/Dense) | 2 thuộc tính | 10 | **10/10 (100,0%)** | **10/10 (100,0%)** | **1,000** | **10/10** |

#### b) Kiểm chứng mở rộng quy mô trên trọn bộ 1.000 ảnh (MySQL 8.4.9, 8 bộ sưu tập)
- **Tốc độ lập chỉ mục batch (`batch_size=16`) trên CPU:** `1.000/1.000` ảnh (`0` lỗi) trong `234,1s`.
- **Tốc độ truy vấn thực tế trên 1.000 vector 768 chiều (CPU):** **18–91 ms / truy vấn**; lọc bộ sưu tập âm tính trả **0 ảnh nhiễu**.

| Chế độ xếp hạng (1.000 ảnh) | Nhóm truy vấn | Top-1 (theo ID lõi cũ) | Top-3 | MRR | Đứng trước ảnh khớp 1 phần |
| :--- | :--- | :---: | :---: | :---: | :---: |
| `vision_only` (thuần thị giác) | 1 thuộc tính | 0/10 (0,0%) | 5/10 (50,0%) | 0,275 | 9/10 |
| `vision_only` (thuần thị giác) | 2 thuộc tính | 3/10 (30,0%) | 5/10 (50,0%) | 0,439 | 8/10 |
| **`hybrid` (tối ưu)** | **1 thuộc tính** | **8/10 (80,0%)** | **10/10 (100,0%)** | **0,900** | **10/10 (100%)** |
| **`hybrid` (tối ưu)** | **2 thuộc tính** | **9/10 (90,0%)** | **9/10 (90,0%)** | **0,925** | **10/10 (100%)** |

*(Ghi chú: Ở quy mô 1.000 ảnh, 3 truy vấn có ảnh mới từ tập 955 ảnh mở rộng đứng hạng #1 trước ID lõi cũ đều là ảnh thật khớp chính xác cùng chủ đề — ví dụ `"bát phở bò"` ra `exp-466`, `"kính hiển vi"` ra `exp-296`, `"phố cổ hội an có đèn lồng"` ra `exp-981`/`exp-086` chụp phố cổ Hội An treo đèn lồng.)*

#### c) Đánh giá toàn diện 42 kịch bản mở rộng trên kho 1.000 ảnh chuẩn hóa (`v1.5.0`)
Chạy tái lập bất kỳ lúc nào qua `python scripts/benchmark_eval.py` (báo cáo đầy đủ tại [docs/BENCHMARK_REPORT.md](docs/BENCHMARK_REPORT.md) và bảng chi tiết tại [docs/benchmark_results.csv](docs/benchmark_results.csv)):

| Nhóm kiểm thử (kho 1.000 ảnh) | Số kịch bản | Kết quả `hybrid` + Vision-Floor | So sánh đối chiếu |
| :--- | :---: | :---: | :--- |
| **1 thuộc tính** (`eval_queries.csv`) | 10 | Top-1 **80%** · Top-5 **100%** · **MRR 0,875** · Beat-partial **10/10** | `vision_only`: MRR 0,275 |
| **2 thuộc tính** (`eval_queries.csv`) | 10 | Top-1 **80%** · Top-3 **100%** · **MRR 0,900** · Beat-partial **10/10** | `vision_only`: MRR 0,439 |
| **Tiếng Việt không dấu** | 5 | Top-1 **4/5 (80%)** · Top-3 **5/5 (100%)** · **MRR 0,867** | Hỗ trợ gõ không dấu hoàn toàn |
| **Đồng nghĩa & Sai chính tả (Typo)** | 5 | Top-1 **5/5 (100%)** · **MRR 1,000** | Khớp `xe hơi`, `máy tính xách tay`, `lapotp` |
| **Mệnh đề phủ định (`không có ...`)** | 4 | **4/4 (100%)** loại ảnh chứa thuộc tính bị phủ định | Hoạt động cả có dấu & không dấu |
| **Ảnh đặt tên KHÔNG liên quan** | 8 | **8/8 (100%)** xuất hiện ngay Trang 1 (Top-24) | `meta_only`: **0/8 (0%)** |

- **Độ trễ AI trên CPU (trung vị p50):** **91 ms** (truy vấn có cache ~46 ms; đầu cuối HTTP PHP → Python → DB trung vị **243 ms**).
- **Phân tích 1 trường hợp đúng:** Trong kho ảnh đa chủ đề, truy vấn 2 thuộc tính *"phòng máy có bảng trắng"* ở chế độ `hybrid` đưa cả hai ảnh thật phòng máy có bảng trắng lên đầu danh sách (`img-01` hạng **#1**, `img-02` hạng **#2**), đứng trước `img-04` (phòng học chỉ có bảng trắng không có máy tính, hạng **#3**) và `img-03` (phòng máy tính không bảng trắng).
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
| **Phạm Vũ Trần Anh** *(Nhóm trưởng)* | **Xanh dương** (`#1D4ED8`) | `trananhpv/*` | Kiến trúc lõi, Xác thực & Bảo mật (`X-Internal-Token`, Rate Limit), Dịch vụ AI Python SigLIP (BM25/LRU cache/Reverse Search/Auto-Tagging), Analytics, CI/CD & Docker |
| **Nguyễn Đức Dũng** | **Xanh lá** (`#15803D`) | `dungnd/*` | CSDL 7 bảng (MySQL 8 / PgSQL / SQLite / MongoDB), tầng Repository Đa Driver (`search_logs` & ảnh), Quản trị kho ảnh & Bulk Import ZIP+CSV |
| **Đào Văn Huy Bình** | **Cam** (`#C2410C`) | `binhdvh/*` | Giao diện Frontend/UX (Apple Studio UI, Copy/Export TASL, Lightbox), Tra cứu & Trang nhúng `/embed`, Màn hình Eval, Kho 1.000 ảnh Wikimedia & Benchmark |

Xem chi tiết ánh xạ tệp nguồn và từng sơ đồ đánh màu cá nhân tại **[docs/TEAM_CONTRIBUTIONS.md](docs/TEAM_CONTRIBUTIONS.md)**:

![Sơ đồ kiến trúc tổng thể Nhóm 1 (3 màu)](docs/architecture/00_so_do_kien_truc_tong_the_Nhom_1.png)
