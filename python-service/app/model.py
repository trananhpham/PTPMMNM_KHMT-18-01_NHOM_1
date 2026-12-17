"""Bộ mã hóa Vision-Language sử dụng google/siglip-base-patch16-256-multilingual (Apache-2.0).

Lưu ý kỹ thuật quan trọng theo tài liệu huấn luyện SigLIP:
- Văn bản BẮT BUỘC truyền `padding="max_length"` và `truncation=True` (max_length=64)
  để khớp chính xác phân phối huấn luyện của SigLIP Multilingual.
- Hỗ trợ tương thích cả `transformers` v4 và v5 khi trích xuất tensor từ model output.
"""

from __future__ import annotations

import io
import math
from pathlib import Path
from typing import Any

import numpy as np
from PIL import Image
import torch

from app.config import settings
from app.text_cache import TextEmbeddingCache
from app.vi_text import decompose_vietnamese_attributes, parse_vietnamese_query


def _extract_feature_tensor(output: Any) -> torch.Tensor:
    """Trích tensor 2D (batch, dim) tương thích transformers v4 & v5."""
    if isinstance(output, torch.Tensor):
        return output
    if hasattr(output, "pooler_output") and output.pooler_output is not None:
        return output.pooler_output
    if hasattr(output, "image_embeds") and output.image_embeds is not None:
        return output.image_embeds
    if hasattr(output, "text_embeds") and output.text_embeds is not None:
        return output.text_embeds
    if hasattr(output, "last_hidden_state") and output.last_hidden_state is not None:
        return output.last_hidden_state[:, 0]
    raise TypeError(f"Không trích xuất được tensor đặc trưng từ kiểu: {type(output)}")


class SigLIPEngine:
    def __init__(self, model_name: str | None = None, text_cache_size: int = 1024) -> None:
        self.model_name = model_name or settings.MODEL_NAME
        self.device = "cuda" if torch.cuda.is_available() else "cpu"
        self.processor = None
        self.model = None
        self.embedding_dim: int = 768
        self.logit_scale: float = math.log(100.0)
        self.logit_bias: float = -10.0
        self._text_cache = TextEmbeddingCache(maxsize=text_cache_size)

    def text_cache_stats(self) -> dict[str, int]:
        return self._text_cache.stats()

    def clear_text_cache(self) -> None:
        self._text_cache.clear()

    def _cache_get(self, key: str) -> np.ndarray | None:
        return self._text_cache.get(key)

    def _cache_put(self, key: str, vec: np.ndarray) -> None:
        self._text_cache.put(key, vec)

    def load(self) -> None:
        from transformers import AutoModel, AutoProcessor

        self.processor = AutoProcessor.from_pretrained(self.model_name)
        self.model = AutoModel.from_pretrained(self.model_name)
        self.model.to(self.device)
        self.model.eval()

        # Đọc logit_scale & logit_bias đã học của SigLIP để tính xác suất sigmoid chuẩn
        with torch.no_grad():
            if hasattr(self.model, "logit_scale") and self.model.logit_scale is not None:
                self.logit_scale = float(self.model.logit_scale.detach().cpu().item())
            if hasattr(self.model, "logit_bias") and self.model.logit_bias is not None:
                self.logit_bias = float(self.model.logit_bias.detach().cpu().item())

        cfg = getattr(self.model, "config", None)
        if cfg is not None:
            vision_cfg = getattr(cfg, "vision_config", None)
            if vision_cfg is not None and hasattr(vision_cfg, "hidden_size"):
                self.embedding_dim = int(vision_cfg.hidden_size)

    def _ensure_loaded(self) -> None:
        if self.model is None or self.processor is None:
            self.load()

    def resolve_image_path(self, raw_path: str) -> Path:
        p = Path(raw_path)
        if p.is_absolute() and p.exists():
            return p
        candidate = (settings.PROJECT_ROOT / raw_path).resolve()
        if candidate.exists():
            return candidate
        candidate2 = (settings.PROJECT_ROOT / "php-app" / "public" / raw_path.lstrip("/\\")).resolve()
        if candidate2.exists():
            return candidate2
        raise FileNotFoundError(f"Không tìm thấy tệp ảnh: {raw_path}")

    @torch.inference_mode()
    def encode_image(self, image_path: str) -> np.ndarray:
        self._ensure_loaded()
        resolved = self.resolve_image_path(image_path)
        with Image.open(resolved) as img:
            rgb_img = img.convert("RGB")
            inputs = self.processor(images=rgb_img, return_tensors="pt")
        inputs = {k: v.to(self.device) for k, v in inputs.items()}
        outputs = self.model.get_image_features(**inputs)
        feats = _extract_feature_tensor(outputs)
        feats = feats / feats.norm(p=2, dim=-1, keepdim=True).clamp(min=1e-12)
        vec = feats[0].detach().cpu().numpy().astype(np.float32)
        self.embedding_dim = int(vec.shape[0])
        return vec

    @torch.inference_mode()
    def encode_images_batch(
        self,
        image_paths: list[str],
        batch_size: int = 16,
    ) -> tuple[dict[int, np.ndarray], dict[int, str]]:
        """Mã hóa hàng loạt ảnh theo lô (tăng tốc /reindex-all gấp 2-3x), cách ly lỗi từng tệp ảnh."""
        if not image_paths:
            return {}, {}

        self._ensure_loaded()
        vectors: dict[int, np.ndarray] = {}
        errors: dict[int, str] = {}
        step = max(1, int(batch_size))

        for start in range(0, len(image_paths), step):
            chunk = image_paths[start : start + step]
            valid_indices: list[int] = []
            rgb_images: list[Image.Image] = []

            for offset, raw_path in enumerate(chunk):
                orig_idx = start + offset
                try:
                    resolved = self.resolve_image_path(raw_path)
                    with Image.open(resolved) as img:
                        rgb_images.append(img.convert("RGB"))
                    valid_indices.append(orig_idx)
                except Exception as exc:
                    errors[orig_idx] = str(exc)

            if not rgb_images:
                continue

            try:
                inputs = self.processor(images=rgb_images, return_tensors="pt")
                inputs = {k: v.to(self.device) for k, v in inputs.items()}
                outputs = self.model.get_image_features(**inputs)
                feats = _extract_feature_tensor(outputs)
                feats = feats / feats.norm(p=2, dim=-1, keepdim=True).clamp(min=1e-12)
                mat = feats.detach().cpu().numpy().astype(np.float32)
                if mat.ndim == 2 and mat.shape[0] == len(valid_indices):
                    self.embedding_dim = int(mat.shape[1])
                    for row_i, orig_idx in enumerate(valid_indices):
                        vectors[orig_idx] = mat[row_i]
                else:
                    raise RuntimeError("Kích thước tensor đầu ra batch không khớp.")
            except Exception:
                # Dự phòng an toàn: nếu cả lô lỗi bất thường, chạy lại từng ảnh trong lô để cô lập ảnh hỏng
                for orig_idx in valid_indices:
                    try:
                        vectors[orig_idx] = self.encode_image(image_paths[orig_idx])
                    except Exception as single_exc:
                        errors[orig_idx] = str(single_exc)

        return vectors, errors

    @torch.inference_mode()
    def encode_image_bytes(self, raw_bytes: bytes) -> np.ndarray:
        """Mã hóa trực tiếp ảnh từ bytes trong RAM (dùng cho Reverse Image Search & Auto-Tagging)."""
        self._ensure_loaded()
        with Image.open(io.BytesIO(raw_bytes)) as img:
            rgb_img = img.convert("RGB")
            inputs = self.processor(images=rgb_img, return_tensors="pt")
        inputs = {k: v.to(self.device) for k, v in inputs.items()}
        outputs = self.model.get_image_features(**inputs)
        feats = _extract_feature_tensor(outputs)
        feats = feats / feats.norm(p=2, dim=-1, keepdim=True).clamp(min=1e-12)
        vec = feats[0].detach().cpu().numpy().astype(np.float32)
        self.embedding_dim = int(vec.shape[0])
        return vec

    @torch.inference_mode()
    def encode_texts_batch(self, texts: list[str]) -> np.ndarray:
        """Mã hóa một danh sách nhãn/từ khóa theo lô có tận dụng LRU cache cho từng chuỗi đã gặp."""
        cleaned = [" ".join(t.strip().split()) for t in texts]
        if not cleaned:
            return np.zeros((0, self.embedding_dim), dtype=np.float32)

        results: list[np.ndarray | None] = [None] * len(cleaned)
        missing_keys: list[str] = []
        missing_map: dict[str, list[int]] = {}

        for idx, text in enumerate(cleaned):
            if not text:
                results[idx] = np.zeros((self.embedding_dim,), dtype=np.float32)
                continue
            cached = self._cache_get(text)
            if cached is not None:
                results[idx] = cached
            else:
                if text not in missing_map:
                    missing_keys.append(text)
                    missing_map[text] = []
                missing_map[text].append(idx)

        if missing_keys:
            self._ensure_loaded()
            inputs = self.processor(
                text=missing_keys,
                padding="max_length",
                truncation=True,
                return_tensors="pt",
            )
            inputs = {k: v.to(self.device) for k, v in inputs.items()}
            outputs = self.model.get_text_features(**inputs)
            feats = _extract_feature_tensor(outputs)
            feats = feats / feats.norm(p=2, dim=-1, keepdim=True).clamp(min=1e-12)
            encoded_mat = feats.detach().cpu().numpy().astype(np.float32)
            for row_idx, key in enumerate(missing_keys):
                vec = encoded_mat[row_idx]
                self._cache_put(key, vec)
                for target_idx in missing_map[key]:
                    results[target_idx] = vec

        return np.stack(
            [r if r is not None else np.zeros((self.embedding_dim,), dtype=np.float32) for r in results],
            axis=0,
        ).astype(np.float32)

    @torch.inference_mode()
    def encode_text(self, text: str) -> np.ndarray:
        cleaned = " ".join(text.strip().split())
        if not cleaned:
            return np.zeros((self.embedding_dim,), dtype=np.float32)

        cached = self._cache_get(cleaned)
        if cached is not None:
            return cached

        self._ensure_loaded()
        # SigLIP bắt buộc padding="max_length" (64 tokens)
        inputs = self.processor(
            text=[cleaned],
            padding="max_length",
            truncation=True,
            return_tensors="pt",
        )
        inputs = {k: v.to(self.device) for k, v in inputs.items()}
        outputs = self.model.get_text_features(**inputs)
        feats = _extract_feature_tensor(outputs)
        feats = feats / feats.norm(p=2, dim=-1, keepdim=True).clamp(min=1e-12)
        vec = feats[0].detach().cpu().numpy().astype(np.float32)
        self._cache_put(cleaned, vec)
        return vec

    def compute_siglip_prob(self, cosine_sim: float) -> float:
        """Tính xác suất sigmoid đặc trưng của SigLIP từ cosine similarity."""
        logit = cosine_sim * math.exp(self.logit_scale) + self.logit_bias
        # Tránh tràn số exp
        if logit >= 0:
            z = math.exp(-logit)
            return float(1.0 / (1.0 + z))
        z = math.exp(logit)
        return float(z / (1.0 + z))

    @staticmethod
    def decompose_vietnamese_attributes(query: str) -> list[str]:
        """Ủy quyền sang bộ tách mệnh đề nhận diện dấu tiếng Việt trong app.vi_text."""
        return decompose_vietnamese_attributes(query)

    @staticmethod
    def parse_vietnamese_query(query: str) -> tuple[str, list[str], list[str]]:
        """Ủy quyền sang bộ phân tích câu khẳng định/phủ định trong app.vi_text."""
        return parse_vietnamese_query(query)

