# Danh mục Giấy phép Bên thứ ba (Third-Party Licenses)

Dự án phát hành mã nguồn tự viết dưới giấy phép **MIT** (xem tệp `LICENSE`). Dưới đây là danh mục giấy phép riêng cho từng thành phần bên thứ ba gồm: thư viện phần mềm, trọng số mô hình AI, dữ liệu ảnh và tài nguyên.

## 1. Trọng số Mô hình AI (Model Weights)

| Mô hình | Nguồn | Giấy phép | Ghi chú sử dụng |
| :--- | :--- | :--- | :--- |
| `google/siglip-base-patch16-256-multilingual` | HuggingFace (`https://huggingface.co/google/siglip-base-patch16-256-multilingual`) | **Apache-2.0** | Dùng trực tiếp cho trích xuất đặc trưng ảnh và văn bản tiếng Việt (`padding="max_length"`). Trọng số được tải động qua HuggingFace Hub khi chạy `scripts/setup.sh`, không đóng gói trực tiếp vào git. |

## 2. Thư viện Phần mềm (PHP & Python)

### Phía Python (`python-service/requirements.txt`)
| Thư viện | Phiên bản tham chiếu | Giấy phép | Nguồn |
| :--- | :--- | :--- | :--- |
| `fastapi` | `>=0.115.0` | MIT | https://github.com/fastapi/fastapi |
| `uvicorn` | `>=0.32.0` | BSD-3-Clause | https://github.com/encode/uvicorn |
| `pydantic` | `>=2.9.0` | MIT | https://github.com/pydantic/pydantic |
| `transformers` | `>=4.46.0` | Apache-2.0 | https://github.com/huggingface/transformers |
| `torch` | `>=2.4.0` | BSD-3-Clause | https://pytorch.org/ |
| `sentencepiece` | `>=0.2.0` | Apache-2.0 | https://github.com/google/sentencepiece |
| `protobuf` | `>=4.25.0` | BSD-3-Clause | https://github.com/protocolbuffers/protobuf |
| `Pillow` | `>=10.4.0` | HPND (MIT-CMU) | https://python-pillow.org/ |
| `numpy` | `>=1.26.0` | BSD-3-Clause | https://numpy.org/ |
| `requests` / `pytest` | `>=2.32.0` / `>=8.3.0` | Apache-2.0 / MIT | Dùng cho bộ kiểm thử tự động E2E PHP–Python |

### Phía PHP (`composer.json`)
| Thư viện | Mục đích | Giấy phép | Nguồn |
| :--- | :--- | :--- | :--- |
| PHP Core (`php`, `pdo`, `curl`, `gd`, `mbstring`, `fileinfo`) | Runtime web & xử lý ảnh | PHP License 3.01 | https://www.php.net/ |
| `mongodb/mongodb` *(tùy chọn giai đoạn phát triển)* | Driver MongoDB tạm | Apache-2.0 | https://github.com/mongodb/mongo-php-library |

## 3. Dữ liệu Ảnh & Mô tả Kiểm thử

Toàn bộ **15 ảnh thực tế** trong bản bàn giao (`data/sample_images/`) được lấy hợp pháp từ **Wikimedia Commons** (tham khảo chuẩn ghi công TASL: https://commons.wikimedia.org/wiki/Commons:Reusing_content_outside_Wikimedia) và lưu đầy đủ `author_name`, `source_url`, `license_code`, `license_url` theo từng tệp tại `data/metadata.csv`:

| Mã ảnh | Tệp ảnh | Tác giả | Giấy phép gốc | Nguồn |
| :--- | :--- | :--- | :--- | :--- |
| `img-01` | `wiki_computer_lab_baraboo.jpg` | JackFromWisconsin | CC0 1.0 | Wikimedia Commons |
| `img-02` | `wiki_classroom_withers.jpg` | Bmclayto | CC BY-SA 4.0 | Wikimedia Commons |
| `img-03` | `wiki_computer_lab_kmclu.jpg` | Doorwaytoknowledge | CC0 1.0 | Wikimedia Commons |
| `img-04` | `wiki_empty_classroom_whiteboard.jpg` | Designermadsen | CC BY-SA 4.0 | Wikimedia Commons |
| `img-05` | `wiki_classroom_chalkboard.jpg` | Douglas P Perkins | CC BY 3.0 | Wikimedia Commons |
| `img-06` | `wiki_computer_lab_students.jpg` | Saintfevrier | CC BY-SA 4.0 | Wikimedia Commons |
| `img-07` | `wiki_university_library.jpg` | Frank Schulenburg | CC BY-SA 4.0 | Wikimedia Commons |
| `img-08` | `wiki_books_lamp.jpg` | chuttersnap | CC0 1.0 | Wikimedia Commons |
| `img-09` | `wiki_laptop_coffee_desk.jpg` | Lauren Mancke | CC0 1.0 | Wikimedia Commons |
| `img-10` | `wiki_chemistry_lab.jpg` | Belikov Maxim | CC BY 4.0 | Wikimedia Commons |
| `img-11` | `wiki_campus_courtyard.jpg` | Ian Ehm | CC BY 4.0 | Wikimedia Commons |
| `img-12` | `wiki_auditorium_red_seats.jpg` | LAMBGRABUSAM 73820T ONFAT | CC BY-SA 4.0 | Wikimedia Commons |
| `img-13` | `wiki_cafeteria_sfsu.jpg` | Michael Ocampo | CC BY 2.0 | Wikimedia Commons |
| `img-14` | `wiki_bicycle_parking.jpg` | Vegasjon | CC BY-SA 4.0 | Wikimedia Commons |
| `img-15` | `wiki_lecture_hall.jpg` | Breadchastick | CC BY 3.0 | Wikimedia Commons |

Bộ mô tả kiểm thử tiếng Việt (`data/eval_queries.csv`, gồm 6 truy vấn 1 thuộc tính và 6 truy vấn 2 thuộc tính) phát hành kèm theo giấy phép **CC BY 4.0**, lưu rõ cột `author_group` (nhóm bạn đối chiếu cần rà soát/bổ sung thêm câu mô tả bằng lời của họ trước khi bảo vệ).
