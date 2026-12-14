# Chính sách Bảo mật (Security Policy)

## Phiên bản được hỗ trợ

| Phiên bản | Trạng thái hỗ trợ |
| :--- | :--- |
| `1.2.x` | Đang hỗ trợ vá bảo mật |
| `1.1.x` | Đang hỗ trợ vá bảo mật |
| `1.0.x` | Đang hỗ trợ vá bảo mật |

## Các biện pháp bảo vệ tích hợp trong hệ thống
- **Chống XSS:** Toàn bộ dữ liệu xuất HTML đều được mã hóa qua hàm `e()` (`htmlspecialchars` với `ENT_QUOTES | ENT_SUBSTITUTE`, `UTF-8`).
- **Chống CSRF:** Mọi yêu cầu ghi (`POST`) trên khu vực `/admin/*` và `/login`, `/logout` bắt buộc xác thực token CSRF bằng `hash_equals()`.
- **Chống SQL Injection:** Mọi truy vấn SQL trong 5 lớp `Sql*Repository` sử dụng PDO Prepared Statements (`PDO::ATTR_EMULATE_PREPARES => false`).
- **Kiểm soát tệp tải lên:** Xác thực MIME thực bằng `finfo_file`, giới hạn dung lượng, chống trùng bằng SHA-256 và không cho thực thi mã trong thư mục lưu ảnh.
- **Bảo vệ dịch vụ nội bộ & Chống lạm dụng:** Hỗ trợ `INTERNAL_API_TOKEN` (`X-Internal-Token`) giữa PHP ↔ Python và `RateLimiterService` giới hạn tần suất cho `/login` và `/api/public/search`.

## Báo cáo lỗ hổng bảo mật
Vui lòng **không** đăng công khai thông tin khai thác lỗ hổng lên mục Issues chung. Hãy gửi báo cáo trực tiếp cho nhóm phụ trách kèm:
1. Mô tả lỗ hổng và mức độ ảnh hưởng.
2. Các bước tái hiện tối thiểu (PoC).
3. Đề xuất bản vá (nếu có).

Nhóm sẽ phản hồi xác nhận trong vòng 48 giờ và công bố bản vá trong bản phát hành tiếp theo.
