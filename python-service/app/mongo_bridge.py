"""Internal MongoDB Bridge (chỉ dùng tạm khi DB_DRIVER=mongodb trong giai đoạn phát triển).

Khi chuyển sang PostgreSQL/MySQL (`DB_DRIVER=pgsql` hoặc `mysql`), PHP giao tiếp trực tiếp
qua PDO và module này hoàn toàn không được kích hoạt.
"""

from __future__ import annotations

from typing import Any
from fastapi import APIRouter, Depends, Header, HTTPException
import hmac
from pydantic import BaseModel, Field
from pymongo import ASCENDING, DESCENDING, MongoClient

from app.config import settings

ALLOWED_COLLECTIONS = {
    "users",
    "collections",
    "images",
    "image_embeddings",
    "eval_queries",
    "eval_query_targets",
    "search_logs",
}


class MongoFindRequest(BaseModel):
    collection: str
    filter: dict[str, Any] = Field(default_factory=dict)
    sort: list[tuple[str, int]] | None = None
    skip: int | None = None
    limit: int | None = None
    projection: dict[str, int] | None = None


class MongoInsertRequest(BaseModel):
    collection: str
    document: dict[str, Any]


class MongoUpsertRequest(BaseModel):
    collection: str
    filter: dict[str, Any]
    document: dict[str, Any]


class MongoUpdateRequest(BaseModel):
    collection: str
    filter: dict[str, Any]
    update: dict[str, Any]


class MongoDeleteRequest(BaseModel):
    collection: str
    filter: dict[str, Any]


class MongoCountRequest(BaseModel):
    collection: str
    filter: dict[str, Any] = Field(default_factory=dict)


class MongoBridge:
    def __init__(self, uri: str, db_name: str) -> None:
        self.client = MongoClient(uri, serverSelectionTimeoutMS=8000)
        self.db = self.client[db_name]
        self._ensure_indexes()

    def _ensure_indexes(self) -> None:
        self.db["users"].create_index([("username", ASCENDING)], unique=True)
        self.db["collections"].create_index([("slug", ASCENDING)], unique=True)
        self.db["images"].create_index([("file_sha256", ASCENDING)], unique=True)
        self.db["images"].create_index([("collection_id", ASCENDING), ("status", ASCENDING)])
        self.db["image_embeddings"].create_index([("image_id", ASCENDING)], unique=True)
        self.db["eval_query_targets"].create_index(
            [("query_id", ASCENDING), ("image_id", ASCENDING)], unique=True
        )
        self.db["search_logs"].create_index([("created_at", DESCENDING)])
        self.db["search_logs"].create_index([("search_type", ASCENDING), ("result_count", ASCENDING)])

    def _col(self, name: str):
        if name not in ALLOWED_COLLECTIONS:
            raise HTTPException(status_code=400, detail=f"Collection không hợp lệ: {name}")
        return self.db[name]

    @staticmethod
    def _clean(doc: dict[str, Any] | None) -> dict[str, Any] | None:
        if doc is None:
            return None
        doc.pop("_id", None)
        return doc

    def find_all(self, req: MongoFindRequest) -> list[dict[str, Any]]:
        col = self._col(req.collection)
        proj = dict(req.projection) if req.projection else {}
        proj["_id"] = 0
        cursor = col.find(req.filter, proj)
        if req.sort:
            sort_spec = [(k, DESCENDING if d < 0 else ASCENDING) for k, d in req.sort]
            cursor = cursor.sort(sort_spec)
        if req.skip is not None and req.skip > 0:
            cursor = cursor.skip(req.skip)
        if req.limit is not None and req.limit > 0:
            cursor = cursor.limit(req.limit)
        return list(cursor)

    def find_one(self, req: MongoFindRequest) -> dict[str, Any] | None:
        col = self._col(req.collection)
        proj = dict(req.projection) if req.projection else {}
        proj["_id"] = 0
        return col.find_one(req.filter, proj)

    def insert_one(self, req: MongoInsertRequest) -> dict[str, Any]:
        col = self._col(req.collection)
        doc = dict(req.document)
        try:
            col.insert_one(doc)
        except Exception as exc:
            raise HTTPException(status_code=409, detail=f"Lỗi ghi MongoDB: {exc}") from exc
        doc.pop("_id", None)
        return doc

    def upsert_one(self, req: MongoUpsertRequest) -> dict[str, Any]:
        col = self._col(req.collection)
        doc = dict(req.document)
        doc.pop("_id", None)
        col.update_one(req.filter, {"$set": doc}, upsert=True)
        return doc

    def update_one(self, req: MongoUpdateRequest) -> int:
        col = self._col(req.collection)
        res = col.update_one(req.filter, {"$set": req.update})
        return int(res.modified_count)

    def delete_many(self, req: MongoDeleteRequest) -> int:
        col = self._col(req.collection)
        res = col.delete_many(req.filter)
        return int(res.deleted_count)

    def count(self, req: MongoCountRequest) -> int:
        col = self._col(req.collection)
        return int(col.count_documents(req.filter))

    def load_all_embeddings(self) -> list[dict[str, Any]]:
        return list(self.db["image_embeddings"].find({}, {"_id": 0}))


def _verify_mongo_token(x_internal_token: str | None = Header(default=None, alias="X-Internal-Token")) -> None:
    expected = settings.INTERNAL_API_TOKEN
    if expected and not hmac.compare_digest(x_internal_token or "", expected):
        raise HTTPException(status_code=403, detail="Thiếu hoặc sai X-Internal-Token cho MongoDB bridge.")


def build_mongo_router(bridge: MongoBridge) -> APIRouter:
    router = APIRouter(
        prefix="/_internal/mongo",
        tags=["internal-mongo-dev"],
        dependencies=[Depends(_verify_mongo_token)],
    )

    @router.get("/ping")
    def ping():
        bridge.client.admin.command("ping")
        return {"status": "ok", "db": settings.MONGODB_DB}

    @router.post("/find")
    def find_all(req: MongoFindRequest):
        return {"items": bridge.find_all(req)}

    @router.post("/find-one")
    def find_one(req: MongoFindRequest):
        return {"item": bridge.find_one(req)}

    @router.post("/insert")
    def insert_one(req: MongoInsertRequest):
        return {"item": bridge.insert_one(req)}

    @router.post("/upsert")
    def upsert_one(req: MongoUpsertRequest):
        return {"item": bridge.upsert_one(req)}

    @router.post("/update")
    def update_one(req: MongoUpdateRequest):
        return {"modified": bridge.update_one(req)}

    @router.post("/delete")
    def delete_many(req: MongoDeleteRequest):
        return {"deleted": bridge.delete_many(req)}

    @router.post("/count")
    def count_docs(req: MongoCountRequest):
        return {"count": bridge.count(req)}

    return router
