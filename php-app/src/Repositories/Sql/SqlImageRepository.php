<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Repositories\Contracts\ImageRepositoryInterface;
use PDO;

final class SqlImageRepository implements ImageRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function list(array $filters = [], bool $excludeDeleted = true): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['collection_id'])) {
            $where[] = 'collection_id = :collection_id';
            $params['collection_id'] = (string) $filters['collection_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params['status'] = (string) $filters['status'];
        } elseif ($excludeDeleted) {
            $where[] = "status <> 'deleted'";
        }
        if (!empty($filters['license_code'])) {
            $where[] = 'license_code = :license_code';
            $params['license_code'] = (string) $filters['license_code'];
        }
        if (!empty($filters['index_status'])) {
            $where[] = 'index_status = :index_status';
            $params['index_status'] = (string) $filters['index_status'];
        }
        if (!empty($filters['orientation'])) {
            $where[] = 'orientation = :orientation';
            $params['orientation'] = (string) $filters['orientation'];
        }

        $sql = 'SELECT * FROM images';
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY created_at DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listPaginated(
        array $filters = [],
        int $page = 1,
        int $perPage = 24,
        string $sort = 'newest',
        bool $excludeDeleted = true
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = [];
        $params = [];

        if (!empty($filters['collection_id'])) {
            $where[] = 'collection_id = :collection_id';
            $params['collection_id'] = (string) $filters['collection_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params['status'] = (string) $filters['status'];
        } elseif ($excludeDeleted) {
            $where[] = "status <> 'deleted'";
        }
        if (!empty($filters['license_code'])) {
            $where[] = 'license_code = :license_code';
            $params['license_code'] = (string) $filters['license_code'];
        }
        if (!empty($filters['index_status'])) {
            $where[] = 'index_status = :index_status';
            $params['index_status'] = (string) $filters['index_status'];
        }
        if (!empty($filters['orientation'])) {
            $where[] = 'orientation = :orientation';
            $params['orientation'] = (string) $filters['orientation'];
        }

        $whereSql = !empty($where) ? (' WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM images' . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $orderSql = match ($sort) {
            'title_asc' => ' ORDER BY title ASC, id ASC',
            'license' => ' ORDER BY license_code ASC, title ASC',
            default => ' ORDER BY created_at DESC, id ASC',
        };

        $sql = 'SELECT * FROM images' . $whereSql . $orderSql . ' LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":{$k}", $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM images WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function findBySha256(string $sha256): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM images WHERE file_sha256 = :sha LIMIT 1');
        $stmt->execute(['sha' => $sha256]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function findByIds(array $ids, bool $onlyPublished = false): array
    {
        if (empty($ids)) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $idx => $val) {
            $ph = ":id{$idx}";
            $placeholders[] = $ph;
            $params[$ph] = (string) $val;
        }

        $sql = 'SELECT * FROM images WHERE id IN (' . implode(',', $placeholders) . ')';
        if ($onlyPublished) {
            $sql .= " AND status = 'published'";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['id']] = $row;
        }
        return $map;
    }

    public function listPublishedIds(?string $collectionId = null, ?string $licenseCode = null): array
    {
        $where = ["status = 'published'"];
        $params = [];
        if ($collectionId !== null && $collectionId !== '') {
            $where[] = 'collection_id = :collection_id';
            $params['collection_id'] = $collectionId;
        }
        if ($licenseCode !== null && $licenseCode !== '') {
            $where[] = 'license_code = :license_code';
            $params['license_code'] = $licenseCode;
        }
        $sql = 'SELECT id FROM images WHERE ' . implode(' AND ', $where);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function create(array $image): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO images (
                id, collection_id, title, description_tags, file_path, thumb_path,
                mime_type, file_size_bytes, width, height, orientation, file_sha256,
                author_name, source_url, license_code, license_url, attribution_note,
                status, index_status, index_error, created_at, updated_at
             ) VALUES (
                :id, :collection_id, :title, :description_tags, :file_path, :thumb_path,
                :mime_type, :file_size_bytes, :width, :height, :orientation, :file_sha256,
                :author_name, :source_url, :license_code, :license_url, :attribution_note,
                :status, :index_status, :index_error, :created_at, :updated_at
             )'
        );
        $width = (int) ($image['width'] ?? 0);
        $height = (int) ($image['height'] ?? 0);
        $orientation = normalize_orientation(isset($image['orientation']) ? (string) $image['orientation'] : '');
        if ($orientation === '' && $width > 0 && $height > 0) {
            $orientation = classify_orientation($width, $height);
        }
        $stmt->execute([
            'id' => $image['id'],
            'collection_id' => $image['collection_id'],
            'title' => $image['title'],
            'description_tags' => $image['description_tags'] ?? '',
            'file_path' => $image['file_path'],
            'thumb_path' => $image['thumb_path'],
            'mime_type' => $image['mime_type'],
            'file_size_bytes' => (int) ($image['file_size_bytes'] ?? 0),
            'width' => $width,
            'height' => $height,
            'orientation' => $orientation,
            'file_sha256' => $image['file_sha256'],
            'author_name' => $image['author_name'],
            'source_url' => $image['source_url'],
            'license_code' => $image['license_code'],
            'license_url' => $image['license_url'] ?? '',
            'attribution_note' => $image['attribution_note'] ?? '',
            'status' => $image['status'] ?? 'published',
            'index_status' => $image['index_status'] ?? 'pending',
            'index_error' => $image['index_error'] ?? '',
            'created_at' => $image['created_at'] ?? now_iso(),
            'updated_at' => $image['updated_at'] ?? now_iso(),
        ]);
        return $image;
    }

    public function update(string $id, array $fields): bool
    {
        $allowed = [
            'collection_id', 'title', 'description_tags', 'author_name', 'source_url',
            'license_code', 'license_url', 'attribution_note', 'status', 'index_status', 'index_error',
            'width', 'height', 'orientation',
        ];
        $sets = ['updated_at = :updated_at'];
        $params = ['id' => $id, 'updated_at' => now_iso()];
        foreach ($fields as $k => $v) {
            if (!in_array($k, $allowed, true)) {
                continue;
            }
            $sets[] = "{$k} = :{$k}";
            $params[$k] = $v;
        }
        $stmt = $this->pdo->prepare('UPDATE images SET ' . implode(', ', $sets) . ' WHERE id = :id');
        return $stmt->execute($params);
    }

    public function delete(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM images WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
