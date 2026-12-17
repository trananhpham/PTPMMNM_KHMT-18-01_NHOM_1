-- ==============================================================================
-- PostgreSQL Schema - Kho anh tra cuu bang mo ta tieng Viet (De tai 21 - FIT4111)
-- Khoi tao tu CSDL rong tren Linux
-- ==============================================================================

CREATE TABLE IF NOT EXISTS users (
    id VARCHAR(36) PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'viewer' CHECK (role IN ('admin', 'viewer')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS collections (
    id VARCHAR(36) PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NOT NULL DEFAULT '',
    is_public BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS images (
    id VARCHAR(36) PRIMARY KEY,
    collection_id VARCHAR(36) NOT NULL REFERENCES collections(id) ON DELETE RESTRICT,
    title VARCHAR(255) NOT NULL,
    description_tags TEXT NOT NULL DEFAULT '',
    file_path VARCHAR(500) NOT NULL,
    thumb_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(64) NOT NULL,
    file_size_bytes BIGINT NOT NULL DEFAULT 0,
    width INT NOT NULL DEFAULT 0,
    height INT NOT NULL DEFAULT 0,
    orientation VARCHAR(16) NOT NULL DEFAULT '',
    file_sha256 CHAR(64) NOT NULL UNIQUE,
    author_name VARCHAR(200) NOT NULL,
    source_url VARCHAR(500) NOT NULL,
    license_code VARCHAR(64) NOT NULL,
    license_url VARCHAR(500) NOT NULL DEFAULT '',
    attribution_note TEXT NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'published' CHECK (status IN ('published', 'hidden', 'deleted')),
    index_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (index_status IN ('indexed', 'pending', 'failed')),
    index_error TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_images_collection_status ON images(collection_id, status);
CREATE INDEX IF NOT EXISTS idx_images_status_index ON images(status, index_status);

CREATE TABLE IF NOT EXISTS image_embeddings (
    image_id VARCHAR(36) PRIMARY KEY REFERENCES images(id) ON DELETE CASCADE,
    model_name VARCHAR(200) NOT NULL,
    embedding_dim INT NOT NULL,
    vision_vector TEXT NOT NULL,
    meta_vector TEXT NOT NULL DEFAULT '[]',
    indexed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS eval_queries (
    id VARCHAR(36) PRIMARY KEY,
    query_text VARCHAR(500) NOT NULL,
    attribute_count SMALLINT NOT NULL DEFAULT 1 CHECK (attribute_count IN (1, 2)),
    author_group VARCHAR(150) NOT NULL DEFAULT 'Nhóm độc lập',
    notes TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS eval_query_targets (
    id VARCHAR(36) PRIMARY KEY,
    query_id VARCHAR(36) NOT NULL REFERENCES eval_queries(id) ON DELETE CASCADE,
    image_id VARCHAR(36) NOT NULL REFERENCES images(id) ON DELETE CASCADE,
    match_type VARCHAR(20) NOT NULL DEFAULT 'exact' CHECK (match_type IN ('exact', 'partial')),
    UNIQUE (query_id, image_id)
);

CREATE INDEX IF NOT EXISTS idx_eval_targets_query ON eval_query_targets(query_id);

CREATE TABLE IF NOT EXISTS search_logs (
    id VARCHAR(36) PRIMARY KEY,
    query_text VARCHAR(255) NOT NULL DEFAULT '',
    search_type VARCHAR(16) NOT NULL DEFAULT 'text' CHECK (search_type IN ('text', 'image')),
    collection_slug VARCHAR(150) NOT NULL DEFAULT '',
    license_code VARCHAR(64) NOT NULL DEFAULT '',
    orientation VARCHAR(16) NOT NULL DEFAULT '',
    result_count INT NOT NULL DEFAULT 0,
    top_score DOUBLE PRECISION NOT NULL DEFAULT 0,
    latency_ms INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_search_logs_created_at ON search_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_search_logs_type_results ON search_logs(search_type, result_count);
