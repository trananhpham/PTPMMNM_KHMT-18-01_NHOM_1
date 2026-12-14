"""Unit tests nhẹ cho VectorIndexStore & xử lý truy vấn tiếng Việt (không cần tải model SigLIP).

Chạy được độc lập trong GitHub Actions CI trong < 1 giây.
"""

from __future__ import annotations

import math
from pathlib import Path
import re
import sys

import numpy as np

PROJECT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(PROJECT_ROOT / "python-service"))

from app.index_store import VectorIndexStore, _clause_lexical_score, _strip_accents_vi


def _dummy_prob(sim: float) -> float:
    return 1.0 / (1.0 + math.exp(-5.0 * sim))


def test_strip_accents_vietnamese_including_d_bar():
    assert _strip_accents_vi("Phòng máy có bảng trắng và đèn lồng") == "phong may co bang trang va den long"
    assert _strip_accents_vi("Đà Nẵng — Hồ Hoàn Kiếm") == "da nang — ho hoan kiem"


def test_unaccented_vietnamese_lexical_recall():
    meta = "Phòng máy tính có bảng trắng lớn treo tường"
    score_accented = _clause_lexical_score("phòng máy có bảng trắng", ["phòng máy", "bảng trắng"], meta)
    score_unaccented = _clause_lexical_score("phong may co bang trang", ["phong may", "bang trang"], meta)
    assert score_accented >= 0.80
    assert score_unaccented >= 0.75


def test_negation_penalizes_unwanted_attribute():
    store = VectorIndexStore()
    # Vector 4D giả lập: [phòng_máy, bảng_trắng, thư_viện, đồ_ăn]
    store.upsert("img-lab-board", [0.70, 0.71, 0.0, 0.0], [0.70, 0.71, 0.0, 0.0], "Phòng máy tính có bảng trắng")
    store.upsert("img-lab-only", [0.95, 0.05, 0.0, 0.0], [0.95, 0.05, 0.0, 0.0], "Phòng máy tính sinh viên có dãy màn hình")
    store.upsert("img-library", [0.05, 0.0, 0.99, 0.0], [0.05, 0.0, 0.99, 0.0], "Thư viện đại học nhiều giá sách")

    q_pos = np.array([1.0, 0.0, 0.0, 0.0], dtype=np.float32)  # "phòng máy"
    q_neg = np.array([0.0, 1.0, 0.0, 0.0], dtype=np.float32)  # phủ định "bảng trắng"

    total, results = store.search(
        query_vector=q_pos,
        prob_fn=_dummy_prob,
        query_text="phòng máy",
        negated_clauses=["bảng trắng"],
        negated_vectors=[q_neg],
        top_k=3,
        mode="hybrid",
        alpha=0.5,
        apply_threshold=False,
    )
    assert total == 3
    assert results[0]["image_id"] == "img-lab-only"
    assert results[0]["score"] > results[1]["score"]


def test_find_similar_excludes_source_and_ranks_visually_closest():
    store = VectorIndexStore()
    store.upsert("a", [1.0, 0.0, 0.0, 0.0], None, "A")
    store.upsert("b", [0.95, 0.31, 0.0, 0.0], None, "B gần A")
    store.upsert("c", [0.0, 0.0, 1.0, 0.0], None, "C khác A")

    total, res = store.find_similar("a", _dummy_prob, candidate_ids=["a", "b", "c"], top_k=2)
    assert total == 2
    ids = [r["image_id"] for r in res]
    assert "a" not in ids
    assert ids[0] == "b"
    assert res[0]["score"] > res[1]["score"]


def test_accented_query_does_not_falsely_match_different_diacritics():
    pho_noodle = _clause_lexical_score("phở", [], "Bát phở bò nóng hổi. tô phở nước dùng")
    pho_street = _clause_lexical_score("phở", [], "Phố cổ Hội An. con phố cổ đèn lồng")
    assert pho_noodle >= 0.95
    assert pho_street <= 0.25


def test_min_hybrid_score_filters_low_relevance_candidates():
    store = VectorIndexStore()
    store.upsert("exact", [0.95, 0.05, 0.0, 0.0], [0.95, 0.05, 0.0, 0.0], "Nhà ăn sinh viên. khu căng tin nhà ăn")
    store.upsert("noise1", [0.10, 0.90, 0.0, 0.0], [0.10, 0.90, 0.0, 0.0], "Hồ Hoàn Kiếm. mặt hồ xanh")
    store.upsert("noise2", [0.05, 0.05, 0.95, 0.0], [0.05, 0.05, 0.95, 0.0], "Bãi biển cát trắng. hàng dừa")
    store.upsert("noise3", [0.0, 0.05, 0.10, 0.95], [0.0, 0.05, 0.10, 0.95], "Con mèo ngủ. thú cưng")

    q = np.array([1.0, 0.0, 0.0, 0.0], dtype=np.float32)
    _, res = store.search(
        query_vector=q,
        prob_fn=_dummy_prob,
        query_text="nhà ăn sinh viên",
        top_k=10,
        mode="hybrid",
        alpha=0.5,
        min_hybrid_score=0.85,
        apply_threshold=True,
    )
    ids = [r["image_id"] for r in res]
    assert ids == ["exact"]

