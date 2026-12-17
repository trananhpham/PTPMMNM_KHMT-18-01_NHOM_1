"""Mở rộng & chuẩn hóa kho dữ liệu lên 500+ ảnh thật hợp pháp từ Wikimedia Commons (chuẩn TASL, chống trùng lặp).

Bảo đảm chất lượng:
1. Chống trùng lặp 4 lớp:
   - Không trùng source_url / SHA-256.
   - Không trùng chuỗi ảnh cùng nhiếp ảnh gia + cùng chủ đề (tối đa 1 ảnh / (author, 3-word stem) và tối đa 2 ảnh / tác giả / chủ đề).
   - Chống ảnh gần giống về mặt thị giác bằng Perceptual dHash (khoảng cách Hamming <= 8).
   - Loại bỏ ảnh scan tài liệu/sổ tay/sơ đồ (notebook, DPLA, diagram, chart, map, logo).
2. Chuẩn hóa tiếng Việt & chống trùng tiêu đề:
   - Mỗi chủ đề có nhiều mẫu tiêu đề tiếng Việt đa dạng (không lặp y hệt một câu cho hàng chục ảnh).
   - Lọc sạch chuỗi kỹ thuật thừa (DPLA, geograph org uk, mã máy ảnh, HTML entities như &amp;).
   - Khử trùng từ khóa trong description_tags và bảo đảm 100% tiêu đề duy nhất trên toàn kho.

Cách dùng:
  python scripts/expand_wikimedia_500.py --phase clean
  python scripts/expand_wikimedia_500.py --phase fetch --target 465 --workers 6
  php database/seed.php --csv=data/metadata_expanded.csv --img-dir=data/expanded_images --skip-reindex
  python scripts/expand_wikimedia_500.py --phase index
"""

from __future__ import annotations

import argparse
from concurrent.futures import ThreadPoolExecutor, as_completed
import csv
from datetime import datetime, timezone
import hashlib
import html
import io
import os
from pathlib import Path
import re
import threading
import time
from typing import Any

from PIL import Image
import requests

API_URL = "https://commons.wikimedia.org/w/api.php"
HEADERS = {
    "User-Agent": "FIT4111-VietnameseImageVault/1.3 (https://github.com/trananhpham/PTPMMNM_KHMT-18-01_NHOM_1; educational-oss-project)"
}
PROJECT_ROOT = Path(__file__).resolve().parents[1]
CORE_CSV = PROJECT_ROOT / "data" / "metadata.csv"
EXPANDED_CSV = PROJECT_ROOT / "data" / "metadata_expanded.csv"
EXPANDED_DIR = PROJECT_ROOT / "data" / "expanded_images"
STORAGE_BASE = PROJECT_ROOT / "php-app" / "public"

CSV_HEADERS = [
    "image_id",
    "filename",
    "collection_slug",
    "collection_name",
    "title",
    "description_tags",
    "author_name",
    "source_url",
    "license_code",
    "license_url",
    "attribution_note",
    "status",
]

LICENSE_URLS = {
    "CC0-1.0": "https://creativecommons.org/publicdomain/zero/1.0/deed.vi",
    "CC-BY-4.0": "https://creativecommons.org/licenses/by/4.0/deed.vi",
    "CC-BY-SA-4.0": "https://creativecommons.org/licenses/by-sa/4.0/deed.vi",
    "CC-BY-NC-4.0": "https://creativecommons.org/licenses/by-nc/4.0/deed.vi",
}

BAD_TITLE_WORDS = (
    "notebook", "dpla", "diagram", "schematic", "chart", "graph", "logo", "icon",
    "coat of arms", "flag of", "map of", "scan", "page ", "manuscript", "ledger",
    "document", "certificate", "stamp", "poster", "flyer", "cover ", "screenshot",
    "painting", "drawing", "illustration", "engraving", "lithograph", "woodcut",
    "caricature", "cartoon", "comic",
)

# 48 chủ đề đa dạng thuộc 8 bộ sưu tập (~10-12 ảnh/chủ đề -> >465 ảnh hoàn toàn khác biệt, cân bằng mọi chủ đề)
# Lưu ý: Tránh trùng 4 cụm benchmark lõi ("phòng máy có bảng trắng", "giá sách thư viện", "bàn gỗ có laptop và cốc cà phê")
TOPICS: list[dict[str, Any]] = [
    # 1. Phòng máy tính và Lớp học
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "chemistry lab",
        "vi_titles": [
            "Phòng thí nghiệm hóa học hiện đại",
            "Góc thực hành hóa học với ống nghiệm",
            "Khu nghiên cứu thí nghiệm khoa học",
            "Bàn thí nghiệm hóa học chuyên dụng",
        ],
        "vi_tags": "phòng thí nghiệm hóa học, ống nghiệm, dụng cụ khoa học, thực hành nghiên cứu",
        "quota": 11,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "university lecture hall",
        "vi_titles": [
            "Giảng đường đại học bậc thang rộng lớn",
            "Phòng giảng đường phục vụ hội thảo sinh viên",
            "Không gian học tập tại giảng đường lớn",
            "Hàng ghế bậc thang trong giảng đường đại học",
        ],
        "vi_tags": "giảng đường đại học, phòng học lớn, ghế ngồi sinh viên, thuyết trình học thuật",
        "quota": 11,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "robotics",
        "vi_titles": [
            "Mô hình robot và thiết bị tự động hóa",
            "Thực hành chế tạo robot trong phòng kỹ thuật",
            "Cánh tay robot và cảm biến điện tử",
            "Thiết bị cơ điện tử và robot nghiên cứu",
        ],
        "vi_tags": "robot kỹ thuật, tự động hóa, mạch điện tử, cảm biến, nghiên cứu công nghệ",
        "quota": 11,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "microscope",
        "vi_titles": [
            "Kính hiển vi quang học trong phòng thí nghiệm",
            "Thiết bị quan sát vi mô ngành sinh học",
            "Dụng cụ kính hiển vi nghiên cứu khoa học",
            "Góc soi mẫu bằng kính hiển vi hiện đại",
        ],
        "vi_tags": "kính hiển vi, thí nghiệm sinh học, quang học, thiết bị nghiên cứu",
        "quota": 11,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "circuit board electronics",
        "vi_titles": [
            "Bảng mạch điện tử và linh kiện vi xử lý",
            "Bo mạch phần cứng trong thực hành kỹ thuật",
            "Mạch in điện tử và vi mạch bán dẫn",
            "Thiết bị lắp ráp mạch điện tử học thuật",
        ],
        "vi_tags": "bảng mạch điện tử, vi mạch, phần cứng, kỹ thuật điện tử, linh kiện",
        "quota": 11,
    },
    # 2. Khuôn viên và Hội trường
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "university campus",
        "vi_titles": [
            "Khuôn viên trường đại học rợp bóng cây xanh",
            "Toàn cảnh sân trường và tòa nhà giảng đường",
            "Góc kiến trúc thanh bình trong khuôn viên đại học",
            "Lối đi rợp bóng mát giữa khuôn viên trường học",
        ],
        "vi_tags": "khuôn viên đại học, sân trường, tòa nhà học thuật, cây xanh bóng mát",
        "quota": 12,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "concert hall auditorium",
        "vi_titles": [
            "Hội trường lớn với khán phòng sang trọng",
            "Sân khấu hội trường phục vụ sự kiện học thuật",
            "Không gian khán phòng hội thảo rộng rãi",
            "Hàng ghế hội trường đón khách mời sự kiện",
        ],
        "vi_tags": "hội trường lớn, sân khấu sự kiện, khán phòng, hội thảo khoa học",
        "quota": 11,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "athletics stadium",
        "vi_titles": [
            "Sân vận động thể thao và đường chạy điền kinh",
            "Khu liên hợp thể thao ngoài trời sinh viên",
            "Sân cỏ xanh và khán đài vận động",
            "Đường chạy thể thao trong khuôn viên rộng mở",
        ],
        "vi_tags": "sân vận động, thể thao sinh viên, đường chạy điền kinh, sân cỏ xanh",
        "quota": 11,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "botanical garden",
        "vi_titles": [
            "Vườn thực vật xanh mát với lối đi uốn lượn",
            "Công viên cây xanh và không gian thư giãn",
            "Khung cảnh vườn hoa và hàng cây nhiệt đới",
            "Lối dạo bộ rợp bóng cây trong vườn thực vật",
        ],
        "vi_tags": "vườn thực vật, công viên cây xanh, lối đi dạo, không gian xanh",
        "quota": 11,
    },
    # 3. Thư viện và Góc học tập
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "reading room library",
        "vi_titles": [
            "Phòng đọc kiến trúc cổ điển tràn ngập ánh sáng",
            "Không gian đọc sách yên tĩnh giàu tri thức",
            "Bàn đọc dài trong phòng đọc học thuật",
            "Kiến trúc mái vòm ấn tượng của phòng đọc",
        ],
        "vi_tags": "phòng đọc sách, kiến trúc cổ điển, bàn học yên tĩnh, không gian tri thức",
        "quota": 12,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "bookshop interior",
        "vi_titles": [
            "Hiệu sách ấm cúng trưng bày đa dạng đầu sách",
            "Không gian cửa hàng sách giàu văn hóa đọc",
            "Quầy trưng bày sách in ngăn nắp tại hiệu sách",
            "Góc chọn sách yên bình trong tiệm sách cũ",
        ],
        "vi_tags": "hiệu sách, cửa hàng sách, sách in, văn hóa đọc, không gian học tập",
        "quota": 12,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "study desk books",
        "vi_titles": [
            "Góc tự học ngăn nắp cùng sách vở và bút viết",
            "Sổ tay ghi chép bài giảng trên bàn học",
            "Không gian nghiên cứu cá nhân yên tĩnh",
            "Tài liệu học tập sắp xếp gọn gàng",
        ],
        "vi_tags": "góc học tập, sổ tay ghi chép, sách vở, tài liệu nghiên cứu",
        "quota": 11,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "fountain pen writing",
        "vi_titles": [
            "Bút mực và trang giấy ghi chép tri thức",
            "Dụng cụ viết tay cổ điển trên bàn làm việc",
            "Cây bút máy tinh xảo kèm sổ tay học thuật",
            "Góc viết lách sáng tạo và ghi chú",
        ],
        "vi_tags": "bút viết, sổ tay, ghi chép, dụng cụ học tập, sáng tạo",
        "quota": 10,
    },
    # 4. Thiên nhiên và Kiến trúc Việt Nam
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Ha Long Bay",
        "vi_titles": [
            "Vịnh Hạ Long kỳ vĩ với hàng nghìn đảo đá vôi",
            "Thuyền du lịch lướt nhẹ trên mặt vịnh Hạ Long",
            "Phong cảnh di sản thiên nhiên Vịnh Hạ Long",
            "Núi đá vôi soi bóng trên làn nước xanh Hạ Long",
        ],
        "vi_tags": "vịnh hạ long, đảo đá vôi, biển xanh quảng ninh, thuyền du lịch, di sản việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Hoi An",
        "vi_titles": [
            "Phố cổ Hội An rực rỡ sắc vàng và mái ngói rêu phong",
            "Góc phố đèn lồng lung linh tại Hội An",
            "Kiến trúc nhà cổ truyền thống bên sông Hoài",
            "Vẻ đẹp di sản văn hóa phố cổ Hội An",
        ],
        "vi_tags": "phố cổ hội an, đèn lồng, nhà cổ tường vàng, quảng nam, kiến trúc việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Hue Vietnam",
        "vi_titles": [
            "Cố đô Huế trầm mặc với kiến trúc cung đình",
            "Di tích lịch sử kinh thành Huế cổ kính",
            "Cảnh sắc thơ mộng bên dòng sông Hương xứ Huế",
            "Chùa cổ và mái ngói lưu ly tại cố đô Huế",
        ],
        "vi_tags": "cố đô huế, kinh thành huế, sông hương, chùa cổ, di sản miền trung",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Sa Pa Vietnam",
        "vi_titles": [
            "Ruộng bậc thang Sa Pa uốn lượn giữa mây núi",
            "Thung lũng Tây Bắc xanh mướt mùa lúa Sa Pa",
            "Phong cảnh núi rừng hùng vĩ vùng cao Sa Pa",
            "Bản làng bình yên nép mình bên ruộng bậc thang",
        ],
        "vi_tags": "ruộng bậc thang sa pa, tây bắc, núi rừng lào cai, thiên nhiên việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Hanoi Vietnam",
        "vi_titles": [
            "Danh thắng và kiến trúc cổ kính thủ đô Hà Nội",
            "Nhịp sống thanh lịch trên góc phố Hà Nội",
            "Di tích văn hóa lâu đời tại trung tâm Hà Nội",
            "Mặt hồ và hàng cây xanh mát giữa lòng Hà Nội",
        ],
        "vi_tags": "hà nội, phố cổ, hồ hoàn kiếm, di tích lịch sử, thủ đô việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Da Nang",
        "vi_titles": [
            "Thành phố biển Đà Nẵng năng động bên sông Hàn",
            "Cầu hiện đại bắc qua dòng sông Hàn Đà Nẵng",
            "Bờ biển cát mịn và núi xanh tại Đà Nẵng",
            "Toàn cảnh đô thị ven biển miền Trung Đà Nẵng",
        ],
        "vi_tags": "đà nẵng, sông hàn, cầu rồng, bãi biển miền trung, đô thị biển",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Ho Chi Minh City",
        "vi_titles": [
            "Kiến trúc đô thị sôi động Thành phố Hồ Chí Minh",
            "Công trình biểu tượng lịch sử giữa lòng Sài Gòn",
            "Đường chân trời hiện đại của Thành phố Hồ Chí Minh",
            "Góc phố rợp bóng cây tại trung tâm Sài Gòn",
        ],
        "vi_tags": "thành phố hồ chí minh, sài gòn, kiến trúc đô thị, nhà thờ đức bà, bưu điện",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Da Lat Vietnam",
        "vi_titles": [
            "Thành phố ngàn hoa Đà Lạt mộng mơ trong sương",
            "Hồ nước phẳng lặng và rừng thông xanh Đà Lạt",
            "Kiến trúc cổ điển giữa cao nguyên Đà Lạt",
            "Phong cảnh cao nguyên Lâm Đồng thơ mộng",
        ],
        "vi_tags": "đà lạt, cao nguyên lâm đồng, rừng thông, hồ xuân hương, cảnh đẹp việt nam",
        "quota": 10,
    },
    # 5. Đời sống và Đồ vật quen thuộc
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "domestic cat",
        "vi_titles": [
            "Chú mèo nhà đáng yêu thư giãn trong nắng ấm",
            "Khoảnh khắc ngộ nghĩnh của chú mèo cưng",
            "Ánh mắt trong veo của chú mèo gần gũi",
            "Chú mèo lông mượt nghỉ ngơi thanh bình",
        ],
        "vi_tags": "con mèo, thú cưng, mèo nhà dễ thương, động vật gần gũi",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "dog outdoor",
        "vi_titles": [
            "Chú chó thân thiện tung tăng trên bãi cỏ xanh",
            "Người bạn bốn chân tinh nghịch ngoài trời",
            "Chú chó vui tươi dạo chơi trong công viên",
            "Khoảnh khắc đáng yêu của chú chó cưng",
        ],
        "vi_tags": "con chó, thú cưng trung thành, công viên cỏ xanh, động vật thân thiện",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "acoustic guitar",
        "vi_titles": [
            "Đàn guitar thùng gỗ mộc mạc đầy nghệ thuật",
            "Nhạc cụ guitar dây đàn cổ điển tinh tế",
            "Chiếc đàn guitar âm vang giai điệu ấm áp",
            "Cận cảnh thân đàn guitar bằng gỗ thủ công",
        ],
        "vi_tags": "đàn guitar, nhạc cụ dây, âm nhạc, đồ vật bằng gỗ nghệ thuật",
        "quota": 11,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "bicycle",
        "vi_titles": [
            "Chiếc xe đạp thanh lịch trên con phố yên bình",
            "Xe đạp dạo phố thân thiện với môi trường",
            "Góc phố nhẹ nhàng cùng chiếc xe đạp cổ điển",
            "Làn đường xe đạp trong nắng sớm đô thị",
        ],
        "vi_tags": "xe đạp, xe cộ, phương tiện xanh, dạo phố, đời sống thường nhật",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "Nelumbo nucifera",
        "vi_titles": [
            "Đóa hoa sen hồng nở rộ trên mặt đầm thanh khiết",
            "Búp sen e ấp giữa tầng lá xanh mát",
            "Vẻ đẹp tinh khôi của hoa sen mùa hạ",
            "Hồ sen rực rỡ sắc hồng dưới nắng ban mai",
        ],
        "vi_tags": "hoa sen hồng, đầm sen, lá sen xanh, hoa đẹp việt nam, thiên nhiên",
        "quota": 11,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "sunflower",
        "vi_titles": [
            "Bông hoa hướng dương vàng rực đón ánh mặt trời",
            "Cánh đồng hoa hướng dương khoe sắc rạng ngời",
            "Cận cảnh nhụy và cánh hoa hướng dương tươi tắn",
            "Sắc vàng ấm áp của vườn hoa hướng dương",
        ],
        "vi_tags": "hoa hướng dương, hoa vàng, ánh nắng, cánh đồng hoa, thiên nhiên rực rỡ",
        "quota": 11,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "wristwatch clock",
        "vi_titles": [
            "Chiếc đồng hồ cơ khí tinh xảo đo thời gian",
            "Mặt đồng hồ cổ điển với kim chỉ sắc nét",
            "Phụ kiện đồng hồ đeo tay lịch lãm",
            "Nghệ thuật chế tác đồng hồ truyền thống",
        ],
        "vi_tags": "đồng hồ, đồ vật quen thuộc, phụ kiện thời gian, cơ khí tinh xảo",
        "quota": 10,
    },
    # 6. Ẩm thực Việt Nam và Đồ uống (Bổ sung mạnh cho đủ ~55 ảnh phong phú!)
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "Pho Vietnamese",
        "vi_titles": [
            "Tô phở Việt Nam nghi ngút khói kèm rau thơm",
            "Hương vị phở truyền thống đậm đà nước dùng",
            "Bát phở nóng hổi với bánh phở mềm mịn",
            "Món phở đặc sản nổi tiếng của ẩm thực Việt",
        ],
        "vi_tags": "phở việt nam, bát phở, ẩm thực truyền thống, món ăn ngon, rau thơm",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "Banh mi",
        "vi_titles": [
            "Ổ bánh mì Việt Nam vỏ giòn rụm đầy nhân",
            "Bánh mì đường phố hấp dẫn kèm đồ chua rau mùi",
            "Món bánh mì kẹp đặc trưng hương vị Việt",
            "Bữa sáng quen thuộc với ổ bánh mì nóng giòn",
        ],
        "vi_tags": "bánh mì việt nam, ẩm thực đường phố, đồ ăn ngon, bánh mì kẹp",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "Vietnamese food",
        "vi_titles": [
            "Món ngon truyền thống tinh tế của ẩm thực Việt Nam",
            "Mâm cơm và đặc sản đậm đà bản sắc Việt",
            "Gỏi cuốn tươi ngon kèm nước chấm đậm vị",
            "Hương sắc hấp dẫn của món ăn đường phố Việt",
        ],
        "vi_tags": "ẩm thực việt nam, gỏi cuốn, bún chả, nem rán, món ăn truyền thống",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "coffee cup latte",
        "vi_titles": [
            "Tách cà phê thơm lừng cho buổi sáng tỉnh táo",
            "Ly cà phê sữa đá đậm đà hương vị rang xay",
            "Nghệ thuật pha chế cà phê tại quán ấm cúng",
            "Thức uống cà phê nóng hổi đầy năng lượng",
        ],
        "vi_tags": "cà phê, đồ uống buổi sáng, tách cà phê nóng, cà phê sữa, quán cà phê",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "tropical fruit",
        "vi_titles": [
            "Trái cây nhiệt đới tươi ngon rực rỡ sắc màu",
            "Quầy hoa quả chín mọng tại chợ địa phương",
            "Thanh long, xoài và trái cây đặc sản miền nhiệt đới",
            "Hương vị ngọt lành của hoa quả tươi sạch",
        ],
        "vi_tags": "trái cây nhiệt đới, hoa quả tươi, thanh long, xoài chín, ẩm thực tươi ngon",
        "quota": 11,
    },
    # 7. Động vật và Thiên nhiên hoang dã
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "Alcedo atthis",
        "vi_titles": [
            "Chim bói cá rực rỡ sắc xanh đậu trên cành",
            "Khoảnh khắc săn mồi tuyệt đẹp của chim hoang dã",
            "Chú chim nhỏ lông óng ánh giữa thiên nhiên",
            "Vẻ đẹp sinh động của loài chim bói cá tự nhiên",
        ],
        "vi_tags": "chim bói cá, chim hoang dã, động vật tự nhiên, thiên nhiên sinh động",
        "quota": 11,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "butterfly",
        "vi_titles": [
            "Cánh bướm sặc sỡ đậu nhẹ trên nhụy hoa",
            "Vẻ đẹp mong manh của loài bướm giữa khu vườn",
            "Ảnh cận cảnh đôi cánh bướm giàu họa tiết",
            "Chú bướm thiên nhiên tìm mật dưới nắng sớm",
        ],
        "vi_tags": "con bướm, cánh bướm màu sắc, hoa lá tự nhiên, côn trùng thiên nhiên",
        "quota": 11,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "waterfall",
        "vi_titles": [
            "Thác nước trắng xóa đổ xuống giữa rừng xanh",
            "Dòng thác hùng vĩ chảy qua vách đá rêu phong",
            "Khung cảnh suối thác trong lành giữa núi rừng",
            "Vẻ đẹp hoang sơ của ngọn thác thiên nhiên",
        ],
        "vi_tags": "thác nước, rừng xanh, suối đá, phong cảnh thiên nhiên hùng vĩ",
        "quota": 11,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "ocean sunset",
        "vi_titles": [
            "Hoàng hôn rực rỡ nhuộm vàng mặt biển bao la",
            "Ánh chiều tà lãng mạn trên bãi biển sóng vỗ",
            "Chân trời cam đỏ khi mặt trời lặn xuống đại dương",
            "Khoảnh khắc bình yên của biển lúc hoàng hôn",
        ],
        "vi_tags": "hoàng hôn trên biển, bãi biển, bầu trời chiều, sóng đại dương, phong cảnh",
        "quota": 11,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "elephant wildlife",
        "vi_titles": [
            "Đàn voi hoang dã sải bước giữa thảo nguyên",
            "Chú voi hiền hòa trong môi trường tự nhiên",
            "Khoảnh khắc động vật hoang dã quý giá",
            "Vẻ oai phong của loài voi giữa thiên nhiên",
        ],
        "vi_tags": "con voi, động vật hoang dã, thiên nhiên bảo tồn, thảo nguyên",
        "quota": 10,
    },
    # 8. Công nghệ, Giao thông và Đô thị (Bổ sung xe ô tô, xe máy, xe buýt để tìm 'xe' cực phong phú!)
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "electric car",
        "vi_titles": [
            "Xe ô tô hiện đại lăn bánh trên đường phố",
            "Mẫu xe điện thân thiện môi trường đô thị",
            "Chiếc xe ô tô thiết kế khí động học sắc nét",
            "Phương tiện xe hơi công nghệ cao thế hệ mới",
        ],
        "vi_tags": "xe ô tô, xe điện, xe hơi, giao thông hiện đại, phương tiện đô thị",
        "quota": 12,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "city bus",
        "vi_titles": [
            "Xe buýt công cộng phục vụ giao thông đô thị",
            "Tuyến xe buýt hiện đại di chuyển trên đại lộ",
            "Phương tiện xe khách công cộng tiện lợi",
            "Xe buýt dừng đón hành khách tại trạm phố",
        ],
        "vi_tags": "xe buýt, xe công cộng, giao thông thành phố, phương tiện vận tải",
        "quota": 11,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "motorcycle street",
        "vi_titles": [
            "Xe máy lưu thông năng động trên tuyến phố",
            "Chiếc xe mô tô phong cách cá tính trên đường",
            "Phương tiện xe hai bánh quen thuộc nơi đô thị",
            "Xe máy cổ điển đậu bên góc phố thanh bình",
        ],
        "vi_tags": "xe máy, xe mô tô, xe hai bánh, giao thông đường phố, phương tiện",
        "quota": 11,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "passenger train",
        "vi_titles": [
            "Đoàn tàu hỏa tăng tốc trên tuyến đường sắt",
            "Tàu chở khách hiện đại dừng tại nhà ga lớn",
            "Hệ thống vận tải đường sắt nối liền đô thị",
            "Đầu máy tàu hỏa uốn lượn qua cung đường đẹp",
        ],
        "vi_tags": "tàu hỏa, đường sắt, nhà ga, giao thông vận tải hành khách",
        "quota": 11,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "airliner airport",
        "vi_titles": [
            "Máy bay thương mại chuẩn bị cất cánh tại sân bay",
            "Tàu bay dân dụng trên đường băng quốc tế",
            "Khoảnh khắc máy bay sải cánh giữa bầu trời xanh",
            "Hoạt động hàng không nhộn nhịp tại phi trường",
        ],
        "vi_tags": "máy bay, sân bay hàng không, đường băng, giao thông vận tải",
        "quota": 11,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "suspension bridge",
        "vi_titles": [
            "Cầu dây văng hiện đại vươn mình qua mặt nước",
            "Kiến trúc cầu treo ấn tượng nối liền đôi bờ",
            "Cây cầu đô thị lung linh ánh đèn khi đêm xuống",
            "Công trình cầu giao thông biểu tượng thành phố",
        ],
        "vi_tags": "cầu dây văng, cầu treo, kiến trúc đô thị, giao thông, thành phố về đêm",
        "quota": 11,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "server room",
        "vi_titles": [
            "Hệ thống tủ máy chủ trong trung tâm dữ liệu",
            "Hạ tầng cáp mạng và máy chủ điện toán đám mây",
            "Phòng vận hành máy chủ công nghệ thông tin",
            "Cụm máy chủ hiệu năng cao phục vụ xử lý dữ liệu",
        ],
        "vi_tags": "máy chủ server, trung tâm dữ liệu, cáp mạng, công nghệ thông tin, đám mây",
        "quota": 10,
    },
    # === BỔ SUNG 42 CHỦ ĐỀ MỞ RỘNG BAO QUÁT LÊN 1.000 ẢNH PHONG PHÚ ===
    # 1. Phòng máy tính và Lớp học (+5)
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "telescope observatory",
        "vi_titles": [
            "Kính thiên văn trong đài quan sát khoa học",
            "Thiết bị thiên văn học nghiên cứu vũ trụ",
            "Đài thiên văn đại học và ống kính quan sát",
            "Kính viễn vọng nghiên cứu bầu trời đêm",
        ],
        "vi_tags": "kính thiên văn, đài quan sát, thiên văn học, khoa học vũ trụ, nghiên cứu",
        "quota": 12,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "3d printer",
        "vi_titles": [
            "Máy in 3D tạo mẫu sản phẩm trong phòng lab",
            "Công nghệ in 3D chế tạo linh kiện kỹ thuật",
            "Thiết bị in 3D hiện đại tại xưởng thực hành",
            "Quá trình in 3D mô hình cơ khí chính xác",
        ],
        "vi_tags": "máy in 3d, tạo mẫu nhanh, kỹ thuật chế tạo, xưởng sáng tạo, công nghệ",
        "quota": 12,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "physics laboratory",
        "vi_titles": [
            "Phòng thí nghiệm vật lý và thiết bị đo đạc",
            "Thực hành thí nghiệm quang học và điện từ",
            "Dụng cụ thí nghiệm vật lý ứng dụng đại học",
            "Hệ thống máy đo chuyên dụng trong phòng vật lý",
        ],
        "vi_tags": "phòng thí nghiệm vật lý, thiết bị đo, quang học, thực hành khoa học",
        "quota": 12,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "graduation ceremony university",
        "vi_titles": [
            "Lễ tốt nghiệp trao bằng cử nhân đại học",
            "Tân cử nhân trong ngày lễ tốt nghiệp trang trọng",
            "Khoảnh khắc tốt nghiệp tại sân trường đại học",
            "Sinh viên mặc lễ phục tốt nghiệp rạng rỡ",
        ],
        "vi_tags": "lễ tốt nghiệp, tân cử nhân, áo cử nhân, đại học, sự kiện học đường",
        "quota": 12,
    },
    {
        "slug": "phong-may-va-lop-hoc",
        "col_name": "Phòng máy tính và Lớp học",
        "query": "architecture model studio",
        "vi_titles": [
            "Mô hình kiến trúc trong xưởng thiết kế",
            "Không gian thực hành đồ án kiến trúc sinh viên",
            "Sa bàn mô hình công trình kiến trúc hiện đại",
            "Xưởng sáng tạo và thiết kế mô hình xây dựng",
        ],
        "vi_tags": "mô hình kiến trúc, xưởng thiết kế, đồ án sinh viên, xây dựng, sáng tạo",
        "quota": 12,
    },
    # 2. Khuôn viên và Hội trường (+6)
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "football soccer stadium",
        "vi_titles": [
            "Sân vận động bóng đá cỏ xanh và khán đài lớn",
            "Toàn cảnh sân bóng đá thi đấu thể thao",
            "Mặt cỏ sân vận động dưới ánh đèn thể thao",
            "Khán đài và sân cỏ bóng đá quy mô lớn",
        ],
        "vi_tags": "sân vận động, bóng đá, cỏ xanh, khán đài, thể thao ngoài trời",
        "quota": 12,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "basketball court",
        "vi_titles": [
            "Sân bóng rổ thể thao năng động",
            "Khu thi đấu bóng rổ với bảng rổ tiêu chuẩn",
            "Nhà thi đấu bóng rổ sinh viên rộng rãi",
            "Sân tập bóng rổ ngoài trời thoáng mát",
        ],
        "vi_tags": "sân bóng rổ, thể thao, bảng rổ, nhà thi đấu, hoạt động sinh viên",
        "quota": 12,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "swimming pool sport",
        "vi_titles": [
            "Bể bơi thể thao làn nước xanh trong",
            "Hồ bơi thi đấu tiêu chuẩn nhiều làn bơi",
            "Khu thể thao dưới nước và bể bơi hiện đại",
            "Đường đua làn bơi tại trung tâm thể thao",
        ],
        "vi_tags": "bể bơi, hồ bơi thể thao, làn bơi, nước xanh, rèn luyện thể chất",
        "quota": 12,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "public park fountain",
        "vi_titles": [
            "Đài phun nước giữa công viên xanh mát",
            "Cảnh quan công viên đô thị và hồ phun nước",
            "Góc thư giãn bên đài phun nước công cộng",
            "Không gian mở công viên nhiều cây xanh",
        ],
        "vi_tags": "công viên, đài phun nước, cây xanh, cảnh quan, không gian công cộng",
        "quota": 12,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "museum exhibition hall",
        "vi_titles": [
            "Sảnh triển lãm nghệ thuật trong bảo tàng",
            "Không gian trưng bày văn hóa tại bảo tàng lớn",
            "Kiến trúc phòng triển lãm ánh sáng tự nhiên",
            "Hành lang trưng bày hiện vật lịch sử bảo tàng",
        ],
        "vi_tags": "bảo tàng, phòng triển lãm, kiến trúc văn hóa, trưng bày, nghệ thuật",
        "quota": 12,
    },
    {
        "slug": "khuon-vien-va-hoi-truong",
        "col_name": "Khuôn viên và Hội trường",
        "query": "greenhouse conservatory",
        "vi_titles": [
            "Nhà kính thực vật học với vòm kính rộng lớn",
            "Không gian vườn nhà kính trồng cây nhiệt đới",
            "Kiến trúc nhà kính nghiên cứu sinh thái thực vật",
            "Bên trong nhà kính xanh mát tràn ngập ánh sáng",
        ],
        "vi_tags": "nhà kính thực vật, vườn bách thảo, cây nhiệt đới, kiến trúc kính, sinh học",
        "quota": 12,
    },
    # 3. Thư viện và Góc học tập (+5)
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "painting easel art studio",
        "vi_titles": [
            "Xưởng vẽ mỹ thuật với giá vẽ và màu sắc",
            "Góc sáng tác hội họa đầy cảm hứng nghệ thuật",
            "Không gian phòng vẽ tranh và dụng cụ mỹ thuật",
            "Giá vẽ gỗ và bảng màu trong studio nghệ thuật",
        ],
        "vi_tags": "xưởng vẽ, giá vẽ, hội họa, mỹ thuật, cọ vẽ, sáng tác nghệ thuật",
        "quota": 12,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "terrestrial globe desk",
        "vi_titles": [
            "Quả địa cầu học tập đặt trên bàn nghiên cứu",
            "Mô hình quả địa cầu địa lý cổ điển",
            "Góc nghiên cứu địa lý với quả địa cầu tinh xảo",
            "Quả địa cầu phục vụ giảng dạy và tra cứu bản đồ",
        ],
        "vi_tags": "quả địa cầu, địa lý, bản đồ thế giới, dụng cụ học tập, nghiên cứu",
        "quota": 12,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "grand piano concert",
        "vi_titles": [
            "Đàn đại dương cầm piano trong phòng hòa nhạc",
            "Cây đàn piano cổ điển trên sân khấu biểu diễn",
            "Không gian âm nhạc với đàn grand piano sang trọng",
            "Phím đàn piano đen trắng trong phòng tập nhạc",
        ],
        "vi_tags": "đàn piano, dương cầm, phòng âm nhạc, nhạc cụ cổ điển, biểu diễn",
        "quota": 12,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "wooden chess board",
        "vi_titles": [
            "Bàn cờ vua bằng gỗ tinh tế cho trí tuệ",
            "Các quân cờ vua gỗ bày trận trên bàn cờ",
            "Trò chơi cờ vua rèn luyện tư duy chiến lược",
            "Cận cảnh bàn cờ vua cổ điển trong phòng sinh hoạt",
        ],
        "vi_tags": "cờ vua, bàn cờ gỗ, quân cờ, trò chơi trí tuệ, tư duy chiến thuật",
        "quota": 12,
    },
    {
        "slug": "thu-vien-va-goc-hoc-tap",
        "col_name": "Thư viện và Góc học tập",
        "query": "historic library hall",
        "vi_titles": [
            "Đại sảnh thư viện cổ kính nhiều tầng sách",
            "Kiến trúc mái vòm trang nghiêm của thư viện lớn",
            "Không gian lưu trữ tri thức tại thư viện lịch sử",
            "Phòng tra cứu sách cổ với nội thất gỗ ấm áp",
        ],
        "vi_tags": "thư viện cổ, đại sảnh thư viện, kiến trúc lịch sử, kho sách, học thuật",
        "quota": 12,
    },
    # 4. Thiên nhiên và Kiến trúc Việt Nam (+6)
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Ninh Binh Vietnam",
        "vi_titles": [
            "Phong cảnh Tràng An Tam Cốc Ninh Bình sơn thủy hữu tình",
            "Núi đá vôi và dòng sông xanh ngọc tại Ninh Bình",
            "Thuyền nan xuôi dòng giữa thung lũng núi đá Ninh Bình",
            "Cảnh sắc thiên nhiên hùng vĩ cố đô Hoa Lư Ninh Bình",
        ],
        "vi_tags": "ninh bình, tràng an, tam cốc, núi đá vôi, sông nước, việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Phu Quoc Vietnam",
        "vi_titles": [
            "Bãi biển trong xanh và cát mịn đảo ngọc Phú Quốc",
            "Hoàng hôn rực rỡ trên vùng biển đảo Phú Quốc",
            "Hàng dừa nghiêng bóng bên bờ biển Phú Quốc",
            "Cảnh biển nhiệt đới yên bình tại đảo Phú Quốc",
        ],
        "vi_tags": "phú quốc, đảo ngọc, bãi biển, cát trắng, hàng dừa, du lịch việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Nha Trang Vietnam",
        "vi_titles": [
            "Vịnh biển Nha Trang nước xanh biếc nắng vàng",
            "Toàn cảnh thành phố biển Nha Trang nhìn từ trên cao",
            "Bờ biển cong mềm mại và đảo xanh tại Nha Trang",
            "Du lịch biển đảo rực rỡ tại vịnh Nha Trang",
        ],
        "vi_tags": "nha trang, vịnh biển, thành phố biển, nước xanh, du lịch việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Mekong Delta Vietnam",
        "vi_titles": [
            "Chợ nổi và sông nước miền Tây đồng bằng sông Cửu Long",
            "Kênh rạch xanh mát rợp bóng dừa nước miền Tây",
            "Đời sống thuyền bè nhộn nhịp trên sông Mê Kông",
            "Cảnh quan miệt vườn yên bình vùng sông nước Nam Bộ",
        ],
        "vi_tags": "miền tây, đồng bằng sông cửu long, chợ nổi, sông nước, thuyền bè, việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "Phong Nha Vietnam",
        "vi_titles": [
            "Hang động thạch nhũ kỳ vĩ tại Phong Nha Kẻ Bàng",
            "Thiên nhiên núi rừng và sông Son Quảng Bình",
            "Vòm hang đá vôi tráng lệ di sản Phong Nha",
            "Khám phá vẻ đẹp hoang sơ vườn quốc gia Phong Nha",
        ],
        "vi_tags": "phong nha, hang động, thạch nhũ, quảng bình, di sản thiên nhiên, việt nam",
        "quota": 12,
    },
    {
        "slug": "thien-nhien-va-kien-truc-viet-nam",
        "col_name": "Thiên nhiên và Kiến trúc Việt Nam",
        "query": "pagoda temple Vietnam",
        "vi_titles": [
            "Ngôi chùa cổ mái ngói cong truyền thống Việt Nam",
            "Kiến trúc tâm linh thanh tịnh tại ngôi chùa Việt",
            "Tháp chùa cổ kính giữa khuôn viên cây xanh yên bình",
            "Nét chạm khắc tinh xảo trên mái chùa Việt Nam",
        ],
        "vi_tags": "chùa cổ, kiến trúc tâm linh, mái ngói cong, tháp chùa, văn hóa việt nam",
        "quota": 12,
    },
    # 5. Đời sống và Đồ vật quen thuộc (+5)
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "vintage film camera",
        "vi_titles": [
            "Chiếc máy ảnh cơ chụp phim cổ điển tinh xảo",
            "Ống kính và thân máy ảnh nhiếp ảnh cổ điển",
            "Máy ảnh phim retro dành cho người yêu nhiếp ảnh",
            "Cận cảnh chi tiết cơ khí chiếc máy ảnh cổ",
        ],
        "vi_tags": "máy ảnh cổ, máy ảnh phim, ống kính, nhiếp ảnh, đồ vật cổ điển",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "handmade ceramic pottery",
        "vi_titles": [
            "Bình gốm sứ thủ công mỹ nghệ tinh tế",
            "Nghệ thuật tạo hình gốm sứ trên bàn xoay thủ công",
            "Bộ đồ gốm men truyền thống đậm nét văn hóa",
            "Sản phẩm gốm sứ nghệ thuật trưng bày đẹp mắt",
        ],
        "vi_tags": "gốm sứ, đồ gốm thủ công, làng nghề, mỹ nghệ, bình gốm",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "violin musical instrument",
        "vi_titles": [
            "Cây đàn violin gỗ bóng mượt kèm vĩ kéo",
            "Nhạc cụ đàn vĩ cầm cổ điển chế tác tinh xảo",
            "Cận cảnh thân đàn violin và dây đàn âm nhạc",
            "Đàn vĩ cầm dành cho biểu diễn hòa tấu thính phòng",
        ],
        "vi_tags": "đàn violin, vĩ cầm, nhạc cụ dây, âm nhạc cổ điển, gỗ thủ công",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "cherry blossom sakura",
        "vi_titles": [
            "Hoa anh đào nở rộ sắc hồng dịu dàng mùa xuân",
            "Cành hoa anh đào khoe sắc dưới nắng xuân trong trẻo",
            "Con đường rợp bóng hoa anh đào nở rực rỡ",
            "Cận cảnh chùm hoa anh đào mỏng manh tuyệt đẹp",
        ],
        "vi_tags": "hoa anh đào, sakura, hoa mùa xuân, màu hồng, thiên nhiên lãng mạn",
        "quota": 12,
    },
    {
        "slug": "doi-song-va-do-vat",
        "col_name": "Đời sống và Đồ vật quen thuộc",
        "query": "orchid flower bloom",
        "vi_titles": [
            "Cành hoa lan nở rực rỡ đầy thanh lịch",
            "Vẻ đẹp kiêu sa của bông hoa lan nhiệt đới",
            "Cận cảnh cánh hoa lan tươi thắm trong vườn",
            "Chậu hoa lan trang trí mang sắc màu tự nhiên",
        ],
        "vi_tags": "hoa lan, phong lan, bông hoa đẹp, thực vật cảnh, sắc màu tự nhiên",
        "quota": 12,
    },
    # 6. Ẩm thực Việt Nam và Đồ uống (+5)
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "Vietnamese spring rolls",
        "vi_titles": [
            "Đĩa gỏi cuốn tôm thịt tươi ngon kèm nước chấm",
            "Món nem cuốn truyền thống đậm đà hương vị Việt",
            "Gỏi cuốn rau sống thanh mát đặc trưng ẩm thực Việt",
            "Chả giò nem rán giòn rụm hấp dẫn bữa ăn",
        ],
        "vi_tags": "gỏi cuốn, nem rán, chả giò, ẩm thực việt nam, món ăn truyền thống",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "green tea teapot cup",
        "vi_titles": [
            "Ấm trà gốm và tách trà xanh thanh tao",
            "Thưởng thức trà nóng trong không gian tĩnh lặng",
            "Bộ ấm chén pha trà truyền thống thơm ngát",
            "Chén trà xanh đậm hương vị văn hóa Á Đông",
        ],
        "vi_tags": "trà xanh, ấm trà, chén trà, trà đạo, đồ uống truyền thống",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "artisan bakery bread pastry",
        "vi_titles": [
            "Những ổ bánh mì và bánh ngọt nướng vàng thơm phức",
            "Quầy bánh nướng thủ công hấp dẫn buổi sáng",
            "Bánh sừng bò và bánh mì giòn tan mới ra lò",
            "Hương vị thơm ngon từ tiệm bánh ngọt hiện đại",
        ],
        "vi_tags": "bánh nướng, bánh ngọt, bánh mì thủ công, tiệm bánh, bữa sáng",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "iced coffee glass",
        "vi_titles": [
            "Ly cà phê đá mát lạnh cho ngày làm việc tỉnh táo",
            "Cà phê sữa đá thơm béo phong cách quán cà phê",
            "Cốc cà phê pha lạnh đặt trên bàn gỗ sáng sớm",
            "Thức uống cà phê đá giải nhiệt đầy năng lượng",
        ],
        "vi_tags": "cà phê đá, cà phê sữa đá, ly cà phê, đồ uống giải khát, quán cà phê",
        "quota": 12,
    },
    {
        "slug": "am-thuc-viet-nam-va-do-uong",
        "col_name": "Ẩm thực Việt Nam và Đồ uống",
        "query": "Asian street food market",
        "vi_titles": [
            "Khu chợ ẩm thực đường phố nhộn nhịp sắc màu",
            "Gian hàng món ăn đường phố châu Á hấp dẫn thực khách",
            "Không khí tấp nập tại phố ẩm thực về đêm",
            "Đa dạng món ăn đặc sản tại chợ đêm địa phương",
        ],
        "vi_tags": "ẩm thực đường phố, chợ đêm, quán ăn, đặc sản địa phương, văn hóa ẩm thực",
        "quota": 12,
    },
    # 7. Động vật và Thiên nhiên hoang dã (+5)
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "sea turtle underwater",
        "vi_titles": [
            "Chú rùa biển bơi thong dong dưới làn nước trong xanh",
            "Rùa biển hoang dã giữa đại dương bao la",
            "Sinh vật biển rùa xanh lặn gần rạn san hô",
            "Khoảnh khắc tuyệt đẹp của rùa biển dưới lòng đại dương",
        ],
        "vi_tags": "rùa biển, đại dương, động vật biển, lặn biển, thiên nhiên hoang dã",
        "quota": 12,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "giant panda",
        "vi_titles": [
            "Chú gấu trúc đáng yêu đang thưởng thức lá tre",
            "Gấu trúc khổng lồ với bộ lông đen trắng đặc trưng",
            "Khoảnh khắc ngộ nghĩnh của gấu trúc trong khu bảo tồn",
            "Động vật quý hiếm gấu trúc giữa rừng trúc xanh",
        ],
        "vi_tags": "gấu trúc, động vật quý hiếm, bảo tồn thiên nhiên, dễ thương, hoang dã",
        "quota": 12,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "horse pasture meadow",
        "vi_titles": [
            "Đàn ngựa thong dong gặm cỏ trên thảo nguyên xanh",
            "Chú ngựa khỏe khoắn tung vó giữa đồng cỏ rộng lớn",
            "Cảnh đồng quê thanh bình với những chú ngựa tự do",
            "Vẻ đẹp mạnh mẽ của loài ngựa ngoài thiên nhiên",
        ],
        "vi_tags": "con ngựa, đàn ngựa, thảo nguyên, đồng cỏ xanh, động vật",
        "quota": 12,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "owl bird wildlife",
        "vi_titles": [
            "Chú chim cú mèo với đôi mắt tròn sắc sảo trên cành cây",
            "Chim cú hoang dã ngụy trang giữa tán rừng tự nhiên",
            "Cận cảnh bộ lông tinh tế của loài cú mèo săn mồi",
            "Khoảnh khắc tĩnh lặng của chim cú trong tự nhiên",
        ],
        "vi_tags": "chim cú, cú mèo, chim hoang dã, rừng tự nhiên, động vật",
        "quota": 12,
    },
    {
        "slug": "dong-vat-va-thien-nhien-hoang-da",
        "col_name": "Động vật và Thiên nhiên hoang dã",
        "query": "coral reef fish underwater",
        "vi_titles": [
            "Rạn san hô rực rỡ sắc màu và đàn cá nhiệt đới",
            "Thế giới sinh vật biển đa dạng dưới lòng đại dương",
            "Đàn cá nhiều màu sắc bơi lượn quanh rạn san hô",
            "Hệ sinh thái san hô tự nhiên trong làn nước biếc",
        ],
        "vi_tags": "rạn san hô, cá biển, sinh vật đại dương, thiên nhiên dưới nước, lặn biển",
        "quota": 12,
    },
    # 8. Công nghệ, Giao thông và Đô thị (+5)
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "wind turbine renewable energy",
        "vi_titles": [
            "Cánh đồng tuabin điện gió năng lượng sạch trên đồi",
            "Trụ quạt điện gió khổng lồ quay dưới bầu trời xanh",
            "Công nghệ năng lượng tái tạo từ sức gió hiện đại",
            "Hệ thống điện gió thân thiện môi trường ven biển",
        ],
        "vi_tags": "điện gió, tuabin gió, năng lượng tái tạo, năng lượng sạch, môi trường",
        "quota": 12,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "solar panels power plant",
        "vi_titles": [
            "Cánh đồng pin năng lượng mặt trời quy mô lớn",
            "Hệ thống tấm pin quang điện thu năng lượng xanh",
            "Nhà máy điện mặt trời hiện đại dưới nắng rực rỡ",
            "Giải pháp công nghệ năng lượng mặt trời bền vững",
        ],
        "vi_tags": "điện mặt trời, tấm pin mặt trời, quang điện, năng lượng xanh, công nghệ",
        "quota": 12,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "lighthouse sea coast",
        "vi_titles": [
            "Ngọn hải đăng sừng sững trên mỏm đá ven biển",
            "Tháp hải đăng dẫn đường tàu thuyền giữa sóng biển",
            "Cảnh biển thơ mộng bên ngọn hải đăng cổ kính",
            "Kiến trúc hải đăng nổi bật giữa trời biển bao la",
        ],
        "vi_tags": "ngọn hải đăng, bờ biển, kiến trúc hàng hải, đại dương, cảnh đẹp",
        "quota": 12,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "sailboat harbor marina",
        "vi_titles": [
            "Thuyền buồm trắng căng gió trên mặt biển xanh",
            "Bến du thuyền và những con thuyền buồm neo đậu",
            "Cảnh cảng biển yên bình với hàng cột buồm vươn cao",
            "Hành trình ra khơi của thuyền buồm dưới nắng chiều",
        ],
        "vi_tags": "thuyền buồm, bến cảng, du thuyền, mặt biển, giao thông đường thủy",
        "quota": 12,
    },
    {
        "slug": "cong-nghe-giao-thong-va-do-thi",
        "col_name": "Công nghệ, Giao thông và Đô thị",
        "query": "city tram streetcar",
        "vi_titles": [
            "Tàu điện mặt đất hiện đại di chuyển qua trung tâm phố",
            "Hệ thống xe điện đô thị giao thông công cộng văn minh",
            "Đoàn tàu tram lướt êm trên đường ray thành phố",
            "Phương tiện giao thông xanh tàu điện giữa phố cổ",
        ],
        "vi_tags": "tàu điện, xe điện đô thị, tram, giao thông công cộng, thành phố",
        "quota": 12,
    },
]


def strip_html(raw: str | None) -> str:
    if not raw:
        return ""
    text = html.unescape(raw)
    text = re.sub(r"<[^>]+>", " ", text)
    text = re.sub(r"\s+", " ", text).strip()
    return text


def normalize_open_license(short_name: str) -> str | None:
    s = short_name.strip().upper()
    if not s:
        return None
    if any(bad in s for bad in ("COPYRIGHT", "FAIR USE", "ALL RIGHTS", "RESTRICTED", "NON-FREE")):
        return None
    if "CC0" in s or "PUBLIC DOMAIN" in s or s == "PD" or s.startswith("PD-"):
        return "CC0-1.0"
    if "BY-NC" in s:
        return "CC-BY-NC-4.0"
    if "BY-SA" in s:
        return "CC-BY-SA-4.0"
    if "CC BY" in s or "CC-BY" in s:
        return "CC-BY-4.0"
    return None


def is_bad_file_title(file_title: str) -> bool:
    low = file_title.lower().replace("_", " ")
    return any(w in low for w in BAD_TITLE_WORDS)


def clean_file_hint(file_title: str) -> str:
    """Trích cụm mô tả ngắn gọn, sạch từ tên file Wikimedia (loại bỏ mã máy ảnh, DPLA, geograph...)."""
    name = html.unescape(file_title)
    name = re.sub(r"^File:", "", name, flags=re.IGNORECASE)
    name = re.sub(r"\.[a-zA-Z0-9]{2,5}$", "", name)
    name = name.replace("_", " ").replace("-", " ")
    # Loại bỏ các chuỗi rác phổ biến của kho lưu trữ & máy ảnh
    noise_patterns = [
        r"\bgeograph\s+org\s+uk\b",
        r"\bgeograph\b",
        r"\bdpla\b",
        r"\bmim\s+phx\b",
        r"\bcropped\b",
        r"\b(IMG|DSC|DSCF|PXL|SAM|DJI|GOPR|WP|WA|DZ|CIMG|PICT|HPIM)\s*\d*\b",
        r"\b\d{4,}\b",
        r"\b(19|20)\d{2}\b",
        r"\bca\b",
    ]
    for pat in noise_patterns:
        name = re.sub(pat, " ", name, flags=re.IGNORECASE)
    name = re.sub(r"[^0-9A-Za-zÀ-ỹ\s]", " ", name)
    name = re.sub(r"\s+", " ", name).strip()
    # Bỏ các ký tự đơn lẻ vô nghĩa ở cuối (vd "1a", "2", "E")
    tokens = name.split()
    while tokens and (len(tokens[-1]) <= 1 or re.fullmatch(r"\d+[a-zA-Z]?", tokens[-1])):
        tokens.pop()
    while tokens and (len(tokens[0]) <= 1 or re.fullmatch(r"\d+[a-zA-Z]?", tokens[0])):
        tokens.pop(0)
    name = " ".join(tokens)
    if len(name) > 42:
        name = name[:42].rsplit(" ", 1)[0].strip()
    if len(name) < 4:
        return ""
    return name


def title_stem(raw: str) -> str:
    """Rút gọn 3 từ chữ cái đầu tiên để phát hiện chuỗi ảnh chụp liên tiếp cùng 1 địa điểm/tài liệu."""
    words = re.findall(r"[a-zA-ZÀ-ỹ]{2,}", raw.lower())
    return " ".join(words[:3])


def compute_dhash(img_bytes: bytes) -> int:
    with Image.open(io.BytesIO(img_bytes)) as im:
        g = im.convert("L").resize((9, 8), Image.Resampling.LANCZOS)
        px = list(g.get_flattened_data()) if hasattr(g, "get_flattened_data") else list(g.getdata())
        bits = 0
        for r in range(8):
            row_off = r * 9
            for c in range(8):
                bits = (bits << 1) | (1 if px[row_off + c] > px[row_off + c + 1] else 0)
        return bits


def is_near_duplicate_dhash(h: int, existing_hashes: list[int], threshold: int = 8) -> bool:
    for eh in existing_hashes:
        if (h ^ eh).bit_count() <= threshold:
            return True
    return False


def dedupe_tags(raw_tags: str) -> str:
    parts = [p.strip() for p in re.split(r"[,;]+", raw_tags) if p.strip()]
    seen: set[str] = set()
    clean: list[str] = []
    for p in parts:
        key = p.lower()
        if key not in seen:
            seen.add(key)
            clean.append(p)
    return ", ".join(clean)


def build_unique_title(
    topic_titles: list[str],
    hint: str,
    used_titles_lower: set[str],
    idx_seed: int,
) -> str:
    base = topic_titles[idx_seed % len(topic_titles)]
    candidates: list[str] = []
    if hint:
        candidates.append(f"{base} ({hint})")
        for alt in topic_titles:
            candidates.append(f"{alt} ({hint})")
    else:
        candidates.extend(topic_titles)

    for cand in candidates:
        if cand.lower() not in used_titles_lower:
            used_titles_lower.add(cand.lower())
            return cand

    suffix = 2
    while True:
        cand = f"{base} ({hint} — góc #{suffix})" if hint else f"{base} (góc #{suffix})"
        if cand.lower() not in used_titles_lower:
            used_titles_lower.add(cand.lower())
            return cand
        suffix += 1


def _read_env_file() -> dict[str, str]:
    env_map: dict[str, str] = {}
    env_path = PROJECT_ROOT / ".env"
    if not env_path.is_file():
        return env_map
    for line in env_path.read_text(encoding="utf-8").splitlines():
        s = line.strip()
        if not s or s.startswith("#") or "=" not in s:
            continue
        k, v = s.split("=", 1)
        env_map[k.strip()] = v.strip().strip('"').strip("'")
    return env_map


def save_expanded_csv(rows: list[dict[str, str]]) -> None:
    EXPANDED_CSV.parent.mkdir(parents=True, exist_ok=True)
    with EXPANDED_CSV.open("w", encoding="utf-8", newline="") as f:
        w = csv.DictWriter(f, fieldnames=CSV_HEADERS)
        w.writeheader()
        for r in rows:
            w.writerow({k: r.get(k, "") for k in CSV_HEADERS})


def load_existing_state() -> tuple[
    list[dict[str, str]],
    set[str],
    set[str],
    list[int],
    set[str],
    set[tuple[str, str]],
    dict[tuple[str, str], int],
    int,
]:
    rows: list[dict[str, str]] = []
    seen_urls: set[str] = set()
    seen_sha: set[str] = set()
    seen_dhashes: list[int] = []
    used_titles: set[str] = set()
    seen_author_stem: set[tuple[str, str]] = set()
    author_slug_counts: dict[tuple[str, str], int] = {}
    max_num = 0

    if CORE_CSV.is_file():
        with CORE_CSV.open("r", encoding="utf-8-sig", newline="") as f:
            for r in csv.DictReader(f):
                url = (r.get("source_url") or "").strip()
                if url:
                    seen_urls.add(url)
                t = (r.get("title") or "").strip()
                if t:
                    used_titles.add(t.lower())
                p = PROJECT_ROOT / "data" / "sample_images" / (r.get("filename") or "")
                if p.is_file():
                    b = p.read_bytes()
                    seen_sha.add(hashlib.sha256(b).hexdigest())
                    try:
                        seen_dhashes.append(compute_dhash(b))
                    except Exception:
                        pass

    if EXPANDED_CSV.is_file():
        with EXPANDED_CSV.open("r", encoding="utf-8-sig", newline="") as f:
            for r in csv.DictReader(f):
                fname = (r.get("filename") or "").strip()
                fpath = EXPANDED_DIR / fname
                if not fpath.is_file():
                    continue
                b = fpath.read_bytes()
                rows.append(r)
                url = (r.get("source_url") or "").strip()
                if url:
                    seen_urls.add(url)
                seen_sha.add(hashlib.sha256(b).hexdigest())
                try:
                    seen_dhashes.append(compute_dhash(b))
                except Exception:
                    pass
                t = (r.get("title") or "").strip()
                if t:
                    used_titles.add(t.lower())
                author = html.unescape((r.get("author_name") or "").strip())
                hint_part = t.split("(", 1)[1].rstrip(")") if "(" in t else (t.split(" — ", 1)[1] if " — " in t else t)
                st = title_stem(hint_part)
                if st:
                    seen_author_stem.add((author.lower(), st))
                slug = (r.get("collection_slug") or "").strip()
                author_slug_counts[(author.lower(), slug)] = author_slug_counts.get((author.lower(), slug), 0) + 1
                m = re.match(r"exp-(\d+)", (r.get("image_id") or "").strip())
                if m:
                    max_num = max(max_num, int(m.group(1)))

    return rows, seen_urls, seen_sha, seen_dhashes, used_titles, seen_author_stem, author_slug_counts, max_num


def phase_clean() -> None:
    """Dọn sạch các ảnh lặp chuỗi (như 46 ảnh Severance Hall, sổ tay DPLA...), chuẩn hóa tiêu đề & đồng bộ MongoDB."""
    print("=== PHASE CLEAN: Quét và loại bỏ ảnh lặp chuỗi, ảnh trùng thị giác & chuẩn hóa mô tả ===", flush=True)
    if not EXPANDED_CSV.is_file():
        print("[INFO] Chưa có data/metadata_expanded.csv.")
        return

    with EXPANDED_CSV.open("r", encoding="utf-8-sig", newline="") as f:
        raw_rows = list(csv.DictReader(f))

    # Map từ vi_title cũ / slug -> bộ tiêu đề đa dạng mới
    topic_by_slug: dict[str, list[dict[str, Any]]] = {}
    for tp in TOPICS:
        topic_by_slug.setdefault(tp["slug"], []).append(tp)

    kept_rows: list[dict[str, str]] = []
    removed_ids: list[str] = []
    seen_sha: set[str] = set()
    seen_dhashes: list[int] = []
    seen_author_stem: set[tuple[str, str]] = set()
    author_slug_counts: dict[tuple[str, str], int] = {}
    used_titles: set[str] = set()

    # Nạp tiêu đề & dHash từ 45 ảnh lõi để không bao giờ trùng với bộ lõi
    if CORE_CSV.is_file():
        with CORE_CSV.open("r", encoding="utf-8-sig", newline="") as f:
            for cr in csv.DictReader(f):
                used_titles.add((cr.get("title") or "").strip().lower())
                cp = PROJECT_ROOT / "data" / "sample_images" / (cr.get("filename") or "")
                if cp.is_file():
                    cb = cp.read_bytes()
                    seen_sha.add(hashlib.sha256(cb).hexdigest())
                    try:
                        seen_dhashes.append(compute_dhash(cb))
                    except Exception:
                        pass

    for idx, r in enumerate(raw_rows):
        img_id = (r.get("image_id") or "").strip()
        fname = (r.get("filename") or "").strip()
        fpath = EXPANDED_DIR / fname
        if not fpath.is_file():
            removed_ids.append(img_id)
            continue

        raw_title = (r.get("title") or "").strip()
        raw_hint = raw_title.split(" — ", 1)[1] if " — " in raw_title else (
            raw_title.split("(", 1)[1].rstrip(")") if "(" in raw_title else ""
        )
        src_url = (r.get("source_url") or "").strip()
        if is_bad_file_title(raw_hint) or is_bad_file_title(src_url):
            removed_ids.append(img_id)
            fpath.unlink(missing_ok=True)
            continue

        author = strip_html(r.get("author_name") or "Wikimedia Commons Contributor")
        slug = (r.get("collection_slug") or "").strip()
        if slug == "doi-song-va-do-vat-quen-thuoc":
            slug = "doi-song-va-do-vat"

        clean_hint = clean_file_hint(raw_hint)
        st = title_stem(clean_hint or src_url.rsplit("/", 1)[-1])
        # Chỉ giữ TỐI ĐA 1 ảnh cho mỗi (tác giả, chuỗi địa điểm/chủ thể) và tối đa 2 ảnh/tác giả/bộ sưu tập
        if st and (author.lower(), st) in seen_author_stem:
            removed_ids.append(img_id)
            fpath.unlink(missing_ok=True)
            continue
        if author_slug_counts.get((author.lower(), slug), 0) >= 2:
            removed_ids.append(img_id)
            fpath.unlink(missing_ok=True)
            continue

        img_bytes = fpath.read_bytes()
        sha = hashlib.sha256(img_bytes).hexdigest()
        if sha in seen_sha:
            removed_ids.append(img_id)
            fpath.unlink(missing_ok=True)
            continue
        dh = compute_dhash(img_bytes)
        if is_near_duplicate_dhash(dh, seen_dhashes, threshold=8):
            removed_ids.append(img_id)
            fpath.unlink(missing_ok=True)
            continue

        seen_sha.add(sha)
        seen_dhashes.append(dh)
        if st:
            seen_author_stem.add((author.lower(), st))
        author_slug_counts[(author.lower(), slug)] = author_slug_counts.get((author.lower(), slug), 0) + 1

        # Làm mới tiêu đề tiếng Việt đa dạng & gọn đẹp
        old_prefix = raw_title.split(" — ", 1)[0].split(" (", 1)[0].strip()
        title_pool = [old_prefix]
        for tp in topic_by_slug.get(slug, []):
            # Khớp gần với chủ đề hiện tại
            if any(w in old_prefix.lower() for w in tp["vi_tags"].lower().split(",")[0].split()[:2]):
                title_pool = tp["vi_titles"]
                break
        new_title = build_unique_title(title_pool, clean_hint, used_titles, idx)

        raw_tags = r.get("description_tags") or ""
        # Loại bỏ phần đuôi thô trùng với raw_hint cũ rồi ghép lại sạch sẽ
        tag_parts = [p.strip() for p in raw_tags.split(",") if p.strip() and not is_bad_file_title(p)]
        clean_tag_list = []
        for tp_str in tag_parts:
            if len(tp_str) > 48:
                continue
            if re.search(r"\b(dpla|geograph|wa\d+|mim phx)\b", tp_str, flags=re.IGNORECASE):
                continue
            clean_tag_list.append(tp_str)
        if clean_hint:
            clean_tag_list.append(clean_hint.lower())
        new_tags = dedupe_tags(", ".join(clean_tag_list))

        r["collection_slug"] = slug
        r["title"] = new_title
        r["description_tags"] = new_tags
        r["author_name"] = author
        kept_rows.append(r)

    save_expanded_csv(kept_rows)
    print(f"[OK] Giữ lại {len(kept_rows)} ảnh độc nhất chất lượng cao, loại bỏ {len(removed_ids)} ảnh lặp/rác.", flush=True)

    # Đồng bộ xóa các ảnh bị loại khỏi MongoDB + thư mục storage/uploads + cập nhật tiêu đề sạch cho ảnh giữ lại
    env = _read_env_file()
    mongo_uri = os.getenv("MONGODB_URI") or env.get("MONGODB_URI") or "mongodb://127.0.0.1:27017"
    mongo_db = os.getenv("MONGODB_DB") or env.get("MONGODB_DB") or "vietnamese_image_vault"
    from pymongo import MongoClient

    db = MongoClient(mongo_uri, serverSelectionTimeoutMS=8000)[mongo_db]
    if removed_ids:
        for doc in db["images"].find({"id": {"$in": removed_ids}}, {"file_path": 1, "thumb_path": 1}):
            for key in ("file_path", "thumb_path"):
                rel = (doc.get(key) or "").lstrip("/")
                if rel:
                    (STORAGE_BASE / rel).unlink(missing_ok=True)
        d_img = db["images"].delete_many({"id": {"$in": removed_ids}})
        d_emb = db["image_embeddings"].delete_many({"image_id": {"$in": removed_ids}})
        print(f"[OK] Đã dọn {d_img.deleted_count} bản ghi ảnh & {d_emb.deleted_count} vector trùng khỏi MongoDB.", flush=True)

    # Cập nhật lại tiêu đề, tags, tác giả đã làm sạch trong MongoDB & đánh dấu pending để cập nhật meta_vector
    updated_meta = 0
    for r in kept_rows:
        res = db["images"].update_one(
            {"id": r["image_id"]},
            {
                "$set": {
                    "title": r["title"],
                    "description_tags": r["description_tags"],
                    "author_name": r["author_name"],
                    "index_status": "pending",
                }
            },
        )
        if res.modified_count:
            updated_meta += 1
    print(f"[OK] Đã chuẩn hóa tiêu đề & từ khóa cho {updated_meta} ảnh giữ lại trong MongoDB.", flush=True)


def search_wikimedia_candidates(query: str, limit: int = 50, offset: int = 0) -> list[dict[str, Any]]:
    params = {
        "action": "query",
        "format": "json",
        "generator": "search",
        "gsrsearch": f"{query} filetype:bitmap",
        "gsrnamespace": 6,
        "gsrlimit": limit,
        "gsroffset": offset,
        "prop": "imageinfo",
        "iiprop": "url|extmetadata|size|mime",
        "iiurlwidth": 800,
    }
    for attempt in range(4):
        try:
            resp = requests.get(API_URL, params=params, headers=HEADERS, timeout=25)
            if resp.status_code == 429:
                time.sleep(2.0 * (attempt + 1))
                continue
            resp.raise_for_status()
            data = resp.json()
            pages = (data.get("query") or {}).get("pages") or {}
            out: list[dict[str, Any]] = []
            for page in pages.values():
                if not isinstance(page, dict) or "imageinfo" not in page:
                    continue
                file_title = str(page.get("title") or "")
                if is_bad_file_title(file_title):
                    continue
                ii = page["imageinfo"][0]
                mime = (ii.get("mime") or "").lower()
                if mime not in ("image/jpeg", "image/png"):
                    continue
                w = int(ii.get("width") or 0)
                h = int(ii.get("height") or 0)
                if w < 450 or h < 320:
                    continue
                ratio = w / max(h, 1)
                if ratio < 0.50 or ratio > 2.40:
                    continue

                meta = ii.get("extmetadata") or {}
                lic_raw = strip_html((meta.get("LicenseShortName") or {}).get("value"))
                lic_code = normalize_open_license(lic_raw)
                if lic_code is None:
                    continue
                lic_url = strip_html((meta.get("LicenseUrl") or {}).get("value"))
                if not lic_url.startswith("http"):
                    lic_url = LICENSE_URLS[lic_code]

                artist = strip_html((meta.get("Artist") or {}).get("value"))
                if not artist or len(artist) < 2:
                    continue
                artist_low = artist.lower()
                if any(
                    bad in artist_low
                    for bad in (
                        "unknown",
                        "anonymous",
                        "uncredited",
                        "not provided",
                        "unspecified",
                        "wikimedia commons contributor",
                        "không rõ",
                        "khong ro",
                        "n/a",
                    )
                ):
                    continue
                if len(artist) > 100:
                    artist = artist[:97].rstrip() + "..."

                src_url = (ii.get("descriptionurl") or "").strip()
                if not src_url.startswith("https://commons.wikimedia.org/wiki/File:"):
                    continue
                dl_url = (ii.get("thumburl") or ii.get("url") or "").strip()
                if not dl_url.startswith("http"):
                    continue

                out.append(
                    {
                        "file_title": file_title,
                        "download_url": dl_url,
                        "source_url": src_url,
                        "author_name": artist,
                        "license_raw": lic_raw or lic_code,
                        "license_code": lic_code,
                        "license_url": lic_url,
                    }
                )
            return out
        except Exception as exc:
            if attempt == 3:
                print(f"[WARN] Lỗi truy vấn Wikimedia '{query}': {exc}", flush=True)
            time.sleep(1.2 * (attempt + 1))
    return []


def download_and_validate(dl_url: str) -> bytes | None:
    for attempt in range(3):
        try:
            r = requests.get(dl_url, headers=HEADERS, timeout=25)
            if r.status_code == 429:
                time.sleep(2.5 * (attempt + 1))
                continue
            if r.status_code != 200 or len(r.content) < 8000:
                return None
            with Image.open(io.BytesIO(r.content)) as im:
                im = im.convert("RGB")
                if im.width < 360 or im.height < 240:
                    return None
                if max(im.width, im.height) > 1024:
                    im.thumbnail((1024, 1024), Image.Resampling.LANCZOS)
                buf = io.BytesIO()
                im.save(buf, format="JPEG", quality=86, optimize=True)
                return buf.getvalue()
        except Exception:
            time.sleep(0.6 * (attempt + 1))
    return None


def phase_fetch(target: int, workers: int) -> None:
    EXPANDED_DIR.mkdir(parents=True, exist_ok=True)
    (
        rows,
        seen_urls,
        seen_sha,
        seen_dhashes,
        used_titles,
        seen_author_stem,
        author_slug_counts,
        next_num,
    ) = load_existing_state()
    print(f"=== PHASE FETCH (ANTI-DUP): Đã có {len(rows)} ảnh sạch, mục tiêu = {target} ảnh ===", flush=True)

    if len(rows) >= target:
        print(f"[OK] Đã đạt mục tiêu {len(rows)}/{target} ảnh độc nhất.", flush=True)
        return

    counts_by_slug: dict[str, int] = {}
    for r in rows:
        s = r.get("collection_slug", "")
        counts_by_slug[s] = counts_by_slug.get(s, 0) + 1

    # Sắp xếp ưu tiên các chủ đề thuộc bộ sưu tập đang ít ảnh hơn (như Ẩm thực, Xe cộ, Động vật) trước
    ordered_topics = sorted(TOPICS, key=lambda t: counts_by_slug.get(t["slug"], 0))

    lock = threading.Lock()
    seq_counter = [next_num]

    for t_idx, topic in enumerate(ordered_topics, start=1):
        if len(rows) >= target:
            break
        remaining_global = target - len(rows)
        quota = min(int(topic["quota"]), remaining_global)

        candidates = search_wikimedia_candidates(topic["query"], limit=50, offset=0)
        if len(candidates) < quota * 2:
            candidates.extend(search_wikimedia_candidates(topic["query"], limit=50, offset=50))

        # Lọc sơ bộ trước khi tải để tránh tải chuỗi ảnh cùng tác giả/chủ đề
        pre_filtered: list[dict[str, Any]] = []
        local_stems: set[tuple[str, str]] = set()
        local_author_cnt: dict[str, int] = {}
        for c in candidates:
            if c["source_url"] in seen_urls:
                continue
            hint = clean_file_hint(c["file_title"])
            st = title_stem(hint or c["file_title"])
            akey = c["author_name"].lower()
            if st and ((akey, st) in seen_author_stem or (akey, st) in local_stems):
                continue
            if author_slug_counts.get((akey, topic["slug"]), 0) + local_author_cnt.get(akey, 0) >= 2:
                continue
            if st:
                local_stems.add((akey, st))
            local_author_cnt[akey] = local_author_cnt.get(akey, 0) + 1
            pre_filtered.append(c)

        added_here = 0
        print(
            f"[{t_idx:02d}/{len(ordered_topics)}] '{topic['query']}' ({topic['slug']}): "
            f"{len(pre_filtered)} ứng viên đa dạng, cần lấy {quota}...",
            flush=True,
        )

        batch_slice = pre_filtered[: max(quota * 2, quota + 10)]

        def _worker(cand: dict[str, Any]) -> tuple[dict[str, Any], bytes | None]:
            return cand, download_and_validate(cand["download_url"])

        with ThreadPoolExecutor(max_workers=workers) as ex:
            futures = [ex.submit(_worker, c) for c in batch_slice]
            for fut in as_completed(futures):
                cand, jpg_bytes = fut.result()
                if jpg_bytes is None:
                    continue
                sha = hashlib.sha256(jpg_bytes).hexdigest()
                dh = compute_dhash(jpg_bytes)
                hint = clean_file_hint(cand["file_title"])
                st = title_stem(hint or cand["file_title"])
                akey = cand["author_name"].lower()

                with lock:
                    if added_here >= quota or len(rows) >= target:
                        continue
                    if cand["source_url"] in seen_urls or sha in seen_sha:
                        continue
                    if is_near_duplicate_dhash(dh, seen_dhashes, threshold=8):
                        continue
                    if st and (akey, st) in seen_author_stem:
                        continue
                    if author_slug_counts.get((akey, topic["slug"]), 0) >= 2:
                        continue

                    seq_counter[0] += 1
                    num = seq_counter[0]
                    image_id = f"exp-{num:03d}"
                    filename = f"{image_id}.jpg"
                    (EXPANDED_DIR / filename).write_bytes(jpg_bytes)

                    seen_urls.add(cand["source_url"])
                    seen_sha.add(sha)
                    seen_dhashes.append(dh)
                    if st:
                        seen_author_stem.add((akey, st))
                    author_slug_counts[(akey, topic["slug"])] = author_slug_counts.get((akey, topic["slug"]), 0) + 1

                    title = build_unique_title(topic["vi_titles"], hint, used_titles, num)
                    tags = dedupe_tags(f"{topic['vi_tags']}, {hint.lower()}" if hint else topic["vi_tags"])

                    rows.append(
                        {
                            "image_id": image_id,
                            "filename": filename,
                            "collection_slug": topic["slug"],
                            "collection_name": topic["col_name"],
                            "title": title,
                            "description_tags": tags,
                            "author_name": cand["author_name"],
                            "source_url": cand["source_url"],
                            "license_code": cand["license_code"],
                            "license_url": cand["license_url"],
                            "attribution_note": f"Wikimedia Commons ({cand['license_raw']})",
                            "status": "published",
                        }
                    )
                    added_here += 1

        save_expanded_csv(rows)
        print(f"    -> Đã lưu thêm {added_here} ảnh độc nhất (Tổng mở rộng: {len(rows)}/{target})", flush=True)
        time.sleep(0.25)

    print(f"=== HOÀN TẤT FETCH: {len(rows)} ảnh mở rộng độc nhất tại {EXPANDED_CSV} ===", flush=True)


def phase_index() -> None:
    """Lập chỉ mục SigLIP theo từng ảnh cho toàn bộ ảnh 'published' chưa indexed và lưu thẳng vào MongoDB."""
    os.environ["NO_PROXY"] = "127.0.0.1,localhost"
    os.environ["no_proxy"] = "127.0.0.1,localhost"

    env = _read_env_file()
    py_url = (os.getenv("PYTHON_SERVICE_URL") or env.get("PYTHON_SERVICE_URL") or "http://127.0.0.1:8001").rstrip("/")
    token = (os.getenv("INTERNAL_API_TOKEN") or env.get("INTERNAL_API_TOKEN") or "").strip()
    mongo_uri = os.getenv("MONGODB_URI") or env.get("MONGODB_URI") or "mongodb://127.0.0.1:27017"
    mongo_db = os.getenv("MONGODB_DB") or env.get("MONGODB_DB") or "vietnamese_image_vault"

    from pymongo import MongoClient

    client = MongoClient(mongo_uri, serverSelectionTimeoutMS=8000)
    db = client[mongo_db]

    embedded_ids = {d["image_id"] for d in db["image_embeddings"].find({}, {"image_id": 1})}
    all_published = list(db["images"].find({"status": "published"}))
    to_index = [
        img for img in all_published
        if img.get("index_status") != "indexed" or img.get("id") not in embedded_ids
    ]

    print(
        f"=== PHASE INDEX: Tổng published = {len(all_published)}, cần lập chỉ mục SigLIP = {len(to_index)} ===",
        flush=True,
    )
    if not to_index:
        health = requests.get(f"{py_url}/health", timeout=10).json()
        print(f"[OK] Không có ảnh pending. Python đang phục vụ {health.get('indexed_count')} vector.", flush=True)
        return

    req_headers = {"Content-Type": "application/json"}
    if token:
        req_headers["X-Internal-Token"] = token

    t_start = time.perf_counter()
    ok_count = 0
    fail_count = 0

    for idx, img in enumerate(to_index, start=1):
        img_id = str(img["id"])
        rel_path = str(img.get("file_path") or "").lstrip("/")
        abs_path = str((STORAGE_BASE / rel_path).resolve())
        parts = [str(img.get("title") or "").strip(), str(img.get("description_tags") or "").strip()]
        meta_text = ". ".join(p for p in parts if p)

        try:
            resp = requests.post(
                f"{py_url}/index-image",
                json={"image_id": img_id, "image_path": abs_path, "metadata_text": meta_text},
                headers=req_headers,
                timeout=45,
            )
            if resp.status_code != 200:
                raise RuntimeError(f"HTTP {resp.status_code}: {resp.text[:160]}")
            data = resp.json()
            now_iso = datetime.now(timezone.utc).isoformat()
            db["image_embeddings"].update_one(
                {"image_id": img_id},
                {
                    "$set": {
                        "image_id": img_id,
                        "model_name": data.get("model_name", "google/siglip-base-patch16-256-multilingual"),
                        "embedding_dim": int(data.get("embedding_dim", 768)),
                        "vision_vector": data.get("vision_vector", []),
                        "meta_vector": data.get("meta_vector", []),
                        "indexed_at": now_iso,
                    }
                },
                upsert=True,
            )
            db["images"].update_one(
                {"id": img_id},
                {"$set": {"index_status": "indexed", "index_error": "", "updated_at": now_iso}},
            )
            ok_count += 1
        except Exception as exc:
            fail_count += 1
            db["images"].update_one(
                {"id": img_id},
                {"$set": {"index_status": "failed", "index_error": str(exc)[:240]}},
            )
            print(f"[WARN] Lỗi index {img_id}: {exc}", flush=True)

        if idx % 25 == 0 or idx == len(to_index):
            elapsed = time.perf_counter() - t_start
            rate = idx / max(elapsed, 0.01)
            eta = (len(to_index) - idx) / max(rate, 0.01)
            print(
                f"    [{idx}/{len(to_index)}] OK={ok_count}, Lỗi={fail_count} · "
                f"{rate:.1f} ảnh/s · Còn lại ~{eta:.0f}s",
                flush=True,
            )

    health = requests.get(f"{py_url}/health", timeout=10).json()
    total_elapsed = time.perf_counter() - t_start
    print(
        f"=== HOÀN TẤT INDEX ({total_elapsed:.1f}s): +{ok_count} thành công, {fail_count} lỗi · "
        f"Tổng vector đang phục vụ = {health.get('indexed_count')} ===",
        flush=True,
    )


def main() -> int:
    parser = argparse.ArgumentParser(description="Mở rộng & chuẩn hóa kho ảnh 500+ Wikimedia Commons chuẩn TASL")
    parser.add_argument("--phase", choices=["clean", "fetch", "index"], default="fetch")
    parser.add_argument("--target", type=int, default=465, help="Số ảnh mở rộng mục tiêu (mặc định 465 -> tổng 510)")
    parser.add_argument("--workers", type=int, default=6, help="Số luồng tải song song")
    args = parser.parse_args()

    if args.phase == "clean":
        phase_clean()
    elif args.phase == "fetch":
        phase_fetch(target=args.target, workers=args.workers)
    elif args.phase == "index":
        phase_index()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
