"""Script đánh giá (benchmark) truy vấn 1 thuộc tính & 2 thuộc tính qua API PHP <-> Python."""

from __future__ import annotations

import csv
import os
from pathlib import Path
import requests

PROJECT_ROOT = Path(__file__).resolve().parents[2]
PHP_URL = os.getenv("TEST_PHP_URL", "http://127.0.0.1:8080").rstrip("/")


def run_benchmark(mode: str = "hybrid") -> None:
    eval_csv = PROJECT_ROOT / "data" / "eval_queries.csv"
    with eval_csv.open("r", encoding="utf-8") as fh:
        rows = list(csv.DictReader(fh))

    buckets = {
        "1": {"n": 0, "top1": 0, "top3": 0, "mrr": 0.0, "beat_partial": 0, "has_partial": 0},
        "2": {"n": 0, "top1": 0, "top3": 0, "mrr": 0.0, "beat_partial": 0, "has_partial": 0},
    }

    print(f"\n=== BENCHMARK MODE: {mode} (PHP -> Python SigLIP Multilingual) ===")
    for r in rows:
        q = r["query_text"].strip()
        attr = str(r["attribute_count"]).strip()
        exact_ids = {x for x in r["exact_image_ids"].split("|") if x}
        partial_ids = {x for x in r["partial_image_ids"].split("|") if x}

        resp = requests.get(
            f"{PHP_URL}/api/public/search",
            params={"q": q, "limit": 50, "mode": mode, "apply_threshold": "0"},
            timeout=20,
        )
        resp.raise_for_status()
        results = resp.json()["results"]
        ranked_ids = [item["id"] for item in results]

        best_exact = next((i + 1 for i, img_id in enumerate(ranked_ids) if img_id in exact_ids), None)
        best_partial = next((i + 1 for i, img_id in enumerate(ranked_ids) if img_id in partial_ids), None)

        b = buckets["2" if attr == "2" else "1"]
        b["n"] += 1
        if best_exact is not None:
            if best_exact == 1:
                b["top1"] += 1
            if best_exact <= 3:
                b["top3"] += 1
            b["mrr"] += 1.0 / best_exact
        if partial_ids:
            b["has_partial"] += 1
            if best_exact is not None and (best_partial is None or best_exact < best_partial):
                b["beat_partial"] += 1

        top3_str = ", ".join(f"{x['id']}({x['score']:.3f})" for x in results[:3])
        print(
            f"- [{attr} attr] \"{q}\" | exact_rank={best_exact} | partial_rank={best_partial} | top3: {top3_str}"
        )

    for k, label in [("1", "1 thuộc tính"), ("2", "2 thuộc tính")]:
        b = buckets[k]
        n = max(1, b["n"])
        print(
            f"=> Tổng hợp {label}: n={b['n']}, Top-1={b['top1']}/{b['n']} ({b['top1']*100/n:.1f}%), "
            f"Top-3={b['top3']}/{b['n']} ({b['top3']*100/n:.1f}%), MRR={b['mrr']/n:.3f}, "
            f"Đứng trước khớp 1 phần={b['beat_partial']}/{b['has_partial']}"
        )


if __name__ == "__main__":
    run_benchmark("vision_only")
    run_benchmark("hybrid")
