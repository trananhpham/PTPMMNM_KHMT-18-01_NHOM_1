# Báo cáo Đánh giá Thực nghiệm Hệ thống Tra cứu Ảnh AI Tiếng Việt

- **Thời điểm đo:** `2026-12-18 23:35`
- **Mô hình AI:** `google/siglip-base-patch16-256-multilingual` (768 chiều, Apache-2.0, chạy cục bộ CPU)
- **Quy mô kho dữ liệu chuẩn:** **1000 ảnh thật Wikimedia Commons** (8 bộ sưu tập · `0` tiêu đề trùng · `0` nhóm thẻ trùng · `0` ảnh thiếu tác giả)
- **Thuật toán mặc định:** `Hybrid` (`alpha = 0.50`, Gödel t-norm đa thuộc tính + BM25/Bigram/Đồng nghĩa/Typo + Vision-Floor Fusion 2 tầng + Phạt phủ định Z-score)

---

## 1. Phân bố Kho dữ liệu 1.000 ảnh chuẩn TASL

| Bộ sưu tập | Số lượng ảnh | Tỷ lệ |
| :--- | :---: | :---: |
| Công nghệ, Giao thông và Đô thị | 183 | 18.3% |
| Đời sống và Đồ vật quen thuộc | 169 | 16.9% |
| Động vật và Thiên nhiên hoang dã | 168 | 16.8% |
| Ẩm thực Việt Nam và Đồ uống | 106 | 10.6% |
| Khuôn viên và Hội trường | 102 | 10.2% |
| Phòng máy tính và Lớp học | 97 | 9.7% |
| Thiên nhiên và Kiến trúc Việt Nam | 94 | 9.4% |
| Thư viện và Góc học tập | 81 | 8.1% |

**Phân bổ giấy phép mở:** `CC-BY-SA-4.0` (596) · `CC-BY-4.0` (225) · `CC0-1.0` (179)

---

## 2. So sánh 3 chế độ xếp hạng trên 20 truy vấn chuẩn (`data/eval_queries.csv`, kho 1.000 ảnh)

| Chế độ xếp hạng | Nhóm truy vấn | Số câu | Top-1 | Top-3 | Top-5 | MRR | Đứng trước khớp 1 phần | Độ trễ AI TB (ms) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `meta_only` (chỉ văn bản/metadata) | 1 thuộc tính | 10 | 9/10 (90%) | 10/10 (100%) | 10/10 (100%) | 0.950 | 10/10 | 59 ms |
| `meta_only` (chỉ văn bản/metadata) | 2 thuộc tính | 10 | 10/10 (100%) | 10/10 (100%) | 10/10 (100%) | 1.000 | 10/10 | 113 ms |
| `vision_only` (thuần thị giác SigLIP) | 1 thuộc tính | 10 | 0/10 (0%) | 5/10 (50%) | 6/10 (60%) | 0.275 | 9/10 | 51 ms |
| `vision_only` (thuần thị giác SigLIP) | 2 thuộc tính | 10 | 3/10 (30%) | 5/10 (50%) | 6/10 (60%) | 0.439 | 8/10 | 115 ms |
| **`hybrid` (SigLIP + BM25 + Vision-Floor)** | 1 thuộc tính | 10 | **8/10 (80%)** | **9/10 (90%)** | **10/10 (100%)** | **0.875** | **10/10** | 46 ms |
| **`hybrid` (SigLIP + BM25 + Vision-Floor)** | 2 thuộc tính | 10 | **8/10 (80%)** | **10/10 (100%)** | **10/10 (100%)** | **0.900** | **10/10** | 98 ms |

---

## 3. Đánh giá Khả năng chịu lỗi ngôn ngữ tiếng Việt (`hybrid` trên 1.000 ảnh)

| Bộ kiểm thử nâng cao | Số câu | Đạt yêu cầu / Top-1 | Top-3 | MRR | Ghi chú |
| :--- | :---: | :---: | :---: | :---: | :--- |
| **Tiếng Việt không dấu** | 5 | **4/5 (80%)** | **5/5 (100%)** | **0.867** | Nhận diện câu bỏ dấu hoàn toàn (`phong may co bang trang`...) |
| **Đồng nghĩa & Sai chính tả** | 5 | **5/5 (100%)** | **5/5 (100%)** | **1.000** | Khớp đồng nghĩa (`xe hơi`, `máy tính xách tay`) & typo (`lapotp`) |
| **Mệnh đề phủ định (`không có ...`)** | 4 | **4/4 (100%)** | — | — | Ảnh không chứa thuộc tính bị phủ định xếp trên ảnh chứa thuộc tính đó |

---

## 4. Kiểm chứng Vision-Floor Fusion: Tìm ảnh đặt tên KHÔNG liên quan

Mô phỏng thay tiêu đề ảnh thật bằng chuỗi hoàn toàn không liên quan (`"hôm nay trời đẹp"`) trên 8 chủ đề đa dạng (giữ nguyên toàn kho 1.000 ảnh):

- **`meta_only` (chỉ tìm theo văn bản):** tìm lại được **0/8 (0%)**.
- **`hybrid` + Vision-Floor Fusion:** tìm lại được **8/8 (100%)**, trong đó **8/8** lên ngay **Trang 1 (Top-24)**.

| Từ khóa tìm kiếm | ID ảnh kiểm thử | Hạng `meta_only` | Hạng `hybrid` + Vision-Floor | Điểm Hybrid |
| :--- | :--- | :---: | :---: | :---: |
| `cây xanh` | `exp-1033` | Không thấy | **#2** | `0.967` |
| `ô tô` | `exp-1003` | Không thấy | **#16** | `0.975` |
| `xe máy` | `exp-407` | Không thấy | **#9** | `0.981` |
| `bãi biển` | `exp-1024` | Không thấy | **#7** | `0.971` |
| `bát phở` | `exp-490` | Không thấy | **#10** | `0.987` |
| `laptop` | `img-09` | Không thấy | **#8** | `0.994` |
| `đồng hồ` | `exp-1146` | Không thấy | **#18** | `0.968` |
| `ngọn núi` | `exp-106` | Không thấy | **#2** | `0.968` |

---

## 5. Hiệu năng độ trễ trên CPU (34 truy vấn `hybrid` qua luồng PHP → Python AI)

- **Độ trễ dịch vụ AI Python (`latency_ms`):** trung bình **285.5 ms** · trung vị (p50) **91 ms** · p95 **1034 ms**.
- **Độ trễ đầu cuối HTTP PHP → Python → MongoDB:** trung bình **429.9 ms** · trung vị (p50) **243 ms** · p95 **1175 ms**.

*(Chi tiết từng truy vấn được lưu tại `docs/benchmark_results.csv`.)*
