"""Bộ nhớ đệm LRU an toàn đa luồng cho vector nhúng văn bản (không phụ thuộc PyTorch/Pillow)."""

from __future__ import annotations

from collections import OrderedDict
import threading

import numpy as np


class TextEmbeddingCache:
    """LRU cache lưu vector NumPy chỉ-đọc theo chuỗi văn bản đã chuẩn hóa khoảng trắng."""

    def __init__(self, maxsize: int = 1024) -> None:
        self._maxsize: int = max(0, int(maxsize))
        self._store: OrderedDict[str, np.ndarray] = OrderedDict()
        self._lock = threading.RLock()
        self._hits: int = 0
        self._misses: int = 0

    @staticmethod
    def normalize_key(text: str) -> str:
        return " ".join(text.strip().split())

    def get(self, text: str) -> np.ndarray | None:
        if self._maxsize <= 0:
            return None
        key = self.normalize_key(text)
        if not key:
            return None
        with self._lock:
            vec = self._store.get(key)
            if vec is not None:
                self._store.move_to_end(key)
                self._hits += 1
                return vec
            self._misses += 1
            return None

    def put(self, text: str, vec: np.ndarray) -> None:
        if self._maxsize <= 0:
            return
        key = self.normalize_key(text)
        if not key:
            return
        cached = np.asarray(vec, dtype=np.float32).copy()
        cached.setflags(write=False)
        with self._lock:
            self._store[key] = cached
            self._store.move_to_end(key)
            while len(self._store) > self._maxsize:
                self._store.popitem(last=False)

    def clear(self) -> None:
        with self._lock:
            self._store.clear()
            self._hits = 0
            self._misses = 0

    def stats(self) -> dict[str, int]:
        with self._lock:
            return {
                "size": len(self._store),
                "maxsize": self._maxsize,
                "hits": self._hits,
                "misses": self._misses,
            }
