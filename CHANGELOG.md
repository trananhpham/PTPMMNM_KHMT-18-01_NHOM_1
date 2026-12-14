# Changelog

Mọi thay đổi đáng chú ý của dự án **Kho ảnh tra cứu bằng mô tả tiếng Việt (Đề tài 21 — FIT4111)** được ghi nhận theo chuẩn [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/) và [Semantic Versioning](https://semver.org/).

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
