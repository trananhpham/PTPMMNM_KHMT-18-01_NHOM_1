"""Pydantic schemas cho hợp đồng HTTP/JSON giữa ứng dụng PHP và dịch vụ Python."""

from __future__ import annotations

from typing import Literal
from pydantic import BaseModel, Field


class HealthResponse(BaseModel):
    status: str
    model: str
    device: str
    indexed_count: int
    embedding_dim: int
    mongo_bridge_enabled: bool = False


class IndexImageRequest(BaseModel):
    request_id: str | None = Field(default=None, description="Mã yêu cầu theo dõi/chống trùng")
    image_id: str = Field(..., min_length=1, description="Mã ảnh duy nhất từ CSDL")
    image_path: str = Field(..., min_length=1, description="Đường dẫn tuyệt đối hoặc tương đối từ gốc dự án tới tệp ảnh")
    metadata_text: str = Field(default="", description="Tiêu đề và thẻ mô tả phụ trợ của ảnh")


class IndexImageResponse(BaseModel):
    status: Literal["indexed"]
    image_id: str
    model_name: str
    embedding_dim: int
    vision_vector: list[float]
    meta_vector: list[float]
    latency_ms: int


class DeleteImageRequest(BaseModel):
    image_id: str = Field(..., min_length=1)


class DeleteImageResponse(BaseModel):
    status: Literal["removed", "not_found"]
    image_id: str


class ReindexItem(BaseModel):
    image_id: str = Field(..., min_length=1)
    image_path: str = Field(..., min_length=1)
    metadata_text: str = Field(default="")


class ReindexAllRequest(BaseModel):
    items: list[ReindexItem] = Field(default_factory=list)


class ReindexError(BaseModel):
    image_id: str
    error: str


class ReindexResultItem(BaseModel):
    image_id: str
    vision_vector: list[float]
    meta_vector: list[float]


class ReindexAllResponse(BaseModel):
    status: Literal["completed"]
    model_name: str
    embedding_dim: int
    indexed: int
    failed: int
    results: list[ReindexResultItem] = Field(default_factory=list)
    errors: list[ReindexError] = Field(default_factory=list)
    latency_ms: int


class LoadVectorsItem(BaseModel):
    image_id: str
    vision_vector: list[float]
    meta_vector: list[float] = Field(default_factory=list)
    metadata_text: str = Field(default="")


class LoadVectorsRequest(BaseModel):
    items: list[LoadVectorsItem] = Field(default_factory=list)


class LoadVectorsResponse(BaseModel):
    status: Literal["loaded"]
    loaded_count: int


class SearchRequest(BaseModel):
    query: str = Field(..., min_length=1, max_length=500, description="Mô tả tiếng Việt cần tìm")
    candidate_ids: list[str] | None = Field(
        default=None,
        description="Danh sách image_id được phép tìm (ảnh đã công bố từ PHP)",
    )
    top_k: int = Field(default=12, ge=1, le=2000)
    mode: Literal["hybrid", "vision_only", "meta_only"] = Field(default="hybrid")
    alpha: float = Field(default=0.80, ge=0.0, le=1.0)
    min_score: float | None = Field(default=None, ge=-1.0, le=1.0)
    min_hybrid_score: float | None = Field(default=None, ge=0.0, le=1.0)
    apply_threshold: bool = Field(
        default=True,
        description="False khi chạy màn hình Rà soát kết quả để luôn xem được thứ hạng đầy đủ",
    )


class SearchResultItem(BaseModel):
    image_id: str
    score: float
    vision_score: float
    meta_score: float | None = None
    siglip_prob: float


class SearchResponse(BaseModel):
    query: str
    mode: str
    alpha: float
    total_candidates: int
    results: list[SearchResultItem]
    latency_ms: int


class SimilarRequest(BaseModel):
    image_id: str = Field(..., min_length=1, description="Mã ảnh gốc cần tìm các ảnh tương tự")
    candidate_ids: list[str] | None = Field(
        default=None,
        description="Danh sách image_id được phép tìm (ảnh đã công bố từ PHP)",
    )
    top_k: int = Field(default=4, ge=1, le=50)


class SimilarResponse(BaseModel):
    source_image_id: str
    total_candidates: int
    results: list[SearchResultItem]
    latency_ms: int


class SearchByImageRequest(BaseModel):
    image_base64: str = Field(..., min_length=16, description="Dữ liệu ảnh đầu vào mã hóa Base64")
    candidate_ids: list[str] | None = Field(default=None)
    top_k: int = Field(default=12, ge=1, le=60)


class SearchByImageResponse(BaseModel):
    total_candidates: int
    results: list[SearchResultItem]
    latency_ms: int


class CollectionCandidate(BaseModel):
    id: str
    name: str
    description: str = ""


class SuggestTagsRequest(BaseModel):
    image_base64: str = Field(..., min_length=16, description="Dữ liệu ảnh tải lên mã hóa Base64")
    collections: list[CollectionCandidate] = Field(default_factory=list)
    candidate_tags: list[str] = Field(default_factory=list)
    top_k_tags: int = Field(default=8, ge=1, le=15)


class CollectionScoreItem(BaseModel):
    id: str
    name: str
    score: float


class SuggestTagsResponse(BaseModel):
    best_collection_id: str | None = None
    best_collection_name: str | None = None
    collection_scores: list[CollectionScoreItem] = Field(default_factory=list)
    suggested_tags: list[str] = Field(default_factory=list)
    similar_image_ids: list[str] = Field(default_factory=list)
    latency_ms: int
