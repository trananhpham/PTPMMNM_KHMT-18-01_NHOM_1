"""Kho lưu chỉ mục vector trong RAM (NumPy) hỗ trợ Hybrid Scoring (Vision + Metadata)."""

from __future__ import annotations

from dataclasses import dataclass
import re
import threading
from typing import Callable

import numpy as np

_WORD_RE = re.compile(r"[^\W_]+", flags=re.UNICODE)


def _tokenize_vi(text: str) -> set[str]:
    return set(_WORD_RE.findall(text.lower()))


def _clause_lexical_score(query: str, sub_clauses: list[str], meta_text: str) -> float:
    """Tính độ phủ từ vựng đa thuộc tính (Sparse Attribute Recall + Gödel t-norm min)."""
    if not meta_text.strip():
        return 0.0
    doc_tokens = _tokenize_vi(meta_text)
    if not doc_tokens:
        return 0.0

    q_tokens = _tokenize_vi(query)
    full_recall = (len(q_tokens & doc_tokens) / len(q_tokens)) if q_tokens else 0.0

    if len(sub_clauses) >= 2:
        clause_recalls: list[float] = []
        for clause in sub_clauses:
            c_tokens = _tokenize_vi(clause)
            if c_tokens:
                clause_recalls.append(len(c_tokens & doc_tokens) / len(c_tokens))
        if clause_recalls:
            min_recall = min(clause_recalls)
            mean_recall = sum(clause_recalls) / len(clause_recalls)
            return 0.25 * full_recall + 0.25 * mean_recall + 0.50 * min_recall

    return full_recall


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
        candidate_ids: list[str] | None = None,
        top_k: int = 12,
        mode: str = "hybrid",
        alpha: float = 0.65,
        min_score: float = 0.04,
        min_siglip_prob: float = 0.003,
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

        scored: list[dict] = []
        for idx, item in enumerate(items):
            v_score = float(vision_scores[idx])
            siglip_prob = float(prob_fn(float(full_vision_scores[idx])))
            m_score = raw_meta_scores[idx]

            if mode == "vision_only":
                total = v_score
            elif mode == "meta_only":
                total = m_score if m_score is not None else -1.0
            else:  # hybrid (trộn trên thang chuẩn hóa để tránh nhánh text-text lấn át nhánh ảnh-chữ)
                if m_score is not None and m_std >= 1e-6 and len(items) >= 2:
                    m_z = (m_score - m_mean) / m_std
                    combined_z = alpha * float(v_z[idx]) + (1.0 - alpha) * m_z
                    total = float(1.0 / (1.0 + np.exp(-combined_z)))
                elif m_score is not None:
                    total = alpha * v_score + (1.0 - alpha) * m_score
                else:
                    total = v_score

            if apply_threshold:
                # Ngưỡng lọc luôn dựa trên điểm thị giác/metadata gốc để không kéo ảnh không liên quan lên cao
                if mode == "vision_only":
                    if v_score < min_score and siglip_prob < min_siglip_prob:
                        continue
                elif mode == "meta_only":
                    if m_score is None or m_score < min_score:
                        continue
                else:
                    if float(full_vision_scores[idx]) < min_score and siglip_prob < min_siglip_prob:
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
