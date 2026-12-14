# Hướng dẫn đóng góp (Contributing Guide)

Cảm ơn bạn đã tham gia phát triển dự án **Kho ảnh tra cứu bằng mô tả tiếng Việt (Đề tài 21 – FIT4111)**.

## 1. Quy trình làm việc chuẩn (Issue → Branch → PR → Review → Release)

Mọi thay đổi (tính năng mới, sửa lỗi, cập nhật tài liệu) đều tuân theo quy trình sau:

1. **Tạo Issue:** Mô tả rõ vấn đề hoặc tính năng cần làm, cách tái hiện lỗi (nếu là bug) và tiêu chí hoàn thành.
2. **Tạo nhánh từ `main` theo tiền tố định danh cá nhân (xem chi tiết phân công tại [docs/TEAM_CONTRIBUTIONS.md](docs/TEAM_CONTRIBUTIONS.md)):**
   - **Phạm Vũ Trần Anh** *(Xanh dương — Core, AI SigLIP, Bảo mật, CI/CD)*: `trananhpv/*`, `trananhpv/feat/*`, `trananhpv/fix/*`, `trananhpv/docs/*`, `trananhpv/ci/*`
   - **Nguyễn Đức Dũng** *(Xanh lá — CSDL MySQL/PgSQL/Mongo, Quản trị, Bulk Import)*: `dungnd/*`, `dungnd/feat/*`, `dungnd/fix/*`, `dungnd/db/*`, `dungnd/test/*`
   - **Đào Văn Huy Bình** *(Cam — Frontend/UX, Embed, Eval, Dữ liệu Wikimedia & Benchmark)*: `binhdvh/*`, `binhdvh/feat/*`, `binhdvh/fix/*`, `binhdvh/ui/*`, `binhdvh/data/*`
3. **Phát triển & Kiểm thử cục bộ:**
   - Không commit file `.env` hoặc mật khẩu thật.
   - Chạy kiểm thử tự động trước khi đẩy code: `bash scripts/test.sh` (Linux) hoặc chạy `pytest tests/`.
4. **Mở Pull Request (PR):**
   - Liên kết tới Issue tương ứng (ví dụ: `Closes #12`).
   - Ghi rõ thay đổi đã thực hiện và kết quả chạy kiểm thử (kèm ảnh/log minh chứng).
5. **Review chéo & Merge:**
   - Ít nhất 1 thành viên khác đọc code, chạy thử luồng liên quan và phê duyệt (Approve) trước khi merge vào `main`.
6. **Phát hành (Release Tag):**
   - Gắn thẻ phiên bản theo chuẩn SemVer (ví dụ `v1.0.0`) khi hoàn thiện bản bàn giao chạy sạch trên Linux.

## 2. Quy chuẩn mã nguồn & An toàn

- **PHP:** Dùng PHP 8.2+, tách rõ Controller / Service / Repository; luôn dùng PDO Prepared Statements cho SQL, `e()` (`htmlspecialchars`) khi xuất HTML, và kiểm tra CSRF token cho mọi yêu cầu ghi dữ liệu.
- **Python:** Tuân thủ PEP 8, khai báo type hints với Pydantic cho mọi hợp đồng JSON.
- **Dữ liệu & Giấy phép:** Mọi ảnh đưa vào kho mẫu phải có nguồn hợp pháp và ghi đầy đủ `author_name`, `source_url`, `license_code` trong `data/metadata.csv` và `THIRD_PARTY_LICENSES.md`.
