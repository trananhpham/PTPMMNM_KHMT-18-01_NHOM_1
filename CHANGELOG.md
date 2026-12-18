# Changelog

Mọi thay đổi đáng chú ý của dự án **Kho ảnh tra cứu bằng mô tả tiếng Việt (Đề tài 21 — FIT4111)** được ghi nhận theo chuẩn [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/) và [Semantic Versioning](https://semver.org/).

## [1.5.0] — 2026-12-18
### Added
- **Vision-Floor Fusion 2 tầng (`python-service/app/index_store.py`):** Giữ sàn điểm thị giác SigLIP cho ảnh khớp mạnh về nội dung ảnh ngay cả khi người dùng đặt tiêu đề không liên quan (kiểm chứng 8/8 = 100% lên Trang 1 vs 0% của `meta_only`), bổ sung unit test `test_strong_vision_surfaces_image_even_with_unrelated_title`.
- **Phân trang kết quả tìm kiếm (`/gallery?q=...&page=` & `/api/public/search`):** Nạp pool tối đa 120 ảnh đạt ngưỡng và hỗ trợ phân trang mượt trên cả server-rendered HTML và live-search AJAX (`app.js`), trả thêm `total_matches`, `page`, `total_pages`.
- **Bộ Benchmark định lượng 42 kịch bản (Plan G):** Bổ sung `scripts/benchmark_eval.py`, xuất báo cáo khoa học `docs/BENCHMARK_REPORT.md` và bảng dữ liệu chi tiết `docs/benchmark_results.csv` (1 & 2 thuộc tính, không dấu, đồng nghĩa/typo, phủ định và ảnh đặt tên lệch trên toàn kho 1.000 ảnh).

### Changed
- **Chuẩn hóa 512/1.000 mô tả tiếng Việt (`data/metadata_expanded.csv`):** Soát ảnh trực tiếp & cập nhật tiêu đề/thẻ mô tả chuẩn xác theo nội dung thật (`0` tiêu đề trùng, `0` nhóm thẻ trùng, `0` hậu tố tiếng Anh trong ngoặc, chuyển `212` ảnh sai danh mục về đúng bộ sưu tập; độ khớp thị giác–mô tả tăng `+53,4%`).
- **Tinh chỉnh chấm điểm từ ghép tiếng Việt (`python-service/app/vi_text.py`):** Loại cặp bigram chứa hư từ, giảm nhiễu ghép âm tiết rời rạc (`xe máy` ≠ `phòng máy`) và thu hẹp đồng nghĩa `"phòng thực hành máy tính"`.
- **Tinh gọn giao diện thẻ ảnh & giảm hình khối lồng nhau (`style.css`):** Căn 3 nút `Mở ảnh gốc`, `Chi tiết & ghi công`, `+ Lưu ghi công` thẳng 1 hàng ngang duy nhất (cân lề `15,51px`, `0px` tràn mép); bỏ hộp xám lồng trong thẻ ảnh, biểu đồ xu hướng và chân sidebar; đồng bộ tài liệu `README.md` khớp hoàn toàn với phiên bản `v1.5.0`.

## [1.4.0] — 2026-12-18
### Added
- **Thiết kế lại toàn bộ trang Landing theo phong cách Apple / Big Tech Studio (`#F5F5F7` / `#FFFFFF` / `#1D1D1F` / `#0071E3`):**
  - **Header & Hero:** Thanh điều hướng Floating Glassmorphism tối giản, tiêu đề gõ chữ Zero-CLS (`Plus Jakarta Sans` / `Inter` / `JetBrains Mono`) và engine **WebGL2 3D Concave Tunnel + Apple Liquid Glass** (`hero-carousel.js`) dùng 10 ảnh thực tế tuyển chọn.
  - **Section 2 — Kiến trúc lõi mã nguồn mở (`arch-showcase.css`):** 4 hàng chia tỷ lệ 1:1 kèm 4 Motion Graphics thuần GPU (tự dừng khi offscreen/ẩn tab), hiển thị dữ liệu thật từ MySQL 8 & SigLIP (`img-01`, `img-04`, `img-28`).
  - **Section 3 — Tuyển chọn từ kho ảnh thật (`neural-vault.js`):** Không gian đen sâu với 36 ảnh thật, bung vệ tinh khi cuộn vào vùng nhìn, chuyển cảnh **Shared-Element FLIP** thu phóng mượt vào tâm kết hợp giải mã tọa độ vector 3 lớp.
  - **Section 4 — Bộ sưu tập (`folder-albums.css` / `folder-albums.js`):** Xếp chồng bìa thư mục isometric 3D bắt đầu từ `ALBUM 01`, chỉ di chuyển khi di chuột lên dải thư mục (desktop) hoặc vuốt ngang (mobile/tablet).
  - **Footer (`editorial-footer.css`):** Swiss Editorial Collage (`khoanh(vi)`, 5 ảnh thật tương tác, ô tra cứu nhanh, liên kết bản quyền TASL).

### Changed
- **Tối ưu hiệu năng máy yếu & tái cấu trúc module:** Cắt giảm 86% CSS thừa trong `landing.css` (2.003 → 272 dòng), tách `landing-ui.js` (bỏ nạp `app.js` 1.282 dòng và font `Anton` khỏi trang landing), giảm ~27× VRAM cực quang RGB Section 2, thay `filter: drop-shadow()` bằng `box-shadow` phần cứng cho 20 thư mục Section 4, trì hoãn nạp 36 ảnh Section 3 + `loading="lazy"` cho Section 4.
- **Đồng bộ 100% giao diện trang bên trong & quản trị (`main.php`, `style.css`, `embed/*`, `gallery/*`, `admin/*`, `auth/login.php`):** Chuyển toàn bộ sidebar macOS Light Studio `#FFFFFF`, topbar Frosted Glass, nút pill Apple Blue `#0071E3`, khối mã API Deep Obsidian `#0F131C`, bộ font `Plus Jakarta Sans` / `Inter` / `JetBrains Mono` và khung nhúng `/embed` khớp hoàn toàn với trang ngoài; gỡ lớp lọc SVG `feTurbulence` toàn trang.

### Fixed
- **QA/QC Responsive đa thiết bị (`390×844`, `768×1024`, `1366×768`, `1920×1080`):** Sửa viền nút menu mặc định trên Mobile (`#yohaku-mobile-btn`), chống chồng lấn vệ tinh Section 3 trên iPad & Mobile bằng đo khung DOM thực tế, cân chỉnh khung chữ `khoanh(vi)` ở màn hình nhỏ (`0px` tràn ngang).

## [1.3.0] — 2026-12-18
### Added
- **Kho dữ liệu 1.000 ảnh thật Wikimedia Commons (chuẩn TASL 100%):** Mở rộng kho ảnh lên tròn **1.000 ảnh** (`45` ảnh lõi + `955` ảnh mở rộng trên 8 bộ sưu tập, 87 chủ đề phong phú), đã kiểm định **0 ảnh không rõ tác giả**, **0 trùng lặp SHA-256/URL/tiêu đề** và 100% giấy phép mở (`CC0-1.0`, `CC-BY-4.0`, `CC-BY-SA-4.0`).
- **Tối ưu 4 cơ chế lõi AI & 4 bài test mới (40/40 pytest PASS):**
  - Tách sạch nhóm đồng nghĩa thật trong `python-service/app/vi_text.py` (không đánh đồng món ăn/đồ vật khác loại như `phở bò ≠ phở gà`, `đèn bàn ≠ đèn đường`, `phố cổ ≠ đèn lồng`) và cộng dồn công bằng bigram khớp trực tiếp + đồng nghĩa.
  - Bộ tách thuộc tính & phủ định nhận diện dấu tiếng Việt (`decompose_vietnamese_attributes`, `parse_vietnamese_query`) tránh cắt nhầm cụm danh từ (`bánh kem`, `cung điện`, `nhà cổ`, `pho co`, `co gai`).
  - Neo chuẩn hóa Z-score theo phân phối toàn kho (`use_global_ref`) khi lọc theo bộ sưu tập con nhỏ trong `python-service/app/index_store.py`.
  - Lập chỉ mục theo lô (`encode_images_batch`, `batch_size=16` + `store.bulk_load`) trong `model.py` & `main.py` — lập chỉ mục thành công `1.000/1.000` ảnh vào MySQL 8.4.9 (`0` lỗi).
- **Cấu hình Docker an toàn hơn:** Bổ sung `.dockerignore` (loại trừ `.env`, `.git`, `.venv`, tệp upload tạm) và tách biến `DOCKER_DB_USER` trong `docker-compose.yml` để tránh xung đột với `DB_USER=root` cục bộ.

### Fixed
- **MySQL 8 Strict Mode:** Nới rộng các cột `id` và khóa ngoại lên `VARCHAR(64)` trong `database/schema_mysql.sql`, `database/schema_pgsql.sql` và giới hạn an toàn độ dài slug trong `database/seed.php` (PR #4).
- **Làm sạch nguồn gốc dữ liệu:** Xóa 17 ảnh có tác giả không rõ (`Unknown`/`Anonymous`/`Wikimedia Commons Contributor` chung chung) và khóa bộ lọc tác giả bắt buộc trong `scripts/expand_wikimedia_500.py`.

## [1.2.0] — 2026-12-14
### Added
- **CI/CD & Docker:** Bổ sung `.github/workflows/ci.yml` (PHP lint, SQLite PDO tests, MySQL 8.0 service tests, OSS readiness audit, Python unit tests) và `docker-compose.yml` dựng trọn bộ MySQL 8.0 + Python SigLIP + PHP 8.3.
- **Hỗ trợ CSDL linh hoạt:** Bổ sung driver `sqlite` tự khởi tạo schema trong `PdoConnection.php`; bổ sung bài test `tests/test_mysql_repositories.php` kiểm chứng trực tiếp MySQL 8.0.
- **Bảo mật nội bộ & Chống lạm dụng:** Xác thực `X-Internal-Token` cho các endpoint ghi trên Python AI & MongoDB bridge; thêm `RateLimiterService` bảo vệ `/login` và `/api/public/search`.
- **Nâng cấp AI tìm kiếm tiếng Việt:** Hỗ trợ truy vấn không dấu (diacritic-insensitive lexical fallback), xử lý mệnh đề phủ định (`không có ...`) và tìm ảnh tương tự thị giác (`POST /similar`, `/api/public/similar`, hiển thị trên trang chi tiết `/image/{id}`).
- **Nâng cấp UX & Quản trị:** Nút sao chép ghi công TASL 1 chạm (Plain / HTML / Markdown) trên trang chi tiết và widget nhúng; phân trang + sắp xếp kho ảnh (hỗ trợ cả MongoDB và SQL `LIMIT/OFFSET`); tính năng nhập hàng loạt CSV + ZIP (`/admin/images/bulk-import`).
- **Tài liệu OSS & Agent Skills:** Bổ sung `CHANGELOG.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `.github/` templates và 2 Workspace Skills (`vietnamese-image-vault`, `oss-dev-agent`).

### Fixed
- Khắc phục xung đột proxy cục bộ bằng `CURLOPT_NOPROXY => '127.0.0.1,localhost'` trong `PythonClientService` và `MongoBridgeClient`.
- Khắc phục tương thích `PDO::PARAM_INT` cho cột `is_public` (`TINYINT(1)`) trên MySQL 8.0 strict mode trong `SqlCollectionRepository`.
- Tự động đồng bộ vector từ CSDL lên RAM Python khi gọi `/health` trên PHP (tránh `indexed_count = 0` sau khi khởi động lại dịch vụ Python với MySQL/PostgreSQL/SQLite).

## [1.0.0] — 2026-12-10
### Added
- Phát hành phiên bản đầu tiên đầy đủ 5 nhóm chức năng bắt buộc (Quản lý kho & giấy phép TASL, Duyệt & mở ảnh gốc, Tìm theo mô tả tiếng Việt với SigLIP Multilingual, Rà soát kết quả `/admin/eval`, Nhúng `/embed` & Public CORS API).
- Bộ dữ liệu 45 ảnh thật Wikimedia Commons (5 bộ sưu tập), 20 truy vấn kiểm thử (1 & 2 thuộc tính), bộ test E2E/Workflow/Security/SQL PDO.
