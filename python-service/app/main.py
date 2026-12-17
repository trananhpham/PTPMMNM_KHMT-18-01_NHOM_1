"""Dịch vụ Python FastAPI: Trích xuất đặc trưng & Xếp hạng ảnh theo mô tả tiếng Việt."""

from __future__ import annotations

from contextlib import asynccontextmanager
import base64
import binascii
import hmac
import json
import logging
import re
import time

from fastapi import Depends, FastAPI, Header, HTTPException
import numpy as np

from app.config import settings
from app.index_store import VectorIndexStore
from app.model import SigLIPEngine
from app.schemas import (
    CollectionScoreItem,
    DeleteImageRequest,
    DeleteImageResponse,
    HealthResponse,
    IndexImageRequest,
    IndexImageResponse,
    LoadVectorsRequest,
    LoadVectorsResponse,
    ReindexAllRequest,
    ReindexAllResponse,
    ReindexError,
    ReindexResultItem,
    SearchByImageRequest,
    SearchByImageResponse,
    SearchRequest,
    SearchResponse,
    SearchResultItem,
    SimilarRequest,
    SimilarResponse,
    SuggestTagsRequest,
    SuggestTagsResponse,
)

logging.basicConfig(level=logging.INFO, format="[%(asctime)s] %(levelname)s %(message)s")
logger = logging.getLogger("siglip-service")

engine = SigLIPEngine(settings.MODEL_NAME)
store = VectorIndexStore()
mongo_bridge = None


def _bootstrap_vectors_from_mongo() -> None:
    if mongo_bridge is None:
        return
    try:
        rows = mongo_bridge.load_all_embeddings()
        img_docs = list(mongo_bridge.db["images"].find({}, {"_id": 0, "id": 1, "title": 1, "description_tags": 1}))
        meta_by_id = {
            str(d["id"]): ". ".join(
                p for p in [str(d.get("title", "")).strip(), str(d.get("description_tags", "")).strip()] if p
            )
            for d in img_docs
            if d.get("id")
        }
        batch_items = []
        for row in rows:
            img_id = row.get("image_id")
            v_vec = row.get("vision_vector")
            m_vec = row.get("meta_vector")
            if isinstance(v_vec, str):
                v_vec = json.loads(v_vec)
            if isinstance(m_vec, str):
                m_vec = json.loads(m_vec)
            if img_id and v_vec:
                batch_items.append((img_id, v_vec, m_vec if m_vec else None, meta_by_id.get(str(img_id), "")))
        loaded = store.bulk_load(batch_items, clear_first=True)
        logger.info("Đã nạp sẵn %d vector đặc trưng từ MongoDB vào RAM (đã tiền tính ma trận & BM25 IDF).", loaded)
    except Exception as exc:
        logger.warning("Không thể nạp sẵn vector từ MongoDB lúc khởi động: %s", exc)


@asynccontextmanager
async def lifespan(_app: FastAPI):
    logger.info("Đang nạp mô hình %s trên thiết bị %s...", engine.model_name, engine.device)
    t0 = time.perf_counter()
    engine.load()
    logger.info("Nạp mô hình hoàn tất trong %.2fs (dim=%d).", time.perf_counter() - t0, engine.embedding_dim)
    _bootstrap_vectors_from_mongo()
    yield


app = FastAPI(
    title="Vietnamese Image Retrieval AI Service (SigLIP Multilingual)",
    version="1.0.0",
    description="Dịch vụ HTTP/JSON cho Đề tài 21 FIT4111 sử dụng google/siglip-base-patch16-256-multilingual.",
    lifespan=lifespan,
)

# Chỉ gắn MongoDB dev bridge khi DB_DRIVER=mongodb
if settings.DB_DRIVER == "mongodb" and settings.MONGODB_URI:
    from app.mongo_bridge import MongoBridge, build_mongo_router

    try:
        mongo_bridge = MongoBridge(settings.MONGODB_URI, settings.MONGODB_DB)
        app.include_router(build_mongo_router(mongo_bridge))
        logger.info("MongoDB temporary dev bridge đã bật cho DB '%s'.", settings.MONGODB_DB)
    except Exception as exc:
        logger.error("Không thể khởi tạo MongoDB bridge: %s", exc)
        mongo_bridge = None


def verify_internal_token(x_internal_token: str | None = Header(default=None, alias="X-Internal-Token")) -> None:
    """Bảo vệ các endpoint ghi/đồng bộ chỉ mục khi INTERNAL_API_TOKEN được cấu hình trong .env."""
    expected = settings.INTERNAL_API_TOKEN
    if expected and not hmac.compare_digest(x_internal_token or "", expected):
        raise HTTPException(status_code=403, detail="Thiếu hoặc sai mã xác thực nội bộ (X-Internal-Token).")


@app.get("/health", response_model=HealthResponse)
def health():
    return HealthResponse(
        status="ok",
        model=engine.model_name,
        device=engine.device,
        indexed_count=store.count,
        embedding_dim=engine.embedding_dim,
        mongo_bridge_enabled=mongo_bridge is not None,
    )


@app.post("/index-image", response_model=IndexImageResponse, dependencies=[Depends(verify_internal_token)])
def index_image(req: IndexImageRequest):
    t0 = time.perf_counter()
    try:
        v_vec = engine.encode_image(req.image_path)
    except FileNotFoundError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except Exception as exc:
        raise HTTPException(status_code=422, detail=f"Lỗi đọc hoặc mã hóa ảnh: {exc}") from exc

    m_list: list[float] = []
    m_vec = None
    if req.metadata_text and req.metadata_text.strip():
        m_vec = engine.encode_text(req.metadata_text)
        m_list = m_vec.tolist()

    store.upsert(req.image_id, v_vec, m_vec, req.metadata_text)
    latency_ms = int((time.perf_counter() - t0) * 1000)

    return IndexImageResponse(
        status="indexed",
        image_id=req.image_id,
        model_name=engine.model_name,
        embedding_dim=len(v_vec),
        vision_vector=v_vec.tolist(),
        meta_vector=m_list,
        latency_ms=latency_ms,
    )


@app.post("/delete-image", response_model=DeleteImageResponse, dependencies=[Depends(verify_internal_token)])
def delete_image(req: DeleteImageRequest):
    removed = store.remove(req.image_id)
    return DeleteImageResponse(
        status="removed" if removed else "not_found",
        image_id=req.image_id,
    )


@app.post("/load-vectors", response_model=LoadVectorsResponse, dependencies=[Depends(verify_internal_token)])
def load_vectors(req: LoadVectorsRequest):
    """Nạp nhanh vector đã lưu trong CSDL (PostgreSQL/MySQL) vào RAM mà không cần encode lại."""
    batch_items = [
        (
            item.image_id,
            item.vision_vector,
            item.meta_vector if item.meta_vector else None,
            item.metadata_text,
        )
        for item in req.items
    ]
    loaded = store.bulk_load(batch_items, clear_first=True)
    return LoadVectorsResponse(status="loaded", loaded_count=loaded)


@app.post("/reindex-all", response_model=ReindexAllResponse, dependencies=[Depends(verify_internal_token)])
def reindex_all(req: ReindexAllRequest):
    """Lập chỉ mục lại toàn kho theo lô (Batch Image + Batch Text + 1 lần bulk_load) để tối ưu tốc độ CPU/GPU."""
    t0 = time.perf_counter()
    if not req.items:
        store.clear()
        return ReindexAllResponse(
            status="completed",
            model_name=engine.model_name,
            embedding_dim=engine.embedding_dim,
            indexed=0,
            failed=0,
            results=[],
            errors=[],
            latency_ms=int((time.perf_counter() - t0) * 1000),
        )

    # 1. Mã hóa hình ảnh theo lô (cô lập lỗi từng ảnh hỏng nếu có)
    image_paths = [item.image_path for item in req.items]
    v_vecs, v_errors = engine.encode_images_batch(image_paths, batch_size=16)

    # 2. Mã hóa toàn bộ metadata không rỗng theo lô (tận dụng LRU cache)
    meta_indices: list[int] = []
    meta_texts: list[str] = []
    for idx, item in enumerate(req.items):
        if idx in v_vecs and item.metadata_text.strip():
            meta_indices.append(idx)
            meta_texts.append(item.metadata_text)

    m_vecs: dict[int, np.ndarray] = {}
    if meta_texts:
        for start in range(0, len(meta_texts), 64):
            chunk_texts = meta_texts[start : start + 64]
            chunk_indices = meta_indices[start : start + 64]
            encoded_m = engine.encode_texts_batch(chunk_texts)
            for row_i, orig_idx in enumerate(chunk_indices):
                m_vecs[orig_idx] = encoded_m[row_i]

    # 3. Nạp vào VectorIndexStore đúng 1 lần (xây ma trận NumPy & BM25 IDF một lần duy nhất)
    batch_items: list[tuple[str, np.ndarray, np.ndarray | None, str]] = []
    results: list[ReindexResultItem] = []
    errors: list[ReindexError] = []

    for idx, item in enumerate(req.items):
        if idx in v_errors or idx not in v_vecs:
            errors.append(ReindexError(image_id=item.image_id, error=v_errors.get(idx, "Không thể mã hóa ảnh")))
            continue
        v_vec = v_vecs[idx]
        m_vec = m_vecs.get(idx)
        batch_items.append((item.image_id, v_vec, m_vec, item.metadata_text))
        results.append(
            ReindexResultItem(
                image_id=item.image_id,
                vision_vector=v_vec.tolist(),
                meta_vector=m_vec.tolist() if m_vec is not None else [],
            )
        )

    store.bulk_load(batch_items, clear_first=True)
    latency_ms = int((time.perf_counter() - t0) * 1000)
    return ReindexAllResponse(
        status="completed",
        model_name=engine.model_name,
        embedding_dim=engine.embedding_dim,
        indexed=len(results),
        failed=len(errors),
        results=results,
        errors=errors,
        latency_ms=latency_ms,
    )


@app.post("/search", response_model=SearchResponse)
def search(req: SearchRequest):
    t0 = time.perf_counter()
    cleaned_query = req.query.strip()
    if not cleaned_query:
        raise HTTPException(status_code=400, detail="Câu mô tả không được để trống.")

    pos_query, sub_clauses, negated_clauses = engine.parse_vietnamese_query(cleaned_query)
    # Mã hóa gộp 1 lô (tận dụng LRU cache cho từng mệnh đề đã gặp -> tăng tốc cả cold & warm query)
    texts_to_encode = [pos_query]
    if len(sub_clauses) >= 2:
        texts_to_encode.extend(sub_clauses)
    if negated_clauses:
        texts_to_encode.extend(negated_clauses)
    encoded_batch = engine.encode_texts_batch(texts_to_encode)

    q_vec = encoded_batch[0]
    offset = 1
    sub_vecs = None
    if len(sub_clauses) >= 2:
        sub_vecs = [encoded_batch[offset + i] for i in range(len(sub_clauses))]
        offset += len(sub_clauses)
    neg_vecs = None
    if negated_clauses:
        neg_vecs = [encoded_batch[offset + i] for i in range(len(negated_clauses))]
    min_score = req.min_score if req.min_score is not None else settings.MIN_SCORE
    min_hybrid_score = req.min_hybrid_score if req.min_hybrid_score is not None else settings.MIN_HYBRID_SCORE

    total_candidates, raw_results = store.search(
        query_vector=q_vec,
        prob_fn=engine.compute_siglip_prob,
        query_text=pos_query,
        sub_clauses=sub_clauses,
        sub_query_vectors=sub_vecs,
        negated_clauses=negated_clauses,
        negated_vectors=neg_vecs,
        candidate_ids=req.candidate_ids,
        top_k=req.top_k,
        mode=req.mode,
        alpha=req.alpha,
        min_score=min_score,
        min_siglip_prob=settings.MIN_SIGLIP_PROB,
        min_hybrid_score=min_hybrid_score,
        apply_threshold=req.apply_threshold,
    )

    latency_ms = int((time.perf_counter() - t0) * 1000)
    return SearchResponse(
        query=cleaned_query,
        mode=req.mode,
        alpha=req.alpha,
        total_candidates=total_candidates,
        results=[SearchResultItem(**r) for r in raw_results],
        latency_ms=latency_ms,
    )


@app.post("/similar", response_model=SimilarResponse)
def similar_images(req: SimilarRequest):
    t0 = time.perf_counter()
    total_candidates, raw_results = store.find_similar(
        source_image_id=req.image_id,
        prob_fn=engine.compute_siglip_prob,
        candidate_ids=req.candidate_ids,
        top_k=req.top_k,
    )
    latency_ms = int((time.perf_counter() - t0) * 1000)
    return SimilarResponse(
        source_image_id=req.image_id,
        total_candidates=total_candidates,
        results=[SearchResultItem(**r) for r in raw_results],
        latency_ms=latency_ms,
    )


def _decode_base64_image(raw_b64: str) -> bytes:
    cleaned = raw_b64.strip()
    if "," in cleaned and cleaned.lower().startswith("data:"):
        cleaned = cleaned.split(",", 1)[1]
    try:
        raw = base64.b64decode(cleaned, validate=True)
    except (binascii.Error, ValueError) as exc:
        raise HTTPException(status_code=422, detail=f"Dữ liệu ảnh Base64 không hợp lệ: {exc}") from exc
    if len(raw) < 32:
        raise HTTPException(status_code=422, detail="Tệp ảnh quá nhỏ hoặc rỗng.")
    if len(raw) > 8 * 1024 * 1024:
        raise HTTPException(status_code=413, detail="Ảnh vượt quá giới hạn 8 MB.")
    return raw


@app.post("/search-by-image", response_model=SearchByImageResponse, dependencies=[Depends(verify_internal_token)])
def search_by_image(req: SearchByImageRequest):
    """Tìm kiếm ngược bằng hình ảnh tải lên (Reverse Image Search bằng SigLIP 768D)."""
    t0 = time.perf_counter()
    raw_bytes = _decode_base64_image(req.image_base64)
    try:
        q_vec = engine.encode_image_bytes(raw_bytes)
    except Exception as exc:
        raise HTTPException(status_code=422, detail=f"Không thể đọc tệp ảnh hợp lệ: {exc}") from exc

    total_candidates, raw_results = store.find_similar_by_vector(
        query_vector=q_vec,
        prob_fn=engine.compute_siglip_prob,
        candidate_ids=req.candidate_ids,
        top_k=req.top_k,
    )
    latency_ms = int((time.perf_counter() - t0) * 1000)
    return SearchByImageResponse(
        total_candidates=total_candidates,
        results=[
            SearchResultItem(
                image_id=r["image_id"],
                score=r["score"],
                vision_score=r["vision_score"],
                meta_score=r["meta_score"],
                siglip_prob=r["siglip_prob"],
            )
            for r in raw_results
        ],
        latency_ms=latency_ms,
    )


@app.post("/suggest-tags-for-image", response_model=SuggestTagsResponse, dependencies=[Depends(verify_internal_token)])
def suggest_tags_for_image(req: SuggestTagsRequest):
    """Zero-shot Auto-Tagging & phân loại Bộ sưu tập tự động bằng SigLIP khi quản trị viên tải ảnh mới."""
    t0 = time.perf_counter()
    raw_bytes = _decode_base64_image(req.image_base64)
    try:
        img_vec = engine.encode_image_bytes(raw_bytes)
    except Exception as exc:
        raise HTTPException(status_code=422, detail=f"Không thể đọc tệp ảnh hợp lệ: {exc}") from exc

    # 1. Phân loại Bộ sưu tập bằng zero-shot text-image matching
    col_scores: list[CollectionScoreItem] = []
    if req.collections:
        col_prompts = [
            f"ảnh chụp chủ đề {c.name}" + (f", {c.description}" if c.description.strip() else "")
            for c in req.collections
        ]
        col_mat = engine.encode_texts_batch(col_prompts)
        sims = (col_mat @ img_vec).tolist()
        for col, sc in zip(req.collections, sims):
            col_scores.append(CollectionScoreItem(id=col.id, name=col.name, score=round(float(sc), 5)))
        col_scores.sort(key=lambda x: x.score, reverse=True)

    # 2. Lấy thêm ngữ cảnh từ 3 ảnh gần nhất về mặt thị giác trong kho 510 ảnh
    _, nearest = store.find_similar_by_vector(
        query_vector=img_vec,
        prob_fn=engine.compute_siglip_prob,
        candidate_ids=None,
        top_k=3,
    )
    similar_ids = [r["image_id"] for r in nearest]

    # Gom ứng viên thẻ từ candidate_tags + thẻ của top-3 ảnh tương đồng thị giác
    tag_pool: list[str] = []
    seen_low: set[str] = set()
    for r in nearest:
        meta = str(r.get("metadata_text") or "")
        if ". " in meta:
            meta = meta.split(". ", 1)[1]
        for part in re.split(r"[,;.|]+", meta):
            t = part.strip()
            if 2 <= len(t) <= 45 and t.lower() not in seen_low:
                seen_low.add(t.lower())
                tag_pool.append(t)
    for t_raw in req.candidate_tags[:64]:
        t = t_raw.strip()
        if 2 <= len(t) <= 45 and t.lower() not in seen_low:
            seen_low.add(t.lower())
            tag_pool.append(t)

    suggested_tags: list[str] = []
    if tag_pool:
        capped_pool = tag_pool[:72]
        tag_mat = engine.encode_texts_batch(capped_pool)
        tag_sims = (tag_mat @ img_vec).tolist()
        ranked_tags = sorted(zip(capped_pool, tag_sims), key=lambda x: x[1], reverse=True)
        suggested_tags = [t for t, _ in ranked_tags[: req.top_k_tags]]

    best_col = col_scores[0] if col_scores else None
    latency_ms = int((time.perf_counter() - t0) * 1000)
    return SuggestTagsResponse(
        best_collection_id=best_col.id if best_col else None,
        best_collection_name=best_col.name if best_col else None,
        collection_scores=col_scores[:4],
        suggested_tags=suggested_tags,
        similar_image_ids=similar_ids,
        latency_ms=latency_ms,
    )
