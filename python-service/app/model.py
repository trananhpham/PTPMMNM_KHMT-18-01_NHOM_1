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
import re
from typing import Any

import numpy as np
from PIL import Image
import torch

from app.config import settings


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
    def __init__(self, model_name: str | None = None) -> None:
        self.model_name = model_name or settings.MODEL_NAME
        self.device = "cuda" if torch.cuda.is_available() else "cpu"
        self.processor = None
        self.model = None
        self.embedding_dim: int = 768
        self.logit_scale: float = math.log(100.0)
        self.logit_bias: float = -10.0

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
        """Mã hóa một danh sách nhãn/từ khóa theo lô (dùng cho zero-shot Auto-Tagging)."""
        self._ensure_loaded()
        cleaned = [" ".join(t.strip().split()) for t in texts]
        if not cleaned:
            return np.zeros((0, self.embedding_dim), dtype=np.float32)
        inputs = self.processor(
            text=cleaned,
            padding="max_length",
            truncation=True,
            return_tensors="pt",
        )
        inputs = {k: v.to(self.device) for k, v in inputs.items()}
        outputs = self.model.get_text_features(**inputs)
        feats = _extract_feature_tensor(outputs)
        feats = feats / feats.norm(p=2, dim=-1, keepdim=True).clamp(min=1e-12)
        return feats.detach().cpu().numpy().astype(np.float32)

    @torch.inference_mode()
    def encode_text(self, text: str) -> np.ndarray:
        self._ensure_loaded()
        cleaned = " ".join(text.strip().split())
        if not cleaned:
            return np.zeros((self.embedding_dim,), dtype=np.float32)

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
        """Tách câu mô tả tiếng Việt đa thuộc tính theo từ nối tự nhiên (có, với, và, kèm, cùng, cả có dấu và không dấu).

        Trả về danh sách mệnh đề con khi phát hiện >= 2 thuộc tính để áp dụng phép hội mờ (Gödel t-norm min),
        giúp chống thiên lệch 1 thuộc tính (single-attribute dominance) trong không gian SigLIP.
        """
        cleaned = " ".join(query.strip().split())
        parts = [
            p.strip(" ,.;:-")
            for p in re.split(
                r"\s+(?:có|co|với|voi|và|va|kèm|kem|cùng|cung)\s+",
                cleaned,
                flags=re.IGNORECASE,
            )
        ]
        parts = [p for p in parts if len(p) >= 3]
        if len(parts) < 2:
            return []
        return parts[:4]

    @staticmethod
    def parse_vietnamese_query(query: str) -> tuple[str, list[str], list[str]]:
        """Tách câu truy vấn tiếng Việt thành (phần khẳng định, các mệnh đề con khẳng định, các mệnh đề phủ định).

        Ví dụ: "phòng máy không có bảng trắng" -> ("phòng máy", [], ["bảng trắng"])
        """
        cleaned = " ".join(query.strip().split())
        neg_parts = re.split(
            r"\s+(?:không\s+có|khong\s+co|chưa\s+có|chua\s+co|không\s+chứa|khong\s+chua)\s+",
            cleaned,
            flags=re.IGNORECASE,
        )
        pos_query = neg_parts[0].strip(" ,.;:-") if neg_parts else cleaned
        negated: list[str] = []
        for raw_neg in neg_parts[1:]:
            for sub in re.split(r"\s+(?:và|va|hoặc|hoac|,)\s+", raw_neg, flags=re.IGNORECASE):
                c = sub.strip(" ,.;:-")
                if len(c) >= 2:
                    negated.append(c)

        effective_pos = pos_query if pos_query else cleaned
        sub_clauses = SigLIPEngine.decompose_vietnamese_attributes(effective_pos)
        return effective_pos, sub_clauses, negated[:3]

