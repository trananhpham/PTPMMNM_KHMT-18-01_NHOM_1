"""Kho lưu chỉ mục vector trong RAM (NumPy) hỗ trợ Hybrid Scoring (Vision + Metadata)."""

from __future__ import annotations

from dataclasses import dataclass
import math
import re
import threading
from typing import Callable
import unicodedata

import numpy as np

_WORD_RE = re.compile(r"[^\W_]+", flags=re.UNICODE)


def _strip_accents_vi(text: str) -> str:
    """Chuyển chuỗi tiếng Việt có dấu sang không dấu (hỗ trợ cả chữ đ/Đ)."""
    s = text.lower().replace("đ", "d")
    decomposed = unicodedata.normalize("NFD", s)
    return "".join(ch for ch in decomposed if unicodedata.category(ch) != "Mn")


def _has_vietnamese_accents(text: str) -> bool:
    """Kiểm tra chuỗi có chứa dấu tiếng Việt hoặc chữ đ/Đ hay không."""
    return text.lower() != _strip_accents_vi(text)


def _tokenize_vi(text: str) -> set[str]:
    return set(_WORD_RE.findall(text.lower()))


def _tokenize_vi_ascii(text: str) -> set[str]:
    return set(_WORD_RE.findall(_strip_accents_vi(text)))


def _single_lexical_recall(
    q_tokens: set[str],
    doc_tokens: set[str],
    q_ascii: set[str],
    doc_ascii: set[str],
    query_has_accents: bool = False,
) -> float:
    exact = (len(q_tokens & doc_tokens) / len(q_tokens)) if q_tokens else 0.0
    unaccented = (len(q_ascii & doc_ascii) / len(q_ascii)) if q_ascii else 0.0
    if query_has_accents:
        # Khi người dùng gõ rõ dấu tiếng Việt (vd 'phở'), không cho khớp nhầm từ khác dấu ('phố')
        return max(exact, 0.20 * unaccented)
    return max(exact, 0.94 * unaccented)


def _lexical_score_on_doc(query: str, sub_clauses: list[str], doc_text: str) -> float:
    doc_tokens = _tokenize_vi(doc_text)
    doc_ascii = _tokenize_vi_ascii(doc_text)
    if not doc_tokens and not doc_ascii:
        return 0.0

    q_accented = _has_vietnamese_accents(query)
    full_recall = _single_lexical_recall(
        _tokenize_vi(query), doc_tokens, _tokenize_vi_ascii(query), doc_ascii, q_accented
    )

    if len(sub_clauses) >= 2:
        clause_recalls: list[float] = []
        for clause in sub_clauses:
            c_tokens = _tokenize_vi(clause)
            c_ascii = _tokenize_vi_ascii(clause)
            if c_tokens or c_ascii:
                clause_recalls.append(
                    _single_lexical_recall(
                        c_tokens, doc_tokens, c_ascii, doc_ascii, _has_vietnamese_accents(clause)
                    )
                )
        if clause_recalls:
            min_recall = min(clause_recalls)
            mean_recall = sum(clause_recalls) / len(clause_recalls)
            return 0.25 * full_recall + 0.25 * mean_recall + 0.50 * min_recall

    return full_recall


def _clause_lexical_score(query: str, sub_clauses: list[str], meta_text: str) -> float:
    """Tính độ phủ từ vựng đa thuộc tính (phân biệt có dấu/không dấu, ưu tiên tiêu đề + Gödel t-norm min)."""
    cleaned = meta_text.strip()
    if not cleaned:
        return 0.0

    full_score = _lexical_score_on_doc(query, sub_clauses, cleaned)
    # metadata_text có dạng "<tiêu đề>. <mô tả mở rộng>" -> ưu tiên ảnh khớp ngay trong tiêu đề chính
    if ". " in cleaned:
        title_part = cleaned.split(". ", 1)[0].strip()
        if title_part:
            title_score = _lexical_score_on_doc(query, sub_clauses, title_part)
            return 0.70 * full_score + 0.30 * title_score

    return full_score


@dataclass
class VectorRecord:
    image_id: str
    vision_vector: np.ndarray
    meta_vector: np.ndarray | None = None
    metadata_text: str = ""


class VectorIndexStore:
    def __init__(self) -> None:
        self._lock = threading.RLock()
        self._records: dict[str, VectorRecord] = {}

    @property
    def count(self) -> int:
        with self._lock:
            return len(self._records)

    def upsert(
        self,
        image_id: str,
        vision_vector: np.ndarray | list[float],
        meta_vector: np.ndarray | list[float] | None = None,
        metadata_text: str = "",
    ) -> None:
        v_arr = np.asarray(vision_vector, dtype=np.float32)
        v_norm = np.linalg.norm(v_arr)
        if v_norm > 0:
            v_arr = v_arr / v_norm

        m_arr: np.ndarray | None = None
        if meta_vector is not None and len(meta_vector) > 0:
            cand = np.asarray(meta_vector, dtype=np.float32)
            m_norm = np.linalg.norm(cand)
            if m_norm > 0:
                m_arr = cand / m_norm

        with self._lock:
            self._records[image_id] = VectorRecord(
                image_id=image_id,
                vision_vector=v_arr,
                meta_vector=m_arr,
                metadata_text=metadata_text.strip(),
            )

    def remove(self, image_id: str) -> bool:
        with self._lock:
            return self._records.pop(image_id, None) is not None

    def clear(self) -> None:
        with self._lock:
            self._records.clear()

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
        q_norm = np.linalg.norm(q_arr)
        if q_norm == 0:
            return 0, []
        q_arr = q_arr / q_norm

        norm_subs: list[np.ndarray] = []
        if sub_query_vectors and len(sub_query_vectors) >= 2:
            for sv in sub_query_vectors:
                s_arr = np.asarray(sv, dtype=np.float32)
                s_norm = np.linalg.norm(s_arr)
                if s_norm > 0 and s_arr.shape == q_arr.shape:
                    norm_subs.append(s_arr / s_norm)

        with self._lock:
            if candidate_ids is not None:
                allowed = set(candidate_ids)
                items = [rec for img_id, rec in self._records.items() if img_id in allowed]
            else:
                items = list(self._records.values())

        if not items:
            return 0, []

        vision_matrix = np.stack([item.vision_vector for item in items], axis=0)
        full_vision_scores = vision_matrix @ q_arr

        # Nếu truy vấn có >= 2 thuộc tính: kết hợp câu đầy đủ + phép hội mờ (min over sub-attributes)
        if len(norm_subs) >= 2:
            sub_vision_stack = np.stack([vision_matrix @ sv for sv in norm_subs], axis=0)
            min_sub_vision = np.min(sub_vision_stack, axis=0)
            vision_scores = 0.40 * full_vision_scores + 0.60 * min_sub_vision
        else:
            vision_scores = full_vision_scores

        # Tính điểm nhánh metadata (Dense SigLIP Text + Sparse Multi-Attribute Recall)
        clauses = sub_clauses or []
        raw_meta_scores: list[float | None] = []
        raw_lex_scores: list[float] = []
        valid_meta_vals: list[float] = []
        for item in items:
            dense_m: float | None = None
            if item.meta_vector is not None and item.meta_vector.shape == q_arr.shape:
                full_meta = float(np.dot(item.meta_vector, q_arr))
                if len(norm_subs) >= 2:
                    min_sub_meta = min(float(np.dot(item.meta_vector, sv)) for sv in norm_subs)
                    dense_m = 0.40 * full_meta + 0.60 * min_sub_meta
                else:
                    dense_m = full_meta

            lex_m = _clause_lexical_score(query_text, clauses, item.metadata_text) if item.metadata_text else None
            raw_lex_scores.append(float(lex_m) if lex_m is not None else 0.0)
            if dense_m is not None and lex_m is not None:
                m_val = 0.35 * dense_m + 0.65 * lex_m
            elif dense_m is not None:
                m_val = dense_m
            elif lex_m is not None:
                m_val = lex_m
            else:
                m_val = None

            raw_meta_scores.append(m_val)
            if m_val is not None:
                valid_meta_vals.append(m_val)

        # Khử chênh lệch thang đo (modality gap) giữa cross-modal (ảnh-chữ ~0.0-0.15)
        # và intra-modal (chữ-chữ ~0.5-0.95) bằng chuẩn hóa z-score -> logistic khi trộn hybrid
        def _z_norm(arr: np.ndarray) -> np.ndarray:
            if arr.size < 2:
                return np.zeros_like(arr, dtype=np.float32)
            std = float(np.std(arr))
            if std < 1e-6:
                return np.zeros_like(arr, dtype=np.float32)
            return (arr - float(np.mean(arr))) / std

        v_z = _z_norm(vision_scores)
        if len(valid_meta_vals) >= 2:
            m_mean = float(np.mean(valid_meta_vals))
            m_std = float(np.std(valid_meta_vals))
        else:
            m_mean, m_std = 0.0, 0.0

        # Tính điểm phạt phủ định nếu truy vấn có mệnh đề "không có <thuộc tính>"
        neg_clauses = [c for c in (negated_clauses or []) if c.strip()]
        norm_negs: list[np.ndarray] = []
        if negated_vectors:
            for nv in negated_vectors:
                n_arr = np.asarray(nv, dtype=np.float32)
                n_norm = np.linalg.norm(n_arr)
                if n_norm > 0 and n_arr.shape == q_arr.shape:
                    norm_negs.append(n_arr / n_norm)

        neg_vision_max = np.zeros((len(items),), dtype=np.float32)
        if norm_negs:
            neg_stack = np.stack([vision_matrix @ nv for nv in norm_negs], axis=0)
            neg_vision_max = np.max(neg_stack, axis=0)
        neg_v_z = _z_norm(neg_vision_max) if norm_negs else np.zeros((len(items),), dtype=np.float32)

        scored: list[dict] = []
        for idx, item in enumerate(items):
            v_score = float(vision_scores[idx])
            siglip_prob = float(prob_fn(float(full_vision_scores[idx])))
            m_score = raw_meta_scores[idx]

            # Áp dụng phạt phủ định khi ảnh chứa thuộc tính người dùng muốn loại trừ
            neg_lex = 0.0
            if neg_clauses and item.metadata_text:
                neg_lex = max(_clause_lexical_score(nc, [], item.metadata_text) for nc in neg_clauses)

            used_hybrid_sigmoid = False
            if mode == "vision_only":
                total = v_score - (0.35 * max(0.0, float(neg_vision_max[idx])) if norm_negs else 0.0)
            elif mode == "meta_only":
                total = (m_score if m_score is not None else -1.0) - 0.50 * neg_lex
            else:  # hybrid (trộn trên thang chuẩn hóa để tránh nhánh text-text lấn át nhánh ảnh-chữ)
                if m_score is not None and m_std >= 1e-6 and len(items) >= 2:
                    m_z = (m_score - m_mean) / m_std
                    combined_z = alpha * float(v_z[idx]) + (1.0 - alpha) * m_z
                    if norm_negs or neg_clauses:
                        neg_penalty_z = 0.65 * max(0.0, float(neg_v_z[idx])) + 1.40 * neg_lex
                        combined_z -= neg_penalty_z
                    total = float(1.0 / (1.0 + np.exp(-combined_z)))
                    used_hybrid_sigmoid = True
                elif m_score is not None:
                    total = alpha * v_score + (1.0 - alpha) * m_score - 0.45 * neg_lex
                else:
                    total = v_score - (0.35 * max(0.0, float(neg_vision_max[idx])) if norm_negs else 0.0)

            if apply_threshold:
                # Ngưỡng lọc luôn dựa trên điểm thị giác/metadata gốc và điểm hybrid tổng hợp để loại ảnh không liên quan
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
                        # Với bộ sưu tập rất nhỏ (vd N=2..4), z-score tối đa bị chặn trên bởi sqrt(N-1)
                        max_possible_cap = 1.0 / (1.0 + math.exp(-0.85 * math.sqrt(max(1, len(items) - 1))))
                        effective_hybrid_min = min(min_hybrid_score, max_possible_cap)
                        # Nếu ảnh khớp trực tiếp 100% từ khóa (vd 'phòng' trên kho 510 ảnh có >120 phòng -> z-score tự nhiên thấp hơn 1.73),
                        # vẫn giữ kết quả khi không bị phạt phủ định và điểm tổng hợp trên mức trung bình.
                        exact_lex_keep = (raw_lex_scores[idx] >= 0.90 and neg_lex < 0.20 and total >= 0.58)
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
        """Tìm các ảnh tương tự về mặt thị giác (Image-to-Image cosine similarity trên vector SigLIP)."""
        with self._lock:
            src = self._records.get(source_image_id)
            if src is None:
                return 0, []
            if candidate_ids is not None:
                allowed = set(candidate_ids)
                items = [
                    rec
                    for img_id, rec in self._records.items()
                    if img_id in allowed and img_id != source_image_id
                ]
            else:
                items = [
                    rec
                    for img_id, rec in self._records.items()
                    if img_id != source_image_id
                ]

        if not items:
            return 0, []

        vision_matrix = np.stack([item.vision_vector for item in items], axis=0)
        sims = vision_matrix @ src.vision_vector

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
        """Tìm các ảnh giống nhất trong kho bằng vector ảnh tải lên (Reverse Image Search)."""
        q_arr = np.asarray(query_vector, dtype=np.float32)
        q_norm = np.linalg.norm(q_arr)
        if q_norm > 0:
            q_arr = q_arr / q_norm

        with self._lock:
            if candidate_ids is not None:
                allowed = set(candidate_ids)
                items = [rec for img_id, rec in self._records.items() if img_id in allowed]
            else:
                items = list(self._records.values())

        if not items:
            return 0, []

        vision_matrix = np.stack([item.vision_vector for item in items], axis=0)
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
