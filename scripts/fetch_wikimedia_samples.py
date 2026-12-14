"""Tiện ích tải ảnh thật hợp pháp từ Wikimedia Commons kèm tự động trích xuất ghi công (TASL).

Sử dụng MediaWiki API công khai (https://commons.wikimedia.org/w/api.php) với User-Agent hợp lệ.
Mỗi ảnh tải về đều lưu đủ: tên tác giả (Artist), đường dẫn nguồn (DescriptionUrl),
mã giấy phép (LicenseShortName) và liên kết giấy phép (LicenseUrl).
"""

from __future__ import annotations

import csv
import json
from pathlib import Path
import re
import sys
import time
import requests

API_URL = "https://commons.wikimedia.org/w/api.php"
HEADERS = {
    "User-Agent": "FIT4111-VietnameseImageVault/1.0 (https://github.com/fit4111-nhom21; educational-project)"
}
PROJECT_ROOT = Path(__file__).resolve().parents[1]
OUT_DIR = PROJECT_ROOT / "data" / "sample_images"


def strip_html(raw: str | None) -> str:
    if not raw:
        return ""
    text = re.sub(r"<[^>]+>", " ", raw)
    return " ".join(text.split()).strip()


def normalize_license_code(short_name: str) -> str:
    s = short_name.strip().upper()
    if "CC0" in s or "PUBLIC DOMAIN" in s or s == "PD":
        return "CC0-1.0"
    if "BY-SA" in s:
        return "CC-BY-SA-4.0"
    if "BY-NC" in s:
        return "CC-BY-NC-4.0"
    if "CC BY" in s or "CC-BY" in s:
        return "CC-BY-4.0"
    return "CC-BY-SA-4.0"


def fetch_file_metadata(file_title: str) -> dict | None:
    params = {
        "action": "query",
        "format": "json",
        "titles": file_title if file_title.startswith("File:") else f"File:{file_title}",
        "prop": "imageinfo",
        "iiprop": "url|extmetadata|size|mime",
        "iiurlwidth": 1024,
    }
    resp = requests.get(API_URL, params=params, headers=HEADERS, timeout=20)
    resp.raise_for_status()
    pages = (resp.json().get("query") or {}).get("pages") or {}
    for _pid, page in pages.items():
        if "imageinfo" not in page:
            continue
        ii = page["imageinfo"][0]
        meta = ii.get("extmetadata") or {}
        artist = strip_html((meta.get("Artist") or {}).get("value")) or "Wikimedia Commons Contributor"
        # Rút gọn tên tác giả quá dài (ví dụ chứa chuỗi mô tả HTML cũ)
        if len(artist) > 100:
            artist = artist[:97].rstrip() + "..."
        lic_short = strip_html((meta.get("LicenseShortName") or {}).get("value")) or "CC BY-SA 4.0"
        lic_url = strip_html((meta.get("LicenseUrl") or {}).get("value")) or "https://creativecommons.org/licenses/by-sa/4.0/"
        return {
            "title": page.get("title", file_title),
            "download_url": ii.get("thumburl") or ii.get("url"),
            "source_url": ii.get("descriptionurl") or f"https://commons.wikimedia.org/wiki/{file_title.replace(' ', '_')}",
            "author_name": artist,
            "license_raw": lic_short,
            "license_code": normalize_license_code(lic_short),
            "license_url": lic_url,
            "mime": ii.get("mime", "image/jpeg"),
            "width": ii.get("width", 0),
            "height": ii.get("height", 0),
        }
    return None


def download_image(url: str, dest: Path) -> None:
    dest.parent.mkdir(parents=True, exist_ok=True)
    resp = requests.get(url, headers=HEADERS, timeout=30)
    resp.raise_for_status()
    dest.write_bytes(resp.content)


if __name__ == "__main__":
    print("Module sẵn sàng. Import các hàm fetch_file_metadata/download_image để tải bộ ảnh đã duyệt.")
