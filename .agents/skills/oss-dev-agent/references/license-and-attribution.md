# Quy chuẩn Giấy phép Mã nguồn mở & Ghi công (License & Attribution)

Tài liệu tham chiếu giúp AI Agent kiểm tra tính hợp pháp khi chọn giấy phép cho dự án, tích hợp thư viện/mô hình AI bên thứ ba và ghi công tài nguyên dữ liệu.

---

## 1. Bảng so sánh nhanh các giấy phép mã nguồn mở phổ biến

| Giấy phép | Nhóm | Cho phép thương mại | Yêu cầu giữ bản quyền (Notice) | Copyleft (bắt buộc mở mã dẫn xuất) | Phù hợp khi |
| :--- | :--- | :---: | :---: | :---: | :--- |
| **MIT** | Permissive | Có | Có | Không | Dự án web/app/học thuật muốn tái sử dụng tối đa, ngắn gọn |
| **Apache-2.0** | Permissive + Patent | Có | Có (+ NOTICE nếu có) | Không | Thư viện, dịch vụ AI, trọng số mô hình (ví dụ: SigLIP) cần bảo vệ bằng sáng chế |
| **BSD-3-Clause** | Permissive | Có | Có | Không | Thư viện khoa học, SDK không cho phép dùng tên tác giả để quảng bá |
| **GPL-3.0** | Strong Copyleft | Có | Có | **Có (toàn bộ sản phẩm dẫn xuất)** | Phần mềm muốn đảm bảo mọi bản sửa đổi phân phối đều phải mở mã |
| **LGPL-3.0** | Weak Copyleft | Có | Có | Chỉ với phần thư viện sửa đổi | Thư viện liên kết động |
| **CC0-1.0** | Public Domain | Có | Không bắt buộc (nên ghi rõ nguồn) | Không | Bộ dữ liệu, ảnh mẫu công cộng |
| **CC-BY-4.0** | Creative Commons | Có | **Bắt buộc ghi công** | Không | Dữ liệu, ảnh, tài liệu Wikimedia Commons |
| **CC-BY-SA-4.0** | ShareAlike | Có | **Bắt buộc ghi công** | **Có (cùng giấy phép cho tác phẩm phái sinh)** | Ảnh/tài liệu cộng đồng cần giữ mở tương tự |

---

## 2. Nguyên tắc kiểm tra tương thích cho AI Agent
1. **Giấy phép dự án gốc (ví dụ `MIT`):**
   - Tương thích trực tiếp khi phụ thuộc thư viện/mô hình `MIT`, `BSD`, `Apache-2.0`, `ISC`, `PSF`.
   - **Cảnh báo ngay cho người dùng** nếu định sao chép/liên kết tĩnh mã `GPL-3.0` hoặc `AGPL-3.0` vào dự án `MIT`.
2. **Trọng số mô hình AI (AI Weights):**
   - Kiểm tra rõ giấy phép trên trang phát hành (ví dụ: `google/siglip-base-patch16-256-multilingual` là **Apache-2.0**).
   - Không mặc định mô hình tải công khai là "tự do thương mại" (một số mô hình dùng giấy phép hạn chế/non-commercial).
3. **Ghi công tài nguyên & hình ảnh theo chuẩn TASL (Wikimedia Commons):**
   Mỗi tài nguyên ngoài phải lưu đủ 4 trường:
   - **T (Title):** Tên/tiêu đề tài nguyên.
   - **A (Author):** Tên tác giả gốc.
   - **S (Source):** Đường dẫn nguồn gốc (URL cụ thể).
   - **L (License):** Mã giấy phép + liên kết tới điều khoản giấy phép (ví dụ `CC-BY-SA-4.0` → `https://creativecommons.org/licenses/by-sa/4.0/`).

---

## 3. Checklist cập nhật `THIRD_PARTY_LICENSES.md`
Mỗi khi AI Agent thêm thư viện, công cụ, mô hình AI hoặc bộ dữ liệu mới:
- [ ] Ghi rõ tên thành phần + phiên bản (hoặc commit/tag).
- [ ] Ghi rõ loại giấy phép (SPDX identifier: `MIT`, `Apache-2.0`, `BSD-3-Clause`, `CC-BY-4.0`...).
- [ ] Ghi rõ liên kết nguồn chính thức (GitHub/PyPI/HuggingFace/Wikimedia).
- [ ] Ghi chú ngắn phạm vi sử dụng trong dự án.
