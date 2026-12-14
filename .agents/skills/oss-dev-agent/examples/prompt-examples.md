# Kịch bản Prompt Minh họa Sử dụng Skill `oss-dev-agent`

Các ví dụ dưới đây minh họa cách người dùng giao việc cho AI Agent khi Skill `oss-dev-agent` được cài đặt trong workspace.

---

## Kịch bản 1 — Kiểm toán mức độ sẵn sàng Mã nguồn mở trước khi công khai repo
- **Prompt người dùng:**
  > "Hãy kiểm tra repo này đã đạt chuẩn để công khai mã nguồn mở chưa, có bị lộ bí mật hay thiếu giấy phép không?"
- **Hành động của AI Agent (kích hoạt `oss-dev-agent`):**
  1. Đọc `SKILL.md` và chạy `python .agents/skills/oss-dev-agent/scripts/check_oss_readiness.py .`.
  2. Đối chiếu kết quả `PASS/WARN/FAIL` trên 10 tiêu chí (README, LICENSE, CONTRIBUTING, THIRD_PARTY_LICENSES, `.gitignore`, `.env.example`, Tests, Setup script, Secret Scan, AI Agent Skill).
  3. Lập danh sách hành động khắc phục theo thứ tự ưu tiên (khắc phục mọi mục `FAIL` trước khi push).

---

## Kịch bản 2 — Chuẩn hóa `README.md` và đẩy code đúng quy trình Git
- **Prompt người dùng:**
  > "Cập nhật README đưa phần cài đặt lên đầu, kiến trúc để sau, bổ sung hướng dẫn chạy Windows rồi push lên GitHub."
- **Hành động của AI Agent:**
  1. Kiểm tra `CONTRIBUTING.md` và nhánh Git hiện tại (tham chiếu `references/git-oss-workflow.md`).
  2. Tách nhánh `docs/...` (hoặc commit trên nhánh yêu cầu) với thông điệp chuẩn Conventional Commits: `docs(readme): dua huong dan cai dat len dau README`.
  3. Chạy `check_oss_readiness.py` + `git status` để chắc chắn không đưa `.env` hay `.venv` vào staging.
  4. Push lên remote và trả về mã commit + danh sách tệp thay đổi.

---

## Kịch bản 3 — Thêm thư viện/mô hình AI hoặc dữ liệu ảnh mới vào dự án
- **Prompt người dùng:**
  > "Thêm 10 ảnh mẫu mới từ Wikimedia Commons vào kho dữ liệu và cập nhật tài liệu bản quyền."
- **Hành động của AI Agent:**
  1. Đọc `references/license-and-attribution.md` để kiểm tra tương thích giấy phép (`CC0-1.0`, `CC-BY-4.0`, `CC-BY-SA-4.0`).
  2. Yêu cầu đầy đủ 4 trường ghi công chuẩn **TASL** (`Title`, `Author`, `Source URL`, `License Code + URL`) trong `data/metadata.csv` và cập nhật `THIRD_PARTY_LICENSES.md`.
  3. Chạy lại `seed` + kiểm thử tự động xác nhận mọi trang hiển thị và trang nhúng `/embed` giữ đủ thông tin ghi công trước khi mở Pull Request theo mẫu `examples/pr-template.md`.
