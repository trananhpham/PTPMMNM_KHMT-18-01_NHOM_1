# Quy trình Git, Conventional Commits & SemVer cho Mã nguồn mở

Tài liệu tham chiếu quy chuẩn cộng tác Git mà AI Agent cần tuân thủ khi làm việc trên kho mã nguồn mở.

---

## 1. Quy trình chuẩn (Issue → Branch → PR → Review → Release)

```text
[Issue] --> [Checkout branch từ main] --> [Code + Test] --> [Commit chuẩn] --> [Pull Request] --> [Review & Merge] --> [Tag Release]
```

1. **Issue:** Mỗi thay đổi nên gắn với 1 Issue cụ thể mô tả vấn đề/mục tiêu và tiêu chí hoàn thành (Acceptance Criteria).
2. **Nhánh (Branch Naming):**
   - `feat/<slug>` — thêm tính năng mới (ví dụ: `feat/expand-wikimedia-dataset`)
   - `fix/<slug>` — sửa lỗi (ví dụ: `fix/ui-attribution-wrap-and-mobile-ux`)
   - `docs/<slug>` — tài liệu, README, hướng dẫn, SKILL (ví dụ: `docs/update-readme-and-skill`)
   - `test/<slug>` — bổ sung kiểm thử, QA (ví dụ: `test/security-and-sql-pdo`)
   - `chore/<slug>` — cấu hình CI/CD, phụ thuộc, công cụ build
3. **Commit theo chuẩn Conventional Commits v1.0.0:**
   ```text
   <type>(<scope>): <mô tả ngắn gọn ở thể mệnh lệnh, <= 72 ký tự>

   [Thân commit giải thích "tại sao" thay đổi nếu cần]

   [Footer: Closes #<issue_id> hoặc BREAKING CHANGE: ...]
   ```
   Các `type` chuẩn: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`.
4. **Pull Request & Review chéo:**
   - PR nhỏ gọn, tập trung một mục tiêu.
   - Đính kèm lệnh kiểm thử đã chạy và kết quả thực tế (không dán giả).
   - Có ít nhất 1 thành viên đọc code & chạy thử trước khi merge vào `main`.
5. **Phiên bản hóa theo Semantic Versioning (SemVer `vMAJOR.MINOR.PATCH`):**
   - `MAJOR`: thay đổi phá vỡ tương thích ngược (breaking API/schema change).
   - `MINOR`: thêm tính năng mới tương thích ngược.
   - `PATCH`: sửa lỗi, cập nhật tài liệu nhỏ tương thích ngược.

---

## 2. Quy tắc bảo vệ lịch sử & an toàn Git cho AI Agent
- Luôn chạy `git status` và `git diff --staged` trước khi commit để chắc chắn không có tệp rác hoặc tệp nhạy cảm (`.env`, `*.key`, `*.pem`, `.venv/`, `vendor/`, `node_modules/`).
- Không dùng `git add .` mù quáng khi trong thư mục có tệp tạm/dữ liệu chạy thử; ưu tiên `git add <tệp cụ thể>`.
- Không sửa lịch sử đã đẩy công khai (`git push --force` lên `main`).
- Nếu gặp lỗi chứng chỉ TLS trên Windows khi dùng proxy cục bộ với Git `schannel`, chuyển sang OpenSSL backend thay vì tắt xác thực SSL:
  ```bash
  git -c http.sslBackend=openssl push origin <branch>
  ```
