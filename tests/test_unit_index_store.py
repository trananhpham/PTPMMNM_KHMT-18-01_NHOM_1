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


def test_synonyms_do_not_conflate_distinct_co_hyponyms():
    """Đồng nghĩa 2 chiều chỉ giữ đồng nghĩa thật, không đánh đồng món ăn/đồ vật khác loại."""
    # Phở gà KHÔNG được khớp đồng nghĩa cao với phở bò; bún chả KHÔNG khớp bún bò/bún riêu
    pho_ga_vs_bo = _clause_lexical_score("phở gà", [], "Bát phở bò tái nạm nóng hổi")
    pho_bo_vs_bo = _clause_lexical_score("bát phở bò", [], "Tô phở bò tái nạm nóng hổi")
    assert pho_bo_vs_bo >= 0.90
    assert pho_ga_vs_bo < 0.65

    bun_cha_vs_bo = _clause_lexical_score("bún chả", [], "Tô bún bò Huế cay nồng")
    assert bun_cha_vs_bo < 0.65

    # Đèn bàn KHÔNG được đồng nghĩa với đèn đường hay đèn lồng; nhưng khớp tốt với 'đèn học'
    den_ban_vs_duong = _clause_lexical_score("đèn bàn", [], "Ánh đèn đường rực rỡ trên đại lộ")
    den_ban_vs_hoc = _clause_lexical_score("đèn bàn", [], "Góc học tập có đèn học sáng")
    assert den_ban_vs_hoc >= 0.78
    assert den_ban_vs_duong < 0.65

    # Phố cổ KHÔNG được đồng nghĩa với đèn lồng (phải tách bạch để tránh khớp sai 2 thuộc tính)
    pho_co_vs_den_long = _clause_lexical_score("đèn lồng", [], "Khu phố cổ mái ngói rêu phong")
    assert pho_co_vs_den_long <= 0.10


def test_accent_aware_attribute_and_negation_parser():
    """Bộ tách mệnh đề nhận diện dấu: không cắt nhầm 'bánh kem', 'cung điện', 'pho co', 'co gai'."""
    from app.vi_text import decompose_vietnamese_attributes, parse_vietnamese_query

    # Câu có dấu: không cắt nhầm chữ 'kem', 'cung', 'cổ'
    assert decompose_vietnamese_attributes("bánh kem dâu tây") == []
    assert decompose_vietnamese_attributes("cung điện Huế cổ kính") == []
    assert decompose_vietnamese_attributes("nhà cổ mái ngói rêu phong") == []
    assert decompose_vietnamese_attributes("phòng máy có bảng trắng") == ["phòng máy", "bảng trắng"]

    # Câu không dấu: bảo vệ cụm ghép phổ biến nhưng vẫn tách đúng từ nối đa thuộc tính
    assert decompose_vietnamese_attributes("pho co hoi an") == []
    assert decompose_vietnamese_attributes("banh kem dau tay") == []
    assert decompose_vietnamese_attributes("anh co gai ao dai") == []
    assert decompose_vietnamese_attributes("pho co hoi an co den long") == ["pho co hoi an", "den long"]
    assert decompose_vietnamese_attributes("phong may co bang trang") == ["phong may", "bang trang"]

    # Phủ định cả có dấu & không dấu
    assert parse_vietnamese_query("phòng máy không có bảng trắng") == ("phòng máy", [], ["bảng trắng"])
    assert parse_vietnamese_query("phong may khong co bang trang") == ("phong may", [], ["bang trang"])


def test_small_collection_zscore_anchored_to_global_vault():
    """Lọc theo bộ sưu tập con nhỏ vẫn neo Z-score theo phân phối toàn kho (không tự rớt ảnh đúng & không lọt nhiễu)."""
    store = VectorIndexStore()
    docs = [
        # 3 ảnh đều đúng chủ đề phòng máy có bảng trắng
        ("lab-1", [0.96, 0.04, 0.0, 0.0], "Phòng máy tính có bảng trắng lớn"),
        ("lab-2", [0.92, 0.08, 0.0, 0.0], "Phòng máy tính thực hành có bảng trắng"),
        ("lab-3", [0.89, 0.11, 0.0, 0.0], "Phòng máy sinh viên có bảng trắng treo tường"),
        # 7 ảnh thuộc chủ đề khác trong toàn kho
        ("other-1", [0.05, 0.95, 0.0, 0.0], "Bát phở bò nóng hổi thơm ngon"),
        ("other-2", [0.04, 0.94, 0.02, 0.0], "Bánh mì kẹp thịt giòn rụm"),
        ("other-3", [0.02, 0.92, 0.06, 0.0], "Tô bún chả Hà Nội"),
        ("other-4", [0.01, 0.05, 0.95, 0.0], "Bãi biển cát trắng và hàng dừa"),
        ("other-5", [0.02, 0.02, 0.94, 0.02], "Vịnh Hạ Long có núi đá và thuyền"),
        ("other-6", [0.01, 0.01, 0.05, 0.96], "Con mèo đang ngủ cuộn tròn"),
        ("other-7", [0.02, 0.01, 0.04, 0.95], "Chú chó chạy trên bãi cỏ xanh"),
    ]
    store.bulk_load([(i, v, v, txt) for i, v, txt in docs])

    q = np.array([1.0, 0.0, 0.0, 0.0], dtype=np.float32)

    # A. Lọc riêng bộ sưu tập 3 ảnh phòng máy -> cả 3 ảnh đúng đều được giữ lại (không bị Z-score cục bộ đẩy xuống < 0)
    _, lab_res = store.search(
        query_vector=q,
        prob_fn=_dummy_prob,
        query_text="phòng máy có bảng trắng",
        sub_clauses=["phòng máy", "bảng trắng"],
        candidate_ids=["lab-1", "lab-2", "lab-3"],
        top_k=10,
        mode="hybrid",
        alpha=0.65,
        min_hybrid_score=0.85,
        apply_threshold=True,
    )
    assert [r["image_id"] for r in lab_res] == ["lab-1", "lab-2", "lab-3"]

    # B. Lọc riêng bộ sưu tập 3 ảnh ẩm thực nhưng tìm 'phòng máy có bảng trắng' -> 0 ảnh nhiễu lọt qua
    _, food_res = store.search(
        query_vector=q,
        prob_fn=_dummy_prob,
        query_text="phòng máy có bảng trắng",
        sub_clauses=["phòng máy", "bảng trắng"],
        candidate_ids=["other-1", "other-2", "other-3"],
        top_k=10,
        mode="hybrid",
        alpha=0.65,
        min_hybrid_score=0.85,
        apply_threshold=True,
    )
    assert food_res == []


def test_strong_vision_surfaces_image_even_with_unrelated_title():
    """Vision-Floor Fusion: ảnh khớp thị giác mạnh (có cây) vẫn xuất hiện dù đặt tên không liên quan ('hôm nay trời đẹp')."""
    store = VectorIndexStore()
    docs = [
        # Ảnh khớp cả thị giác lẫn mô tả -> phải đứng #1
        ("tree-matched", [0.95, 0.05, 0.0, 0.0], [0.95, 0.05, 0.0, 0.0], "Cây xanh lớn trên đồi cỏ"),
        # Ảnh khớp thị giác rất mạnh nhưng đặt tên hoàn toàn không liên quan -> vẫn phải xuất hiện ở #2
        ("tree-wrong-title", [0.92, 0.08, 0.0, 0.0], [0.02, 0.90, 0.05, 0.03], "hôm nay trời đẹp"),
    ]
    # Thêm 14 ảnh nền chủ đề khác để phân phối Z-score sát thực tế kho ảnh lớn
    for i in range(14):
        docs.append((f"bg-{i}", [0.01, 0.05, 0.70, 0.70], [0.01, 0.05, 0.70, 0.70], f"Phòng họp và bàn ghế số {i}"))
    store.bulk_load(docs)

    q = np.array([1.0, 0.0, 0.0, 0.0], dtype=np.float32)
    _, results = store.search(
        query_vector=q,
        prob_fn=_dummy_prob,
        query_text="cây",
        top_k=10,
        mode="hybrid",
        alpha=0.50,
        min_score=0.05,
        min_siglip_prob=0.005,
        min_hybrid_score=0.85,
        apply_threshold=True,
    )
    ids = [r["image_id"] for r in results]
    assert ids == ["tree-matched", "tree-wrong-title"]



