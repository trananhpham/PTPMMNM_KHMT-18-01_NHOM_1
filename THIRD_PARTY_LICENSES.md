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

Toàn bộ **45 ảnh thực tế** trong bản bàn giao (`data/sample_images/`) được lấy hợp pháp từ **Wikimedia Commons** (tham khảo chuẩn ghi công TASL: https://commons.wikimedia.org/wiki/Commons:Reusing_content_outside_Wikimedia) và lưu đầy đủ `author_name`, `source_url`, `license_code`, `license_url` theo từng tệp tại `data/metadata.csv`:

| Mã ảnh | Tệp ảnh | Bộ sưu tập | Tác giả | Giấy phép | Nguồn |
| :--- | :--- | :--- | :--- | :---: | :--- |
| `img-01` | `wiki_computer_lab_baraboo.jpg` | Phòng máy tính và Lớp học | JackFromWisconsin | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Computer_Lab_Baraboo.jpg) |
| `img-02` | `wiki_classroom_withers.jpg` | Phòng máy tính và Lớp học | Bmclayto | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Classroom_in_Withers.JPG) |
| `img-03` | `wiki_computer_lab_kmclu.jpg` | Phòng máy tính và Lớp học | Doorwaytoknowledge | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Computer_Lab_KMCLU_Urdu_Department.jpg) |
| `img-04` | `wiki_empty_classroom_whiteboard.jpg` | Phòng máy tính và Lớp học | Designermadsen | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:EmptyClassRoomByDesignermadsen.jpg) |
| `img-05` | `wiki_classroom_chalkboard.jpg` | Phòng máy tính và Lớp học | Douglas P Perkins | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Chokai_JHS_2B_classroom_2.jpg) |
| `img-06` | `wiki_computer_lab_students.jpg` | Phòng máy tính và Lớp học | Saintfevrier | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Kefalonia_Wild_Flora_project_students_in_computer_lab.jpg) |
| `img-07` | `wiki_university_library.jpg` | Thư viện và Góc học tập | Frank Schulenburg | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Blick_in_den_Heyne-Lesesaal_der_Nieders%C3%A4chsischen_Staats-_und_Universit%C3%A4tsbibliothek,_September_2022.jpg) |
| `img-08` | `wiki_books_lamp.jpg` | Thư viện và Góc học tập | chuttersnap | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Books_in_stack_with_lamps_(Unsplash).jpg) |
| `img-09` | `wiki_laptop_coffee_desk.jpg` | Thư viện và Góc học tập | Lauren Mancke | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Laptop_and_coffee_on_a_desk.jpg) |
| `img-10` | `wiki_chemistry_lab.jpg` | Thư viện và Góc học tập | Belikov Maxim | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Equipment_and_glassware.jpg) |
| `img-11` | `wiki_campus_courtyard.jpg` | Khuôn viên và Hội trường | Ian Ehm | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Universit%C3%A4t_Wien_Campus_Hof_(Ian_Ehm)_1.jpg) |
| `img-12` | `wiki_auditorium_red_seats.jpg` | Khuôn viên và Hội trường | LAMBGRABUSAM 73820T ONFAT | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:HK_YTM_Kln_West_%E8%A5%BF%E4%B9%9D%E9%BE%8D%E6%96%87%E5%8C%96%E5%8D%80_WKCD_HKPM_%E9%A6%99%E6%B8%AF%E6%95%85%E5%AE%AE%E6%96%87%E5%8C%96%E5%8D%9A%E7%89%A9%E9%A4%A8_Hong_Kong_Palace_Museum_%E8%B3%BD%E9%A6%AC%E6%9C%83%E6%BC%94%E8%AC%9B%E5%BB%B3_HKJC_Auditorium_red_seats_n_interior_design_July_2022_Px3_16.jpg) |
| `img-13` | `wiki_cafeteria_sfsu.jpg` | Khuôn viên và Hội trường | Michael Ocampo | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Cafeteria,_Cesar_Chavez_Student_Center,_SFSU_(November_2009).jpg) |
| `img-14` | `wiki_bicycle_parking.jpg` | Khuôn viên và Hội trường | Vegasjon | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Bicycles_on_the_campus_of_Harvard_University.JPG) |
| `img-15` | `wiki_lecture_hall.jpg` | Khuôn viên và Hội trường | Breadchastick | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Grace_Knox_Lecture_Hall,_University_at_Buffalo_(Buffalo,_NY_-_12-10-08).jpg) |
| `img-16` | `wiki_lecture_theatre_tiers.jpg` | Phòng máy tính và Lớp học | B Sutherland | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Convocation_Hall_(5769840837).jpg) |
| `img-17` | `wiki_school_corridor.jpg` | Phòng máy tính và Lớp học | Motown31 | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:2nd_floor_hallway.JPG) |
| `img-18` | `wiki_students_studying_group.jpg` | Phòng máy tính và Lớp học | Mikepascoe | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Physical_Therapy_Teaching_Lab_at_CU_Anschutz_(October_2025).jpg) |
| `img-19` | `wiki_server_rack_room.jpg` | Phòng máy tính và Lớp học | Federal Bureau of Investigation | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:EFTA00002518_-_Server_rack_with_multiple_hard_drives_and_network_cables_connected_in_a_data_center_environment.jpg) |
| `img-20` | `wiki_electronics_lab.jpg` | Thư viện và Góc học tập | Aylons Hazzud | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Bancada_Eletronica_do_Garoa_Hacker_Clube.JPG) |
| `img-21` | `wiki_student_reading_library.jpg` | Thư viện và Góc học tập | Cornelius Varley | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Cornelius_Varley_-_Girl_Reading_a_Book_-_B1975.4.1782_-_Yale_Center_for_British_Art.jpg) |
| `img-22` | `wiki_basketball_court.jpg` | Khuôn viên và Hội trường | Tdorante10 | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Astoria_Heights_Playground_td_(2022-10-03)_03_-_Basketball_Courts.jpg) |
| `img-23` | `wiki_campus_brick_building.jpg` | Khuôn viên và Hội trường | DYVER | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Gr%C3%BCnfl%C3%A4che_zwischen_Backsteingeb%C3%A4uden,_Otto-Hahn-Platz,_Kiel-Ravensberg_2026_-_01.jpg) |
| `img-24` | `wiki_graduation_cap.jpg` | Khuôn viên và Hội trường | Thepresido | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:AUN_Students_in_Graduation_Gowns.jpg) |
| `img-25` | `wiki_vn_hoan_kiem.jpg` | Thiên nhiên và Kiến trúc Việt Nam | P. Hughes | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Hanoi_-_Turtle_Tower_(Th%C3%A1p_R%C3%B9a),_Ho%C3%A0n_Ki%E1%BA%BFm_Lake.jpg) |
| `img-26` | `wiki_vn_van_mieu.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Sai Gon Dep Lam | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Khue_van_cac_1930.jpg) |
| `img-27` | `wiki_vn_hoi_an_lanterns.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Christophe95 | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Hoi_An_Full_Moon_Festival.jpg) |
| `img-28` | `wiki_vn_ha_long_bay.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Poom Pengcharoen | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:An_island_in_Ha_Long_Bay,_Vietnam.jpg) |
| `img-29` | `wiki_vn_dragon_bridge.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Kuroczynski | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:2020_Da_Nang_Dragon_Bridge_IMG_3897.jpg) |
| `img-30` | `wiki_vn_lotus_flower.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Делфина | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Pink_and_white_Nymphaea_water_lily_flowers,_%D0%B1%D0%B5%D0%BB_%D0%B8_%D1%80%D0%BE%D0%B7%D0%BE%D0%B2_%D0%BB%D0%BE%D1%82%D0%BE%D1%81.jpg) |
| `img-31` | `wiki_vn_floating_market.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Vyacheslav Argenberg | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Can_Tho,_Vietnam,_Floating_Market,_Boats.jpg) |
| `img-32` | `wiki_life_pho_bowl.jpg` | Đời sống và Đồ vật quen thuộc | Andy Li | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:3_mushroom_curry_noodle_soup_with_ph%E1%BB%9F_-_Pho_2025-11-12.jpg) |
| `img-33` | `wiki_life_banh_mi.jpg` | Đời sống và Đồ vật quen thuộc | Stu Spivack | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:B%C3%A1nh_m%C3%AC.jpg) |
| `img-34` | `wiki_life_city_bus.jpg` | Đời sống và Đồ vật quen thuộc | https://pxhere.com/es/photo/1060732 | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:City-urban-crowd-cityscape-tourist-uk-1060732.jpg) |
| `img-35` | `wiki_life_train_station.jpg` | Đời sống và Đồ vật quen thuộc | ZemplinTemplar | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Humenn%C3%A9_railway_station_exterior_(after_reconstruction)_-_Passenger_platform_(left,_with_Platform_2),_arrived_passenger_train,_and_station_signs_at_entry_platform_(with_Platform_1),_late_afternoon_(September_2026).jpg) |
| `img-36` | `wiki_life_beach_palms.jpg` | Đời sống và Đồ vật quen thuộc | PattayaPatrol | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:DFC_1285_Palm-lined_promenade_and_sandy_beach_with_boats_on_the_blue_sea_beyond_viewed_from_across_a_quiet_coastal_road.jpg) |
| `img-37` | `wiki_life_mountain_lake.jpg` | Đời sống và Đồ vật quen thuộc | Kenny Muir | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Jokulsarlon_lake,_Iceland.jpg) |
| `img-38` | `wiki_modern_reading_room.jpg` | Thư viện và Góc học tập | Dr. Marcus Gossler | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Graz_University-Library_reading-room.jpg) |
| `img-39` | `wiki_microscope_lab.jpg` | Thư viện và Góc học tập | Smithsonian Institution /Science Service; Restored by Adam Cuerden | `CC0-1.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Barbara_McClintock_(1902-1992)_shown_in_her_laboratory_in_1947.jpg) |
| `img-40` | `wiki_notebook_pen_desk.jpg` | Thư viện và Góc học tập | Guy Sie from Utrecht, Netherlands | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Moleskine_Evernote_Smart_Notebook_and_pen_(8401944314).jpg) |
| `img-41` | `wiki_soccer_field_green.jpg` | Khuôn viên và Hội trường | Affinity24 | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Football_Pitch_Ahmadu_Bello_Stadium_Kaduna.jpg) |
| `img-42` | `wiki_coffee_shop_tables.jpg` | Khuôn viên và Hội trường | Takeaway | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:2019_02_Awesome_Coffee_Shop_in_Korat.jpg) |
| `img-43` | `wiki_vn_rice_terraces.jpg` | Thiên nhiên và Kiến trúc Việt Nam | Phi Phi Hoang | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:Ray_over_terrace_rice_field_in_Sapa_-_Trung_Ch%E1%BA%A3i..jpg) |
| `img-44` | `wiki_life_cat_sleeping.jpg` | Đời sống và Đồ vật quen thuộc | Jakub Hałun | `CC-BY-SA-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:20100727_Nikko_Tosho-gu_Nemuri-neko_5965.jpg) |
| `img-45` | `wiki_life_dog_grass.jpg` | Đời sống và Đồ vật quen thuộc | Shixart1985 | `CC-BY-4.0` | [Wikimedia](https://commons.wikimedia.org/wiki/File:A_black_dog_lies_comfortably_on_lush_green_grass,_gazing_thoughtfully_into_the_distance.jpg) |

### Tập ảnh mở rộng đã kiểm định nguồn gốc (`data/expanded_images/` — 955 ảnh)

Ngoài 45 ảnh lõi trên, dự án bổ sung **955 ảnh thật hợp pháp từ Wikimedia Commons** (nâng tổng kho lên **1.000 ảnh** phủ 8 bộ sưu tập, 87 chủ đề đa dạng), lưu đầy đủ thông tin ghi công TASL từng tệp (`image_id`, `filename`, `title`, `author_name`, `source_url`, `license_code`, `license_url`, `attribution_note`) tại [data/metadata_expanded.csv](data/metadata_expanded.csv):

- **Nguồn duy nhất:** 100% đường dẫn tệp gốc `https://commons.wikimedia.org/wiki/File:...` (`0` ảnh ngoài nguồn, `0` đường dẫn rỗng).
- **Kiểm định tác giả nghiêm ngặt:** Đã loại bỏ toàn bộ ảnh không rõ tác giả (`Unknown`, `Anonymous`, `Uncredited`, `Wikimedia Commons Contributor` chung chung) — **100% (1.000/1.000 ảnh) có tên tác giả cụ thể**.
- **Phân bổ giấy phép mở trên toàn kho 1.000 ảnh:**
  - `CC-BY-SA-4.0`: **596 ảnh** (`https://creativecommons.org/licenses/by-sa/4.0/deed.vi`)
  - `CC-BY-4.0`: **225 ảnh** (`https://creativecommons.org/licenses/by/4.0/deed.vi`)
  - `CC0-1.0` (Public Domain): **179 ảnh** (`https://creativecommons.org/publicdomain/zero/1.0/deed.vi`)
- **Chống trùng lặp 4 lớp:** Không trùng `source_url`, không trùng `SHA-256`, không trùng tiêu đề và lọc ảnh gần giống thị giác bằng Perceptual dHash (Hamming ≤ 8).

Bộ mô tả kiểm thử tiếng Việt (`data/eval_queries.csv`, gồm 10 truy vấn 1 thuộc tính và 10 truy vấn 2 thuộc tính) phát hành kèm theo giấy phép **CC BY 4.0**, lưu rõ cột `author_group`.
