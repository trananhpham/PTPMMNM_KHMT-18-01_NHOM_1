-- ==============================================================================
-- MySQL 8.0+ Schema - Kho anh tra cuu bang mo ta tieng Viet (De tai 21 - FIT4111)
-- Khoi tao tu CSDL rong tren Linux
-- ==============================================================================

CREATE TABLE IF NOT EXISTS users (
    id VARCHAR(36) PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'viewer') NOT NULL DEFAULT 'viewer',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS collections (
    id VARCHAR(64) PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NOT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS images (
    id VARCHAR(64) PRIMARY KEY,
    collection_id VARCHAR(64) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description_tags TEXT NOT NULL,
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
    attribution_note TEXT NOT NULL,
    status ENUM('published', 'hidden', 'deleted') NOT NULL DEFAULT 'published',
    index_status ENUM('indexed', 'pending', 'failed') NOT NULL DEFAULT 'pending',
    index_error TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_images_collection FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE RESTRICT,
    INDEX idx_images_collection_status (collection_id, status),
    INDEX idx_images_status_index (status, index_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS image_embeddings (
    image_id VARCHAR(64) PRIMARY KEY,
    model_name VARCHAR(200) NOT NULL,
    embedding_dim INT NOT NULL,
    vision_vector LONGTEXT NOT NULL,
    meta_vector LONGTEXT NOT NULL,
    indexed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_embeddings_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eval_queries (
    id VARCHAR(64) PRIMARY KEY,
    query_text VARCHAR(500) NOT NULL,
    attribute_count TINYINT NOT NULL DEFAULT 1,
    author_group VARCHAR(150) NOT NULL DEFAULT 'Nhom doc lap',
    notes TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eval_query_targets (
    id VARCHAR(64) PRIMARY KEY,
    query_id VARCHAR(64) NOT NULL,
    image_id VARCHAR(64) NOT NULL,
    match_type ENUM('exact', 'partial') NOT NULL DEFAULT 'exact',
    UNIQUE KEY uk_eval_target (query_id, image_id),
    CONSTRAINT fk_target_query FOREIGN KEY (query_id) REFERENCES eval_queries(id) ON DELETE CASCADE,
    CONSTRAINT fk_target_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_logs (
    id VARCHAR(36) PRIMARY KEY,
    query_text VARCHAR(255) NOT NULL DEFAULT '',
    search_type ENUM('text', 'image') NOT NULL DEFAULT 'text',
    collection_slug VARCHAR(150) NOT NULL DEFAULT '',
    license_code VARCHAR(64) NOT NULL DEFAULT '',
    orientation VARCHAR(16) NOT NULL DEFAULT '',
    result_count INT NOT NULL DEFAULT 0,
    top_score DOUBLE NOT NULL DEFAULT 0,
    latency_ms INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_search_logs_created_at (created_at),
    INDEX idx_search_logs_type_results (search_type, result_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
