---
name: oss-dev-agent
description: >-
  Standardized workflow, licensing guardrails, security checks, and automated
  readiness verification for an AI Agent developing open-source software (OSS).
  Use when scaffolding an open-source repository, contributing via Issue/Branch/PR,
  auditing open-source licenses and third-party attribution, writing README or
  CONTRIBUTING docs, checking for leaked secrets, or preparing a SemVer release.
---

# AI Agent Skill — Phát triển Phần mềm Mã nguồn mở (OSS Dev Agent)

Skill này trang bị cho AI Agent quy trình chuẩn hóa, nguyên tắc tuân thủ giấy phép, hàng rào bảo mật và công cụ tự kiểm tra khi tham gia xây dựng, bảo trì hoặc đóng góp vào một dự án **Phần mềm Mã nguồn mở (Open-Source Software — OSS)**.

---

## 1. Khi nào kích hoạt Skill này
Kích hoạt khi người dùng yêu cầu bất kỳ tác vụ nào liên quan đến vòng đời phát triển mã nguồn mở:
- Khởi tạo hoặc chuẩn hóa kho mã nguồn mở (`README.md`, `LICENSE`, `CONTRIBUTING.md`, `THIRD_PARTY_LICENSES.md`, `.gitignore`, `.env.example`).
- Thực hiện quy trình đóng góp chuẩn: **Issue → Feature/Fix/Docs Branch → Conventional Commits → Test → Pull Request → Review → SemVer Release**.
- Rà soát tuân thủ giấy phép mã nguồn mở (MIT, Apache-2.0, GPL-3.0, CC0/CC-BY/CC-BY-SA) và ghi công dữ liệu/tài nguyên chuẩn TASL.
- Kiểm tra an toàn trước khi đẩy mã công khai (chống lộ bí mật `.env`/API key/token, chống đẩy tệp nhị phân/venv/cache).
- Bàn giao chéo (cross-handover) để người khác cài đặt và chạy được từ môi trường sạch.

---

## 2. Quy trình 6 bước bắt buộc cho AI Agent

### Bước 1 — Khảo sát kho mã nguồn & trạng thái Git
1. Kiểm tra nhánh hiện tại, lịch sử commit và tệp cấu hình (`.gitignore`, `CONTRIBUTING.md`, `LICENSE`, `README.md`).
2. Chạy script đánh giá nhanh mức độ sẵn sàng mã nguồn mở:
   ```bash
   python scripts/check_oss_readiness.py <duong-dan-repo>
   ```
3. Tóm tắt các hạng mục đạt/chưa đạt trước khi đề xuất thay đổi.

### Bước 2 — Tách nhánh đúng quy chuẩn (không sửa bừa trên `main`)
Tuân theo quy tắc đặt tên nhánh (chi tiết tại [references/git-oss-workflow.md](./references/git-oss-workflow.md)):
- Tính năng mới: `feat/<mo-ta-ngan>`
- Sửa lỗi: `fix/<mo-ta-ngan>`
- Tài liệu / cấu hình: `docs/<mo-ta-ngan>`
- Kiểm thử / chất lượng: `test/<mo-ta-ngan>`
- Tái cấu trúc: `refactor/<mo-ta-ngan>`

### Bước 3 — Thực thi mã nguồn kèm ràng buộc chất lượng & bản quyền
1. **Không hardcode bí mật:** Mọi mật khẩu, chuỗi kết nối DB, API key phải đọc từ biến môi trường và chỉ ghi giá trị mẫu vào `.env.example`.
2. **Kiểm tra giấy phép thư viện/mô hình/dữ liệu thêm mới:**
   - Đối chiếu tính tương thích giấy phép với giấy phép gốc của dự án (xem [references/license-and-attribution.md](./references/license-and-attribution.md)).
   - Nếu thêm thư viện, trọng số AI hoặc bộ dữ liệu ngoài, cập nhật ngay `THIRD_PARTY_LICENSES.md` và metadata ghi công chuẩn **TASL** (*Title, Author, Source, License*).
3. **Giữ tài liệu đồng bộ với mã nguồn:**
   - Trong `README.md`, đặt **Hướng dẫn Cài đặt & Chạy nhanh (Quick Start)** ở đầu để người dùng/nhóm bàn giao chạy được ngay, sau đó mới trình bày chức năng, kiến trúc và kết quả đánh giá.

### Bước 4 — Kiểm thử & Xác minh trước khi commit
AI Agent **không được** coi tác vụ là hoàn tất khi chưa chạy kiểm chứng:
1. Chạy bộ kiểm thử tự động của dự án (unit test, repository/API test, E2E test).
2. Chạy lại `python scripts/check_oss_readiness.py <duong-dan-repo>` để xác nhận:
   - Không có tệp `.env`, khóa riêng tư hoặc chuỗi token lộ trong mã nguồn.
   - Không có thư mục phụ thuộc/cache (`.venv/`, `node_modules/`, `vendor/`, `*.safetensors`) bị theo dõi bởi Git.
   - Có đủ các tệp chuẩn cộng đồng (`LICENSE`, `README.md`, `CONTRIBUTING.md`, `.gitignore`, `.env.example`).

### Bước 5 — Commit chuẩn Conventional Commits & Mở Pull Request
1. Dùng đúng định dạng: `<type>(<scope>): <mô tả ngắn gọn, rõ ý>`
   - Ví dụ: `docs(readme): dua huong dan cai dat len dau va bo sung SKILL.md`
2. Trình bày mô tả Pull Request theo mẫu [examples/pr-template.md](./examples/pr-template.md), đính kèm:
   - Liên kết Issue (`Closes #<id>`).
   - Danh sách thay đổi cốt lõi.
   - Bằng chứng chạy kiểm thử (lệnh đã chạy + kết quả pass).

### Bước 6 — Phát hành & Bàn giao chéo (Release & Cross-Handover)
1. Kiểm tra lại quy trình cài từ môi trường sạch / CSDL rỗng bằng script tự động (`setup.sh` / `run.sh` / `run_windows.ps1`).
2. Gắn thẻ phiên bản theo chuẩn **Semantic Versioning (`MAJOR.MINOR.PATCH`)**, ví dụ `v1.0.0`, kèm Release Notes rõ thay đổi.

---

## 3. Hàng rào bảo vệ bắt buộc (Guardrails)
AI Agent **TUYỆT ĐỐI KHÔNG ĐƯỢC**:
- Commit tệp `.env`, mật khẩu thật, API key, khóa SSH/TLS hoặc dữ liệu cá nhân vào lịch sử Git.
- Sử dụng mã nguồn, mô hình AI hoặc hình ảnh không rõ nguồn gốc/giấy phép, hoặc gộp mã nguồn giấy phép xung đột (ví dụ: nhúng mã GPL bắt buộc copyleft vào dự án MIT mà không tuân thủ điều khoản GPL).
- Xóa bỏ hoặc che khuất thông tin ghi công tác giả/giấy phép (copyright notice, TASL attribution) của bên thứ ba.
- `git push --force` lên nhánh `main` hoặc ghi đè lịch sử commit công khai của nhóm khi chưa có sự đồng ý rõ ràng.
- Bỏ qua bước kiểm thử hoặc bịa đặt kết quả test chưa chạy.

---

## 4. Tài liệu tham chiếu & Ví dụ đi kèm (Progressive Disclosure)
Chỉ đọc sâu các tệp dưới đây khi tác vụ hiện tại cần tới:
- **Quy chuẩn giấy phép & ghi công TASL:** [references/license-and-attribution.md](./references/license-and-attribution.md)
- **Quy trình Git, Conventional Commits & SemVer:** [references/git-oss-workflow.md](./references/git-oss-workflow.md)
- **Minh họa áp dụng thực tế (Đề tài 21 — FIT4111):** [references/project-case-study.md](./references/project-case-study.md)
- **Script kiểm tra tự động độ sẵn sàng OSS:** [scripts/check_oss_readiness.py](./scripts/check_oss_readiness.py)
- **Mẫu Issue / Pull Request / Kịch bản Prompt:**
  - [examples/issue-template.md](./examples/issue-template.md)
  - [examples/pr-template.md](./examples/pr-template.md)
  - [examples/prompt-examples.md](./examples/prompt-examples.md)
