<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Repositories\Contracts\ImageRepositoryInterface;

final class MongoImageRepository implements ImageRepositoryInterface
{
    public function __construct(private MongoBridgeClient $client)
    {
    }

    public function list(array $filters = [], bool $excludeDeleted = true): array
    {
        $query = [];
        if (!empty($filters['collection_id'])) {
            $query['collection_id'] = (string) $filters['collection_id'];
        }
        if (!empty($filters['status'])) {
            $query['status'] = (string) $filters['status'];
        } elseif ($excludeDeleted) {
            $query['status'] = ['$ne' => 'deleted'];
        }
        if (!empty($filters['license_code'])) {
            $query['license_code'] = (string) $filters['license_code'];
        }
        if (!empty($filters['index_status'])) {
            $query['index_status'] = (string) $filters['index_status'];
        }
        if (!empty($filters['orientation'])) {
            $query['orientation'] = (string) $filters['orientation'];
        }

        $res = $this->client->post('/find', [
            'collection' => 'images',
            'filter' => empty($query) ? (object) [] : $query,
            'sort' => [['created_at', -1]],
        ]);
        return is_array($res['items'] ?? null) ? $res['items'] : [];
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
        $query = [];
        if (!empty($filters['collection_id'])) {
            $query['collection_id'] = (string) $filters['collection_id'];
        }
        if (!empty($filters['status'])) {
            $query['status'] = (string) $filters['status'];
        } elseif ($excludeDeleted) {
            $query['status'] = ['$ne' => 'deleted'];
        }
        if (!empty($filters['license_code'])) {
            $query['license_code'] = (string) $filters['license_code'];
        }
        if (!empty($filters['index_status'])) {
            $query['index_status'] = (string) $filters['index_status'];
        }
        if (!empty($filters['orientation'])) {
            $query['orientation'] = (string) $filters['orientation'];
        }

        $filterObj = empty($query) ? (object) [] : $query;
        $countRes = $this->client->post('/count', [
            'collection' => 'images',
            'filter' => $filterObj,
        ]);
        $total = (int) ($countRes['count'] ?? 0);
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $skip = ($page - 1) * $perPage;

        $sortSpec = match ($sort) {
            'title_asc' => [['title', 1], ['id', 1]],
            'license' => [['license_code', 1], ['title', 1]],
            default => [['created_at', -1], ['id', 1]],
        };

        $res = $this->client->post('/find', [
            'collection' => 'images',
            'filter' => $filterObj,
            'sort' => $sortSpec,
            'skip' => $skip,
            'limit' => $perPage,
        ]);

        return [
            'items' => is_array($res['items'] ?? null) ? $res['items'] : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function findById(string $id): ?array
    {
        $res = $this->client->post('/find-one', [
            'collection' => 'images',
            'filter' => ['id' => $id],
        ]);
        return is_array($res['item'] ?? null) ? $res['item'] : null;
    }

    public function findBySha256(string $sha256): ?array
    {
        $res = $this->client->post('/find-one', [
            'collection' => 'images',
            'filter' => ['file_sha256' => $sha256],
        ]);
        return is_array($res['item'] ?? null) ? $res['item'] : null;
    }

    public function findByIds(array $ids, bool $onlyPublished = false): array
    {
        if (empty($ids)) {
            return [];
        }
        $filter = ['id' => ['$in' => array_values($ids)]];
        if ($onlyPublished) {
            $filter['status'] = 'published';
        }
        $res = $this->client->post('/find', [
            'collection' => 'images',
            'filter' => $filter,
        ]);
        $map = [];
        foreach (($res['items'] ?? []) as $item) {
            if (isset($item['id'])) {
                $map[(string) $item['id']] = $item;
            }
        }
        return $map;
    }

    public function listPublishedIds(?string $collectionId = null, ?string $licenseCode = null): array
    {
        $filter = ['status' => 'published'];
        if ($collectionId !== null && $collectionId !== '') {
            $filter['collection_id'] = $collectionId;
        }
        if ($licenseCode !== null && $licenseCode !== '') {
            $filter['license_code'] = $licenseCode;
        }
        $res = $this->client->post('/find', [
            'collection' => 'images',
            'filter' => $filter,
            'projection' => ['id' => 1],
        ]);
        $ids = [];
        foreach (($res['items'] ?? []) as $item) {
            if (isset($item['id'])) {
                $ids[] = (string) $item['id'];
            }
        }
        return $ids;
    }

    public function create(array $image): array
    {
        $res = $this->client->post('/insert', [
            'collection' => 'images',
            'document' => $image,
        ]);
        return $res['item'] ?? $image;
    }

    public function update(string $id, array $fields): bool
    {
        $fields['updated_at'] = now_iso();
        $res = $this->client->post('/update', [
            'collection' => 'images',
            'filter' => ['id' => $id],
            'update' => $fields,
        ]);
        return (int) ($res['modified'] ?? 0) >= 0;
    }

    public function delete(string $id): bool
    {
        $res = $this->client->post('/delete', [
            'collection' => 'images',
            'filter' => ['id' => $id],
        ]);
        return (int) ($res['deleted'] ?? 0) > 0;
    }
}
