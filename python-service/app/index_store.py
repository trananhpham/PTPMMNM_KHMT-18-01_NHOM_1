"""Kho lưu chỉ mục vector trong RAM (NumPy) hỗ trợ Hybrid Scoring (Vision + BM25/Bigram/Synonyms Metadata).

Tối ưu hiệu năng & độ chính xác:
- Pre-stack ma trận `vision_matrix` và `meta_matrix` (chỉ rebuild khi chỉ mục thay đổi) -> nhân ma trận vector hóa 100%.
- Pre-tokenize mô tả ảnh sẵn trên `VectorRecord` và tính sẵn BM25 IDF toàn kho.
- Kết hợp Gödel t-norm (min) cho đa thuộc tính, Bigram từ ghép tiếng Việt, từ điển đồng nghĩa và khớp typo nhẹ.
"""

from __future__ import annotations

from dataclasses import dataclass
import math
import threading
from typing import Callable

import numpy as np

from app.vi_text import (
    PreprocessedDoc,
    clause_lexical_score_doc,
    compute_corpus_idf,
    has_vietnamese_accents,
    prepare_query,
    preprocess_doc,
    score_prepared_query_on_doc,
    strip_accents_vi,
)

# Giữ tên cũ để tương thích ngược tuyệt đối với unit test & module khác
_strip_accents_vi = strip_accents_vi
_has_vietnamese_accents = has_vietnamese_accents


def _clause_lexical_score(query: str, sub_clauses: list[str], meta_text: str) -> float:
    """Tính độ phủ từ vựng đa thuộc tính độc lập trên chuỗi văn bản (BM25/Bigram/Đồng nghĩa/Typo + tiêu đề)."""
    cleaned = meta_text.strip()
    if not cleaned:
        return 0.0
    doc = preprocess_doc(cleaned, split_title=True)
    return clause_lexical_score_doc(query, sub_clauses, doc)


# Bộ trọng số 3 tầng (tập trung tại 1 chỗ để minh bạch & dễ giải trình):
# - Tầng 1 (Hội mờ đa thuộc tính): 40% câu đầy đủ + 60% min(các mệnh đề con)
# - Tầng 2 (Nhánh Metadata):       35% dense vector mô tả + 65% từ vựng BM25/Bigram/Đồng nghĩa
# - Tầng 3 (Phạt phủ định Z-score): 0.65 * z_vision_neg + 1.40 * lex_neg
FULL_QUERY_WEIGHT = 0.40
MIN_SUBCLAUSE_WEIGHT = 0.60
META_DENSE_WEIGHT = 0.35
META_LEXICAL_WEIGHT = 0.65
NEG_VISION_PENALTY_Z = 0.65
NEG_LEXICAL_PENALTY_Z = 1.40
EXACT_LEX_KEEP_MIN = 0.86
EXACT_LEX_KEEP_SCORE_FLOOR = 0.58
# Bảo toàn kết quả khớp thị giác mạnh (Vision-Floor Fusion):
# - Khi AI SigLIP nhìn ảnh cực kỳ chắc chắn nhưng tiêu đề/mô tả bị đặt lệch hoặc thiếu từ khóa,
#   giữ sàn điểm theo thị giác để ảnh vẫn xuất hiện; không làm ảnh hưởng truy vấn đa thuộc tính / không dấu.
STRONG_VISION_MIN_Z = 2.0
STRONG_VISION_MIN_COS = 0.065
STRONG_VISION_MIN_PROB = 0.005
STRONG_VISION_HIGH_Z = 2.6
STRONG_VISION_HIGH_COS = 0.052
STRONG_VISION_HIGH_PROB = 0.001
STRONG_VISION_Z_WEIGHT = 0.88


def _compute_vision_branch_scores(
    matrix: np.ndarray,
    q_arr: np.ndarray,
    norm_subs: list[np.ndarray],
) -> tuple[np.ndarray, np.ndarray]:
    """Tính điểm cosine đầy đủ và điểm hội mờ (Gödel t-norm min) cho nhánh thị giác."""
    full_scores = matrix @ q_arr
    if len(norm_subs) >= 2:
        sub_stack = np.stack([matrix @ sv for sv in norm_subs], axis=0)
        combined = FULL_QUERY_WEIGHT * full_scores + MIN_SUBCLAUSE_WEIGHT * np.min(sub_stack, axis=0)
        return full_scores, combined
    return full_scores, full_scores


def _compute_meta_branch_scores(
    items: list[VectorRecord],
    meta_matrix: np.ndarray,
    has_meta: np.ndarray,
    q_arr: np.ndarray,
    norm_subs: list[np.ndarray],
    prepared_pos: object | None,
) -> tuple[list[float | None], list[float], list[float]]:
    """Tính điểm nhánh Metadata (dense vector + BM25/Bigram lexical)."""
    if meta_matrix.shape[1] == q_arr.shape[0]:
        full_meta_vec = meta_matrix @ q_arr
        if len(norm_subs) >= 2:
            sub_meta_stack = np.stack([meta_matrix @ sv for sv in norm_subs], axis=0)
            dense_meta_vec = FULL_QUERY_WEIGHT * full_meta_vec + MIN_SUBCLAUSE_WEIGHT * np.min(sub_meta_stack, axis=0)
        else:
            dense_meta_vec = full_meta_vec
        has_meta_eff = has_meta
    else:
        dense_meta_vec = np.zeros((len(items),), dtype=np.float32)
        has_meta_eff = np.zeros((len(items),), dtype=bool)

    raw_meta_scores: list[float | None] = []
    raw_lex_scores: list[float] = []
    valid_meta_vals: list[float] = []

    for idx, item in enumerate(items):
        dense_m: float | None = float(dense_meta_vec[idx]) if has_meta_eff[idx] else None
        lex_m: float | None = (
            score_prepared_query_on_doc(prepared_pos, item.preprocessed)
            if prepared_pos is not None and item.preprocessed is not None
            else None
        )
        raw_lex_scores.append(float(lex_m) if lex_m is not None else 0.0)

        if dense_m is not None and lex_m is not None:
            m_val: float | None = META_DENSE_WEIGHT * dense_m + META_LEXICAL_WEIGHT * lex_m
        elif dense_m is not None:
            m_val = dense_m
        elif lex_m is not None:
            m_val = lex_m
        else:
            m_val = None

        raw_meta_scores.append(m_val)
        if m_val is not None:
            valid_meta_vals.append(m_val)

    return raw_meta_scores, raw_lex_scores, valid_meta_vals


@dataclass
class VectorRecord:
    image_id: str
    vision_vector: np.ndarray
    meta_vector: np.ndarray | None = None
    metadata_text: str = ""
    preprocessed: PreprocessedDoc | None = None


class VectorIndexStore:
    def __init__(self) -> None:
        self._lock = threading.RLock()
        self._records: dict[str, VectorRecord] = {}
        self._dirty: bool = True

        # Bộ nhớ đệm ma trận vector hóa & thống kê BM25 toàn kho (rebuild lười khi _dirty=True)
        self._records_list: list[VectorRecord] = []
        self._id_to_pos: dict[str, int] = {}
        self._vision_matrix: np.ndarray | None = None
        self._meta_matrix: np.ndarray | None = None
        self._has_meta: np.ndarray | None = None
        self._idf_exact: dict[str, float] = {}
        self._idf_ascii: dict[str, float] = {}
        self._vocab_ascii: frozenset[str] = frozenset()
        self._avg_dl: float = 14.0

    @property
    def count(self) -> int:
        with self._lock:
            return len(self._records)

    @staticmethod
    def _build_record(
        image_id: str,
        vision_vector: np.ndarray | list[float],
        meta_vector: np.ndarray | list[float] | None = None,
        metadata_text: str = "",
    ) -> VectorRecord:
        v_arr = np.asarray(vision_vector, dtype=np.float32)
        v_norm = float(np.linalg.norm(v_arr))
        if v_norm > 0.0:
            v_arr = v_arr / v_norm

        m_arr: np.ndarray | None = None
        if meta_vector is not None and len(meta_vector) > 0:
            cand = np.asarray(meta_vector, dtype=np.float32)
            m_norm = float(np.linalg.norm(cand))
            if m_norm > 0.0:
                m_arr = cand / m_norm

        cleaned_text = metadata_text.strip()
        preprocessed = preprocess_doc(cleaned_text, split_title=True) if cleaned_text else None
        return VectorRecord(
            image_id=image_id,
            vision_vector=v_arr,
            meta_vector=m_arr,
            metadata_text=cleaned_text,
            preprocessed=preprocessed,
        )

    def upsert(
        self,
        image_id: str,
        vision_vector: np.ndarray | list[float],
        meta_vector: np.ndarray | list[float] | None = None,
        metadata_text: str = "",
    ) -> None:
        rec = self._build_record(image_id, vision_vector, meta_vector, metadata_text)
        with self._lock:
            self._records[image_id] = rec
            self._dirty = True

    def bulk_load(
        self,
        items: list[tuple[str, np.ndarray | list[float], np.ndarray | list[float] | None, str]],
        *,
        clear_first: bool = True,
    ) -> int:
        """Nạp hàng loạt vector và xây sẵn ma trận + bảng IDF đúng một lần."""
        built = [self._build_record(img_id, v, m, txt) for img_id, v, m, txt in items]
        with self._lock:
            if clear_first:
                self._records.clear()
            for rec in built:
                self._records[rec.image_id] = rec
            self._dirty = True
            self._ensure_cache_locked()
            return len(self._records)

    def remove(self, image_id: str) -> bool:
        with self._lock:
            removed = self._records.pop(image_id, None) is not None
            if removed:
                self._dirty = True
            return removed

    def clear(self) -> None:
        with self._lock:
            self._records.clear()
            self._dirty = True

    def _ensure_cache_locked(self) -> None:
        """Xây lại ma trận NumPy (N, D) và bảng BM25 IDF khi chỉ mục có thay đổi."""
        if not self._dirty:
            return
        recs = list(self._records.values())
        self._records_list = recs
        self._id_to_pos = {rec.image_id: idx for idx, rec in enumerate(recs)}

        if not recs:
            self._vision_matrix = None
            self._meta_matrix = None
            self._has_meta = None
            self._idf_exact = {}
            self._idf_ascii = {}
            self._vocab_ascii = frozenset()
            self._avg_dl = 14.0
            self._dirty = False
            return

        dim = int(recs[0].vision_vector.shape[0])
        v_mat = np.ascontiguousarray(np.stack([r.vision_vector for r in recs], axis=0), dtype=np.float32)
        m_mat = np.zeros((len(recs), dim), dtype=np.float32)
        has_meta = np.zeros((len(recs),), dtype=bool)
        docs_for_idf: list[PreprocessedDoc] = []

        for idx, rec in enumerate(recs):
            if rec.meta_vector is not None and rec.meta_vector.shape == (dim,):
                m_mat[idx] = rec.meta_vector
                has_meta[idx] = True
            if rec.preprocessed is not None:
                docs_for_idf.append(rec.preprocessed)

        self._vision_matrix = v_mat
        self._meta_matrix = m_mat
        self._has_meta = has_meta
        self._idf_exact, self._idf_ascii, self._vocab_ascii, self._avg_dl = compute_corpus_idf(docs_for_idf)
        self._dirty = False

    def search(
        self,
        query_vector: np.ndarray,
        prob_fn: Callable[[float], float],
        query_text: str = "",
        sub_clauses: list[str] | None = None,
        sub_query_vectors: list[np.ndarray] | None = None,
        negated_clauses: list[str] | None = None,
        negated_vectors: list[np.ndarray] | None = None,
        candidate_ids: list[str] | None = None,
        top_k: int = 12,
        mode: str = "hybrid",
        alpha: float = 0.65,
        min_score: float = 0.04,
        min_siglip_prob: float = 0.003,
        min_hybrid_score: float = 0.85,
        apply_threshold: bool = True,
    ) -> tuple[int, list[dict]]:
        q_arr = np.asarray(query_vector, dtype=np.float32)
        q_norm = float(np.linalg.norm(q_arr))
        if q_norm == 0.0:
            return 0, []
        q_arr = q_arr / q_norm

        norm_subs: list[np.ndarray] = []
        if sub_query_vectors and len(sub_query_vectors) >= 2:
            for sv in sub_query_vectors:
                s_arr = np.asarray(sv, dtype=np.float32)
                s_norm = float(np.linalg.norm(s_arr))
                if s_norm > 0.0 and s_arr.shape == q_arr.shape:
                    norm_subs.append(s_arr / s_norm)

        with self._lock:
            self._ensure_cache_locked()
            if not self._records_list or self._vision_matrix is None or self._meta_matrix is None or self._has_meta is None:
                return 0, []

            idf_exact = self._idf_exact
            idf_ascii = self._idf_ascii
            vocab_ascii = self._vocab_ascii
            avg_dl = self._avg_dl
            all_items = self._records_list
            all_vision_matrix = self._vision_matrix
            all_meta_matrix = self._meta_matrix
            all_has_meta = self._has_meta

            sel: np.ndarray | None = None
            if candidate_ids is not None:
                pos_list = [self._id_to_pos[cid] for cid in candidate_ids if cid in self._id_to_pos]
                if not pos_list:
                    return 0, []
                # Khử trùng ID ứng viên nhưng vẫn giữ thứ tự ổn định
                sel = np.fromiter(dict.fromkeys(pos_list), dtype=np.int64)
                items = [all_items[int(p)] for p in sel]
                vision_matrix = all_vision_matrix[sel]
                meta_matrix = all_meta_matrix[sel]
                has_meta = all_has_meta[sel]
            else:
                items = all_items
                vision_matrix = all_vision_matrix
                meta_matrix = all_meta_matrix
                has_meta = all_has_meta

        if not items:
            return 0, []

        # Khi lọc theo bộ sưu tập/ứng viên con nhỏ hơn kho ảnh, neo thống kê Z-score theo PHÂN PHỐI TOÀN KHO
        # để tránh méo thang điểm (không tự loại ảnh đúng khi cả bộ đều liên quan, và không đẩy nhiễu lên cao).
        use_global_ref = sel is not None and len(all_items) > len(items) and len(all_items) >= 4
        ref_size = len(all_items) if use_global_ref else len(items)

        # Chuẩn bị truy vấn ĐÚNG 1 LẦN trước khi chấm điểm (tokens, IDF, bigram, đồng nghĩa, typo OOV)
        clauses = sub_clauses or []
        prepared_pos = (
            prepare_query(query_text, clauses, idf_exact, idf_ascii, vocab_ascii, avg_dl)
            if query_text.strip()
            else None
        )

        # Tầng 1 & 2: Tính điểm nhánh Thị giác + nhánh Metadata (nếu neo toàn kho thì tính 1 lần rồi cắt lát `sel`)
        if use_global_ref and sel is not None:
            all_full_v, all_v_scores = _compute_vision_branch_scores(all_vision_matrix, q_arr, norm_subs)
            full_vision_scores = all_full_v[sel]
            vision_scores = all_v_scores[sel]
            v_ref_arr = all_v_scores

            all_meta_scores, all_lex_scores, valid_meta_vals = _compute_meta_branch_scores(
                all_items, all_meta_matrix, all_has_meta, q_arr, norm_subs, prepared_pos
            )
            raw_meta_scores = [all_meta_scores[int(p)] for p in sel]
            raw_lex_scores = [all_lex_scores[int(p)] for p in sel]
        else:
            full_vision_scores, vision_scores = _compute_vision_branch_scores(vision_matrix, q_arr, norm_subs)
            v_ref_arr = vision_scores

            raw_meta_scores, raw_lex_scores, valid_meta_vals = _compute_meta_branch_scores(
                items, meta_matrix, has_meta, q_arr, norm_subs, prepared_pos
            )

        # Khử chênh lệch thang đo (modality gap) giữa cross-modal (ảnh-chữ ~0.0-0.15)
        # và intra-modal (chữ-chữ ~0.5-0.95) bằng chuẩn hóa Z-score -> logistic khi trộn hybrid
        def _z_norm_with_ref(target: np.ndarray, ref: np.ndarray) -> np.ndarray:
            if ref.size < 2:
                return np.zeros_like(target, dtype=np.float32)
            std = float(np.std(ref))
            if std < 1e-6:
                return np.zeros_like(target, dtype=np.float32)
            return (target - float(np.mean(ref))) / std

        v_z = _z_norm_with_ref(vision_scores, v_ref_arr)
        if len(valid_meta_vals) >= 2:
            m_mean = float(np.mean(valid_meta_vals))
            m_std = float(np.std(valid_meta_vals))
        else:
            m_mean, m_std = 0.0, 0.0

        # Tầng 3: Tính điểm phạt phủ định nếu truy vấn có mệnh đề "không có <thuộc tính>"
        neg_clauses = [c for c in (negated_clauses or []) if c.strip()]
        prepared_negs = [
            prepare_query(nc, [], idf_exact, idf_ascii, vocab_ascii, avg_dl) for nc in neg_clauses
        ]
        norm_negs: list[np.ndarray] = []
        if negated_vectors:
            for nv in negated_vectors:
                n_arr = np.asarray(nv, dtype=np.float32)
                n_norm = float(np.linalg.norm(n_arr))
                if n_norm > 0.0 and n_arr.shape == q_arr.shape:
                    norm_negs.append(n_arr / n_norm)

        neg_vision_max = np.zeros((len(items),), dtype=np.float32)
        neg_v_z = np.zeros((len(items),), dtype=np.float32)
        if norm_negs:
            if use_global_ref and sel is not None:
                all_neg_max = np.max(np.stack([all_vision_matrix @ nv for nv in norm_negs], axis=0), axis=0)
                neg_vision_max = all_neg_max[sel]
                neg_v_z = _z_norm_with_ref(neg_vision_max, all_neg_max)
            else:
                neg_vision_max = np.max(np.stack([vision_matrix @ nv for nv in norm_negs], axis=0), axis=0)
                neg_v_z = _z_norm_with_ref(neg_vision_max, neg_vision_max)

        scored: list[dict] = []
        for idx, item in enumerate(items):
            v_score = float(vision_scores[idx])
            siglip_prob = float(prob_fn(float(full_vision_scores[idx])))
            m_score = raw_meta_scores[idx]

            # Áp dụng phạt phủ định khi ảnh chứa thuộc tính người dùng muốn loại trừ
            neg_lex = 0.0
            if prepared_negs and item.preprocessed is not None:
                neg_lex = max(
                    score_prepared_query_on_doc(pneg, item.preprocessed) for pneg in prepared_negs
                )

            used_hybrid_sigmoid = False
            if mode == "vision_only":
                total = v_score - (0.35 * max(0.0, float(neg_vision_max[idx])) if norm_negs else 0.0)
            elif mode == "meta_only":
                total = (m_score if m_score is not None else -1.0) - 0.50 * neg_lex
            else:  # hybrid (trộn trên thang chuẩn hóa để tránh nhánh text-text lấn át nhánh ảnh-chữ)
                if m_score is not None and m_std >= 1e-6 and ref_size >= 2:
                    m_z = (m_score - m_mean) / m_std
                    vz_val = float(v_z[idx])
                    combined_z = alpha * vz_val + (1.0 - alpha) * m_z
                    # Vision-Floor Fusion 2 tầng: ảnh thật sự khớp mạnh về thị giác vẫn xuất hiện
                    # dù tiêu đề/mô tả đặt khác hoàn toàn; ảnh vừa khớp hình vừa đúng mô tả vẫn xếp trên.
                    is_strong_vision = (
                        (vz_val >= STRONG_VISION_MIN_Z and v_score >= STRONG_VISION_MIN_COS and siglip_prob >= STRONG_VISION_MIN_PROB)
                        or (
                            len(norm_subs) < 2
                            and vz_val >= STRONG_VISION_HIGH_Z
                            and v_score >= STRONG_VISION_HIGH_COS
                            and siglip_prob >= STRONG_VISION_HIGH_PROB
                        )
                    )
                    if is_strong_vision:
                        combined_z = max(combined_z, STRONG_VISION_Z_WEIGHT * vz_val)
                    if norm_negs or neg_clauses:
                        neg_penalty_z = NEG_VISION_PENALTY_Z * max(0.0, float(neg_v_z[idx])) + NEG_LEXICAL_PENALTY_Z * neg_lex
                        combined_z -= neg_penalty_z
                    total = float(1.0 / (1.0 + math.exp(-max(-40.0, min(40.0, combined_z)))))
                    used_hybrid_sigmoid = True
                elif m_score is not None:
                    total = alpha * v_score + (1.0 - alpha) * m_score - 0.45 * neg_lex
                else:
                    total = v_score - (0.35 * max(0.0, float(neg_vision_max[idx])) if norm_negs else 0.0)

            if apply_threshold:
                if mode == "vision_only":
                    if v_score < min_score and siglip_prob < min_siglip_prob:
                        continue
                elif mode == "meta_only":
                    if m_score is None or m_score < min_score:
                        continue
                else:
                    if float(full_vision_scores[idx]) < min_score and siglip_prob < min_siglip_prob and (m_score is None or m_score < 0.45):
                        continue
                    if used_hybrid_sigmoid:
                        max_possible_cap = 1.0 / (1.0 + math.exp(-0.85 * math.sqrt(max(1, ref_size - 1))))
                        effective_hybrid_min = min(min_hybrid_score, max_possible_cap)
                        # Giữ kết quả khớp trực tiếp từ khóa/đồng nghĩa khi không bị phạt phủ định
                        exact_lex_keep = (
                            raw_lex_scores[idx] >= EXACT_LEX_KEEP_MIN
                            and neg_lex < 0.20
                            and total >= EXACT_LEX_KEEP_SCORE_FLOOR
                        )
                        if total < effective_hybrid_min and not exact_lex_keep:
                            continue

            scored.append(
                {
                    "image_id": item.image_id,
                    "score": round(total, 6),
                    "vision_score": round(v_score, 6),
                    "meta_score": round(m_score, 6) if m_score is not None else None,
                    "siglip_prob": round(siglip_prob, 6),
                }
            )

        scored.sort(key=lambda x: (x["score"], x["vision_score"]), reverse=True)
        return len(items), scored[:top_k]

    def find_similar(
        self,
        source_image_id: str,
        prob_fn: Callable[[float], float],
        candidate_ids: list[str] | None = None,
        top_k: int = 4,
    ) -> tuple[int, list[dict]]:
        """Tìm các ảnh tương tự về mặt thị giác (Image-to-Image cosine similarity trên ma trận pre-stacked)."""
        with self._lock:
            self._ensure_cache_locked()
            src_pos = self._id_to_pos.get(source_image_id)
            if src_pos is None or self._vision_matrix is None:
                return 0, []
            src_vec = self._vision_matrix[src_pos]

            if candidate_ids is not None:
                pos_list = [
                    self._id_to_pos[cid]
                    for cid in candidate_ids
                    if cid in self._id_to_pos and cid != source_image_id
                ]
                if not pos_list:
                    return 0, []
                sel = np.fromiter(dict.fromkeys(pos_list), dtype=np.int64)
                items = [self._records_list[int(p)] for p in sel]
                vision_matrix = self._vision_matrix[sel]
            else:
                if len(self._records_list) <= 1:
                    return 0, []
                mask = np.ones((len(self._records_list),), dtype=bool)
                mask[src_pos] = False
                items = [r for idx, r in enumerate(self._records_list) if idx != src_pos]
                vision_matrix = self._vision_matrix[mask]

        sims = vision_matrix @ src_vec
        scored: list[dict] = []
        for idx, item in enumerate(items):
            sim = float(sims[idx])
            scored.append(
                {
                    "image_id": item.image_id,
                    "score": round(sim, 6),
                    "vision_score": round(sim, 6),
                    "meta_score": None,
                    "siglip_prob": round(float(prob_fn(sim)), 6),
                }
            )

        scored.sort(key=lambda x: x["score"], reverse=True)
        return len(items), scored[:top_k]

    def find_similar_by_vector(
        self,
        query_vector: np.ndarray | list[float],
        prob_fn: Callable[[float], float],
        candidate_ids: list[str] | None = None,
        top_k: int = 12,
    ) -> tuple[int, list[dict]]:
        """Tìm các ảnh giống nhất trong kho bằng vector ảnh tải lên (Reverse Image Search trên ma trận pre-stacked)."""
        q_arr = np.asarray(query_vector, dtype=np.float32)
        q_norm = float(np.linalg.norm(q_arr))
        if q_norm > 0.0:
            q_arr = q_arr / q_norm

        with self._lock:
            self._ensure_cache_locked()
            if not self._records_list or self._vision_matrix is None:
                return 0, []
            if candidate_ids is not None:
                pos_list = [self._id_to_pos[cid] for cid in candidate_ids if cid in self._id_to_pos]
                if not pos_list:
                    return 0, []
                sel = np.fromiter(dict.fromkeys(pos_list), dtype=np.int64)
                items = [self._records_list[int(p)] for p in sel]
                vision_matrix = self._vision_matrix[sel]
            else:
                items = self._records_list
                vision_matrix = self._vision_matrix

        sims = vision_matrix @ q_arr
        scored: list[dict] = []
        for idx, item in enumerate(items):
            sim = float(sims[idx])
            scored.append(
                {
                    "image_id": item.image_id,
                    "score": round(sim, 6),
                    "vision_score": round(sim, 6),
                    "meta_score": None,
                    "siglip_prob": round(float(prob_fn(sim)), 6),
                    "metadata_text": item.metadata_text,
                }
            )

        scored.sort(key=lambda x: x["score"], reverse=True)
        return len(items), scored[:top_k]
