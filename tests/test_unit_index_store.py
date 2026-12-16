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


def test_bigram_phrase_prefers_contiguous_vietnamese_compound_word():
    """Cụm từ ghép liền kề ('bảng trắng') phải cao điểm hơn 2 âm tiết rời rạc ('tường trắng ... bảng hiệu')."""
    exact_compound = _clause_lexical_score(
        "bảng trắng", [], "Phòng học có bảng trắng lớn treo tường"
    )
    scattered_syllables = _clause_lexical_score(
        "bảng trắng", [], "Ngôi nhà sơn tường trắng có bảng hiệu ngoài cửa"
    )
    assert exact_compound > scattered_syllables + 0.12
    assert exact_compound >= 0.95


def test_vietnamese_synonym_expansion_and_accent_safety():
    """Đồng nghĩa Việt-Việt / Việt-Anh (1..4 từ) khớp tốt nhưng vẫn không nhầm dấu phở <-> phố."""
    syn_laptop = _clause_lexical_score(
        "máy tính xách tay trên bàn gỗ",
        [],
        "Bàn gỗ đặt laptop mở và cốc cà phê đen",
    )
    no_laptop = _clause_lexical_score(
        "máy tính xách tay trên bàn gỗ",
        [],
        "Bàn gỗ trống không có vật dụng gì",
    )
    assert syn_laptop >= 0.78
    assert syn_laptop > no_laptop + 0.35

    syn_car = _clause_lexical_score("xe hơi", [], "Chiếc xe ô tô chạy trên đại lộ")
    assert syn_car >= 0.75

    # Kiểm tra an toàn dấu: "phở" không mở rộng nhầm sang "phố"
    pho_street = _clause_lexical_score("phở", [], "Phố cổ Hội An rực rỡ đèn lồng")
    assert pho_street <= 0.25


def test_damerau_levenshtein_typo_fallback():
    """Khớp mờ sai 1 ký tự / đảo vị trí cho từ dài >= 5 ký tự (vd 'lapotp' -> 'laptop')."""
    typo_match = _clause_lexical_score("bàn gỗ có lapotp", [], "Bàn gỗ đặt laptop mở")
    unrelated = _clause_lexical_score("bàn gỗ có lapotp", [], "Bàn gỗ đặt cuốn sách")
    assert typo_match > unrelated + 0.15
    assert typo_match >= 0.75


def test_bm25_idf_prioritizes_rare_content_keywords_over_common_words():
    """BM25 IDF trong kho phải ưu tiên từ khóa hiếm ('đàn', 'piano') hơn từ phổ biến ('phòng', 'có')."""
    store = VectorIndexStore()
    docs = [
        ("d1", [0.5, 0.5, 0.0, 0.0], "Phòng học có nhiều bàn ghế sinh viên"),
        ("d2", [0.5, 0.5, 0.0, 0.0], "Phòng máy tính có dãy màn hình"),
        ("d3", [0.5, 0.5, 0.0, 0.0], "Phòng họp có cửa kính lớn"),
        ("d4", [0.5, 0.5, 0.0, 0.0], "Phòng nhạc có đàn piano cổ điển"),
        ("d5", [0.5, 0.5, 0.0, 0.0], "Sân khấu có cây đàn piano lớn"),
    ]
    store.bulk_load([(i, v, v, txt) for i, v, txt in docs])

    q = np.array([0.5, 0.5, 0.0, 0.0], dtype=np.float32)
    _, results = store.search(
        query_vector=q,
        prob_fn=_dummy_prob,
        query_text="phòng có đàn piano",
        top_k=5,
        mode="meta_only",
        apply_threshold=False,
    )
    # d4 có đủ cả 'phòng' + 'đàn piano' đứng #1; d5 có 'đàn piano' (IDF cao) phải vượt trên d1/d2/d3 chỉ có 'phòng có'
    ids = [r["image_id"] for r in results]
    assert ids[0] == "d4"
    assert ids[1] == "d5"


def test_text_embedding_lru_cache_hits_eviction_and_immutability():
    """LRU cache tái sử dụng vector đã mã hóa, đẩy phần tử cũ nhất khi đầy và bảo vệ mảng chỉ-đọc (không cần PyTorch)."""
    from app.text_cache import TextEmbeddingCache

    cache = TextEmbeddingCache(maxsize=2)
    vec_a = np.array([1.0, 0.0, 0.0, 0.0], dtype=np.float32)
    vec_b = np.array([0.0, 1.0, 0.0, 0.0], dtype=np.float32)
    vec_c = np.array([0.0, 0.0, 1.0, 0.0], dtype=np.float32)

    assert cache.get("phòng máy") is None  # miss #1
    cache.put("phòng máy", vec_a)
    cache.put("bảng trắng", vec_b)

    # Truy cập lại 'phòng máy' với khoảng trắng thừa -> hit #1 & đẩy 'phòng máy' thành mới nhất
    out_a = cache.get("  phòng   máy  ")
    assert out_a is not None
    assert np.allclose(out_a, vec_a)
    assert not out_a.flags.writeable

    # Thêm phần tử thứ 3 -> 'bảng trắng' (ít dùng nhất) phải bị loại, 'phòng máy' vẫn còn
    cache.put("cốc cà phê", vec_c)
    assert cache.get("bảng trắng") is None  # miss #2
    assert cache.get("phòng máy") is not None  # hit #2
    assert cache.get("cốc cà phê") is not None  # hit #3

    stats = cache.stats()
    assert stats["size"] == 2
    assert stats["hits"] == 3
    assert stats["misses"] == 2


