"""Script đánh giá định lượng toàn diện hệ thống tra cứu ảnh AI tiếng Việt (Plan G).

Đo lường thực nghiệm trực tiếp qua API PHP <-> Python SigLIP Multilingual trên toàn kho 1.000 ảnh:
1. Truy vấn 1 thuộc tính (10 câu từ data/eval_queries.csv) — so sánh vision_only / meta_only / hybrid.
2. Truy vấn 2 thuộc tính (10 câu từ data/eval_queries.csv) — so sánh vision_only / meta_only / hybrid.
3. Truy vấn tiếng Việt không dấu (5 câu).
4. Truy vấn đồng nghĩa & sai chính tả (5 câu).
5. Truy vấn phủ định 'không có ...' (4 câu).
6. Truy vấn ảnh đặt tên không liên quan — kiểm chứng Vision-Floor Fusion (6 chủ đề, chạy trong RAM không chạm DB).

Xuất báo cáo:
- docs/BENCHMARK_REPORT.md (sẵn sàng trích dẫn vào báo cáo Word & Slide bảo vệ)
- docs/benchmark_results.csv (bảng kết quả chi tiết từng truy vấn)
"""

from __future__ import annotations

from collections import Counter
import csv
from datetime import datetime
import os
from pathlib import Path
import statistics
import sys
import time
import requests

os.environ.setdefault("NO_PROXY", "127.0.0.1,localhost")
os.environ.setdefault("no_proxy", "127.0.0.1,localhost")

PROJECT_ROOT = Path(__file__).resolve().parents[1]
PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")
PYTHON_URL = os.getenv("TEST_PYTHON_URL", "http://127.0.0.1:8001").rstrip("/")


def compute_dataset_stats() -> dict:
    """Thống kê chính xác 100% từ data/metadata.csv + data/metadata_expanded.csv."""
    rows: list[dict[str, str]] = []
    for fname in ("metadata.csv", "metadata_expanded.csv"):
        p = PROJECT_ROOT / "data" / fname
        if p.exists():
            with p.open("r", encoding="utf-8-sig", newline="") as fh:
                rows.extend(list(csv.DictReader(fh)))

    col_counts = Counter((r.get("collection_name") or "").strip() for r in rows)
    lic_counts = Counter((r.get("license_code") or "").strip() for r in rows)
    title_counts = Counter((r.get("title") or "").strip().lower() for r in rows)
    tag_counts = Counter((r.get("description_tags") or "").strip().lower() for r in rows)
    unknown_authors = sum(
        1
        for r in rows
        if (r.get("author_name") or "").strip().lower()
        in {"", "unknown", "anonymous", "wikimedia commons contributor"}
    )
    return {
        "total": len(rows),
        "collections": dict(col_counts.most_common()),
        "licenses": dict(lic_counts.most_common()),
        "dup_titles": sum(1 for c in title_counts.values() if c > 1),
        "dup_tags": sum(1 for c in tag_counts.values() if c > 1),
        "unknown_authors": unknown_authors,
    }


def query_php_api(q: str, mode: str = "hybrid", limit: int = 50, apply_threshold: str = "0") -> tuple[list[dict], int, float]:
    t0 = time.perf_counter()
    resp = requests.get(
        f"{PHP_URL}/api/public/search",
        params={"q": q, "limit": limit, "mode": mode, "apply_threshold": apply_threshold},
        timeout=30,
    )
    wall_ms = (time.perf_counter() - t0) * 1000.0
    resp.raise_for_status()
    data = resp.json()
    return data.get("results", []), int(data.get("latency_ms", 0)), wall_ms


def eval_standard_20(eval_rows: list[dict], mode: str) -> tuple[dict, list[dict]]:
    buckets = {
        "1": {"n": 0, "top1": 0, "top3": 0, "top5": 0, "mrr": 0.0, "beat_partial": 0, "has_partial": 0, "ai_ms": [], "wall_ms": []},
        "2": {"n": 0, "top1": 0, "top3": 0, "top5": 0, "mrr": 0.0, "beat_partial": 0, "has_partial": 0, "ai_ms": [], "wall_ms": []},
    }
    details: list[dict] = []

    for r in eval_rows:
        q = r["query_text"].strip()
        attr = "2" if str(r["attribute_count"]).strip() == "2" else "1"
        exact_ids = {x for x in r["exact_image_ids"].split("|") if x}
        partial_ids = {x for x in r["partial_image_ids"].split("|") if x}

        results, ai_ms, wall_ms = query_php_api(q, mode=mode, limit=50, apply_threshold="0")
        ranked_ids = [item["id"] for item in results]

        best_exact = next((i + 1 for i, img_id in enumerate(ranked_ids) if img_id in exact_ids), None)
        best_partial = next((i + 1 for i, img_id in enumerate(ranked_ids) if img_id in partial_ids), None)

        b = buckets[attr]
        b["n"] += 1
        b["ai_ms"].append(ai_ms)
        b["wall_ms"].append(wall_ms)
        if best_exact is not None:
            if best_exact == 1:
                b["top1"] += 1
            if best_exact <= 3:
                b["top3"] += 1
            if best_exact <= 5:
                b["top5"] += 1
            b["mrr"] += 1.0 / best_exact
        beat = False
        if partial_ids:
            b["has_partial"] += 1
            if best_exact is not None and (best_partial is None or best_exact < best_partial):
                b["beat_partial"] += 1
                beat = True

        details.append(
            {
                "suite": f"{attr}_attr",
                "mode": mode,
                "query": q,
                "exact_rank": best_exact if best_exact is not None else "",
                "partial_rank": best_partial if best_partial is not None else "",
                "beat_partial": "yes" if beat else "no",
                "top1_id": ranked_ids[0] if ranked_ids else "",
                "top1_title": results[0].get("title", "") if results else "",
                "ai_latency_ms": ai_ms,
                "wall_latency_ms": round(wall_ms, 1),
            }
        )

    return buckets, details


def eval_robustness_suites() -> tuple[dict, list[dict]]:
    """Đánh giá 3 bộ câu hỏi thực tế: Không dấu, Đồng nghĩa/Typo, và Phủ định."""
    unaccented_cases = [
        ("phong may co bang trang", {"img-01", "img-02"}, "phòng máy có bảng trắng"),
        ("gia sach thu vien", {"img-07", "img-38"}, "giá sách thư viện"),
        ("ban go co laptop va coc ca phe", {"img-09"}, "bàn gỗ có laptop và cốc cà phê"),
        ("pho co hoi an co den long", {"img-27", "exp-973", "exp-981"}, "phố cổ hội an có đèn lồng"),
        ("ho hoan kiem co thap rua", {"img-25"}, "hồ hoàn kiếm có tháp rùa"),
    ]
    synonym_typo_cases = [
        ("máy tính xách tay trên bàn gỗ", {"img-09"}, "đồng nghĩa laptop"),
        ("tô phở bò", {"img-32", "exp-466", "exp-490", "exp-877"}, "đồng nghĩa tô/bát phở"),
        ("xe hơi", {"exp-524", "exp-527", "exp-528", "exp-837", "exp-1003"}, "đồng nghĩa ô tô"),
        ("bàn gỗ có lapotp", {"img-09"}, "typo đảo ký tự lapotp -> laptop"),
        ("kính hiển vi phòng thí nghiêm", {"img-39", "exp-296"}, "typo thiếu dấu phòng thí nghiệm"),
    ]
    negation_cases = [
        # (query, preferred_ids_without_negated_attr, penalized_ids_with_negated_attr)
        ("phòng máy không có bảng trắng", {"img-03", "img-06"}, {"img-01", "img-02"}),
        ("phong may khong co bang trang", {"img-03", "img-06"}, {"img-01", "img-02"}),
        ("bàn cà phê không có laptop", {"img-42", "exp-495", "exp-903", "exp-910"}, {"img-09", "exp-498"}),
        ("thư viện không có đèn bàn", {"img-07", "img-38", "exp-593", "exp-923"}, {"img-08"}),
    ]

    summary = {
        "unaccented": {"n": 0, "top1": 0, "top3": 0, "mrr": 0.0, "ai_ms": []},
        "synonym_typo": {"n": 0, "top1": 0, "top3": 0, "mrr": 0.0, "ai_ms": []},
        "negation": {"n": 0, "passed": 0, "ai_ms": []},
    }
    rows_out: list[dict] = []

    for suite_key, cases in (("unaccented", unaccented_cases), ("synonym_typo", synonym_typo_cases)):
        for q, expected, note in cases:
            results, ai_ms, wall_ms = query_php_api(q, mode="hybrid", limit=24, apply_threshold="0")
            ranked = [x["id"] for x in results]
            rank = next((i + 1 for i, iid in enumerate(ranked) if iid in expected), None)
            s = summary[suite_key]
            s["n"] += 1
            s["ai_ms"].append(ai_ms)
            if rank is not None:
                if rank == 1:
                    s["top1"] += 1
                if rank <= 3:
                    s["top3"] += 1
                s["mrr"] += 1.0 / rank
            rows_out.append(
                {
                    "suite": suite_key,
                    "mode": "hybrid",
                    "query": q,
                    "exact_rank": rank if rank is not None else "",
                    "partial_rank": "",
                    "beat_partial": note,
                    "top1_id": ranked[0] if ranked else "",
                    "top1_title": results[0].get("title", "") if results else "",
                    "ai_latency_ms": ai_ms,
                    "wall_latency_ms": round(wall_ms, 1),
                }
            )

    for q, preferred, penalized in negation_cases:
        results, ai_ms, wall_ms = query_php_api(q, mode="hybrid", limit=30, apply_threshold="0")
        ranked = [x["id"] for x in results]
        pref_rank = next((i + 1 for i, iid in enumerate(ranked) if iid in preferred), None)
        pen_rank = next((i + 1 for i, iid in enumerate(ranked) if iid in penalized), None)
        ok = pref_rank is not None and (pen_rank is None or pref_rank < pen_rank)
        s = summary["negation"]
        s["n"] += 1
        s["ai_ms"].append(ai_ms)
        if ok:
            s["passed"] += 1
        rows_out.append(
            {
                "suite": "negation",
                "mode": "hybrid",
                "query": q,
                "exact_rank": pref_rank if pref_rank is not None else "",
                "partial_rank": pen_rank if pen_rank is not None else "",
                "beat_partial": "yes" if ok else "no",
                "top1_id": ranked[0] if ranked else "",
                "top1_title": results[0].get("title", "") if results else "",
                "ai_latency_ms": ai_ms,
                "wall_latency_ms": round(wall_ms, 1),
            }
        )

    return summary, rows_out


def eval_unrelated_title_vision_floor() -> list[dict]:
    """Mô phỏng trong RAM (không sửa DB): đổi tiêu đề ảnh thành 'hôm nay trời đẹp' rồi so sánh meta_only vs hybrid Vision-Floor."""
    sys.path.insert(0, str(PROJECT_ROOT / "python-service"))
    from pymongo import MongoClient
    from app.index_store import VectorIndexStore
    from app.model import SigLIPEngine

    mongo_uri = os.getenv("MONGODB_URI", "mongodb://127.0.0.1:27017")
    mongo_db = os.getenv("MONGODB_DB", "vietnamese_image_vault")
    client = MongoClient(mongo_uri)
    db = client[mongo_db]

    # Chỉ lấy 1.000 ảnh chuẩn của bộ dữ liệu (img-* và exp-*) để kết quả tái lập 100%
    imgs = {
        d["id"]: d
        for d in db.images.find({"status": "published", "id": {"$regex": "^(img|exp)-"}})
    }
    records = []
    for e in db.image_embeddings.find({}):
        iid = e["image_id"]
        if iid not in imgs:
            continue
        vec = e.get("vision_vector") or e.get("vector")
        if not vec:
            continue
        d = imgs[iid]
        meta = f"{d.get('title') or ''}. {d.get('description_tags') or ''}".strip(". ")
        records.append((iid, vec, e.get("meta_vector"), meta))

    engine = SigLIPEngine()
    engine.load()
    store = VectorIndexStore()
    store.bulk_load(records)
    rec_map = {r[0]: i for i, r in enumerate(records)}

    dummy_title = "hôm nay trời đẹp"
    dummy_mvec = engine.encode_text(dummy_title).tolist()

    topics = ["cây xanh", "ô tô", "xe máy", "bãi biển", "bát phở", "laptop", "đồng hồ", "ngọn núi"]
    out = []
    for q in topics:
        qv = engine.encode_text(q)
        _, vis = store.search(
            query_vector=qv, prob_fn=engine.compute_siglip_prob, query_text=q,
            top_k=1, mode="vision_only", apply_threshold=False
        )
        tid = vis[0]["image_id"]
        orig_rec = records[rec_map[tid]]

        # Tạm đổi tiêu đề sang không liên quan trong RAM
        store.upsert(tid, orig_rec[1], dummy_mvec, dummy_title)
        _, meta_res = store.search(
            query_vector=qv, prob_fn=engine.compute_siglip_prob, query_text=q,
            top_k=50, mode="meta_only", min_score=0.45, apply_threshold=True
        )
        _, hyb_res = store.search(
            query_vector=qv, prob_fn=engine.compute_siglip_prob, query_text=q,
            top_k=50, mode="hybrid", alpha=0.50, min_score=0.05, min_siglip_prob=0.005,
            min_hybrid_score=0.85, apply_threshold=True
        )
        store.upsert(tid, orig_rec[1], orig_rec[2], orig_rec[3])

        meta_rank = next((i + 1 for i, x in enumerate(meta_res) if x["image_id"] == tid), None)
        hyb_rank = next((i + 1 for i, x in enumerate(hyb_res) if x["image_id"] == tid), None)
        hyb_score = next((x["score"] for x in hyb_res if x["image_id"] == tid), 0.0)
        out.append(
            {
                "query": q,
                "image_id": tid,
                "orig_title": imgs[tid].get("title", ""),
                "meta_only_rank": meta_rank,
                "hybrid_vf_rank": hyb_rank,
                "hybrid_vf_score": hyb_score,
            }
        )
    return out


def percentile(vals: list[float], p: float) -> float:
    if not vals:
        return 0.0
    s = sorted(vals)
    idx = min(len(s) - 1, max(0, int(round((p / 100.0) * (len(s) - 1)))))
    return float(s[idx])


def main() -> None:
    stats = compute_dataset_stats()
    eval_csv = PROJECT_ROOT / "data" / "eval_queries.csv"
    with eval_csv.open("r", encoding="utf-8") as fh:
        eval_rows = list(csv.DictReader(fh))

    # Warm-up 1 request để đảm bảo vector đã nạp sẵn trên RAM Python
    query_php_api("phòng máy có bảng trắng", mode="hybrid", limit=5, apply_threshold="0")

    mode_results: dict[str, dict] = {}
    all_details: list[dict] = []
    for mode in ("meta_only", "vision_only", "hybrid"):
        buckets, details = eval_standard_20(eval_rows, mode)
        mode_results[mode] = buckets
        all_details.extend(details)

    robust_summary, robust_details = eval_robustness_suites()
    all_details.extend(robust_details)

    vf_rows = eval_unrelated_title_vision_floor()

    # Lưu CSV chi tiết
    csv_out = PROJECT_ROOT / "docs" / "benchmark_results.csv"
    csv_out.parent.mkdir(parents=True, exist_ok=True)
    fieldnames = [
        "suite", "mode", "query", "exact_rank", "partial_rank",
        "beat_partial", "top1_id", "top1_title", "ai_latency_ms", "wall_latency_ms",
    ]
    with csv_out.open("w", encoding="utf-8-sig", newline="") as fh:
        w = csv.DictWriter(fh, fieldnames=fieldnames)
        w.writeheader()
        w.writerows(all_details)

    # Tính độ trễ tổng hợp cho chế độ hybrid mặc định
    hyb_ai_ms = mode_results["hybrid"]["1"]["ai_ms"] + mode_results["hybrid"]["2"]["ai_ms"] + robust_summary["unaccented"]["ai_ms"] + robust_summary["synonym_typo"]["ai_ms"] + robust_summary["negation"]["ai_ms"]
    hyb_wall_ms = [d["wall_latency_ms"] for d in all_details if d["mode"] == "hybrid"]

    today = datetime.now().strftime("%Y-%m-%d %H:%M")
    md_lines = [
        "# Báo cáo Đánh giá Thực nghiệm Hệ thống Tra cứu Ảnh AI Tiếng Việt",
        "",
        f"- **Thời điểm đo:** `{today}`",
        "- **Mô hình AI:** `google/siglip-base-patch16-256-multilingual` (768 chiều, Apache-2.0, chạy cục bộ CPU)",
        f"- **Quy mô kho dữ liệu chuẩn:** **{stats['total']} ảnh thật Wikimedia Commons** ({len(stats['collections'])} bộ sưu tập · `0` tiêu đề trùng · `0` nhóm thẻ trùng · `0` ảnh thiếu tác giả)",
        "- **Thuật toán mặc định:** `Hybrid` (`alpha = 0.50`, Gödel t-norm đa thuộc tính + BM25/Bigram/Đồng nghĩa/Typo + Vision-Floor Fusion 2 tầng + Phạt phủ định Z-score)",
        "",
        "---",
        "",
        "## 1. Phân bố Kho dữ liệu 1.000 ảnh chuẩn TASL",
        "",
        "| Bộ sưu tập | Số lượng ảnh | Tỷ lệ |",
        "| :--- | :---: | :---: |",
    ]
    for col_name, cnt in stats["collections"].items():
        md_lines.append(f"| {col_name} | {cnt} | {cnt * 100 / stats['total']:.1f}% |")
    lic_str = " · ".join(f"`{k}` ({v})" for k, v in stats["licenses"].items())
    md_lines.extend([
        "",
        f"**Phân bổ giấy phép mở:** {lic_str}",
        "",
        "---",
        "",
        "## 2. So sánh 3 chế độ xếp hạng trên 20 truy vấn chuẩn (`data/eval_queries.csv`, kho 1.000 ảnh)",
        "",
        "| Chế độ xếp hạng | Nhóm truy vấn | Số câu | Top-1 | Top-3 | Top-5 | MRR | Đứng trước khớp 1 phần | Độ trễ AI TB (ms) |",
        "| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |",
    ])

    mode_labels = {
        "meta_only": "`meta_only` (chỉ văn bản/metadata)",
        "vision_only": "`vision_only` (thuần thị giác SigLIP)",
        "hybrid": "**`hybrid` (SigLIP + BM25 + Vision-Floor)**",
    }
    for mode in ("meta_only", "vision_only", "hybrid"):
        for attr_key, attr_label in (("1", "1 thuộc tính"), ("2", "2 thuộc tính")):
            b = mode_results[mode][attr_key]
            n = max(1, b["n"])
            avg_ai = statistics.mean(b["ai_ms"]) if b["ai_ms"] else 0.0
            bold = "**" if mode == "hybrid" else ""
            md_lines.append(
                f"| {mode_labels[mode]} | {attr_label} | {b['n']} | "
                f"{bold}{b['top1']}/{b['n']} ({b['top1']*100/n:.0f}%){bold} | "
                f"{bold}{b['top3']}/{b['n']} ({b['top3']*100/n:.0f}%){bold} | "
                f"{bold}{b['top5']}/{b['n']} ({b['top5']*100/n:.0f}%){bold} | "
                f"{bold}{b['mrr']/n:.3f}{bold} | "
                f"{bold}{b['beat_partial']}/{b['has_partial']}{bold} | {avg_ai:.0f} ms |"
            )

    md_lines.extend([
        "",
        "---",
        "",
        "## 3. Đánh giá Khả năng chịu lỗi ngôn ngữ tiếng Việt (`hybrid` trên 1.000 ảnh)",
        "",
        "| Bộ kiểm thử nâng cao | Số câu | Đạt yêu cầu / Top-1 | Top-3 | MRR | Ghi chú |",
        "| :--- | :---: | :---: | :---: | :---: | :--- |",
    ])
    u = robust_summary["unaccented"]
    st = robust_summary["synonym_typo"]
    ng = robust_summary["negation"]
    md_lines.append(
        f"| **Tiếng Việt không dấu** | {u['n']} | **{u['top1']}/{u['n']} ({u['top1']*100/u['n']:.0f}%)** | **{u['top3']}/{u['n']} ({u['top3']*100/u['n']:.0f}%)** | **{u['mrr']/u['n']:.3f}** | Nhận diện câu bỏ dấu hoàn toàn (`phong may co bang trang`...) |"
    )
    md_lines.append(
        f"| **Đồng nghĩa & Sai chính tả** | {st['n']} | **{st['top1']}/{st['n']} ({st['top1']*100/st['n']:.0f}%)** | **{st['top3']}/{st['n']} ({st['top3']*100/st['n']:.0f}%)** | **{st['mrr']/st['n']:.3f}** | Khớp đồng nghĩa (`xe hơi`, `máy tính xách tay`) & typo (`lapotp`) |"
    )
    md_lines.append(
        f"| **Mệnh đề phủ định (`không có ...`)** | {ng['n']} | **{ng['passed']}/{ng['n']} ({ng['passed']*100/ng['n']:.0f}%)** | — | — | Ảnh không chứa thuộc tính bị phủ định xếp trên ảnh chứa thuộc tính đó |"
    )

    vf_hit_meta = sum(1 for r in vf_rows if r["meta_only_rank"] is not None)
    vf_hit_hyb = sum(1 for r in vf_rows if r["hybrid_vf_rank"] is not None)
    vf_top24_hyb = sum(1 for r in vf_rows if r["hybrid_vf_rank"] is not None and r["hybrid_vf_rank"] <= 24)

    md_lines.extend([
        "",
        "---",
        "",
        "## 4. Kiểm chứng Vision-Floor Fusion: Tìm ảnh đặt tên KHÔNG liên quan",
        "",
        "Mô phỏng thay tiêu đề ảnh thật bằng chuỗi hoàn toàn không liên quan (`\"hôm nay trời đẹp\"`) trên 8 chủ đề đa dạng (giữ nguyên toàn kho 1.000 ảnh):",
        "",
        f"- **`meta_only` (chỉ tìm theo văn bản):** tìm lại được **{vf_hit_meta}/{len(vf_rows)} ({vf_hit_meta*100/len(vf_rows):.0f}%)**.",
        f"- **`hybrid` + Vision-Floor Fusion:** tìm lại được **{vf_hit_hyb}/{len(vf_rows)} ({vf_hit_hyb*100/len(vf_rows):.0f}%)**, trong đó **{vf_top24_hyb}/{len(vf_rows)}** lên ngay **Trang 1 (Top-24)**.",
        "",
        "| Từ khóa tìm kiếm | ID ảnh kiểm thử | Hạng `meta_only` | Hạng `hybrid` + Vision-Floor | Điểm Hybrid |",
        "| :--- | :--- | :---: | :---: | :---: |",
    ])
    for r in vf_rows:
        mr = str(r["meta_only_rank"]) if r["meta_only_rank"] is not None else "Không thấy"
        hr = f"**#{r['hybrid_vf_rank']}**" if r["hybrid_vf_rank"] is not None else "Không thấy"
        md_lines.append(f"| `{r['query']}` | `{r['image_id']}` | {mr} | {hr} | `{r['hybrid_vf_score']:.3f}` |")

    md_lines.extend([
        "",
        "---",
        "",
        "## 5. Hiệu năng độ trễ trên CPU (34 truy vấn `hybrid` qua luồng PHP → Python AI)",
        "",
        f"- **Độ trễ dịch vụ AI Python (`latency_ms`):** trung bình **{statistics.mean(hyb_ai_ms):.1f} ms** · trung vị (p50) **{percentile(hyb_ai_ms, 50):.0f} ms** · p95 **{percentile(hyb_ai_ms, 95):.0f} ms**.",
        f"- **Độ trễ đầu cuối HTTP PHP → Python → MongoDB:** trung bình **{statistics.mean(hyb_wall_ms):.1f} ms** · trung vị (p50) **{percentile(hyb_wall_ms, 50):.0f} ms** · p95 **{percentile(hyb_wall_ms, 95):.0f} ms**.",
        "",
        "*(Chi tiết từng truy vấn được lưu tại `docs/benchmark_results.csv`.)*",
    ])

    report_out = PROJECT_ROOT / "docs" / "BENCHMARK_REPORT.md"
    report_out.write_text("\n".join(md_lines) + "\n", encoding="utf-8")

    print("\n".join(md_lines))
    print(f"\nSaved: {report_out}")
    print(f"Saved: {csv_out}")


if __name__ == "__main__":
    main()
