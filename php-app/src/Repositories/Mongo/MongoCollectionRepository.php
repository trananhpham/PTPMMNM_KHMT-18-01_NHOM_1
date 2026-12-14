<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Repositories\Contracts\CollectionRepositoryInterface;

final class MongoCollectionRepository implements CollectionRepositoryInterface
{
    public function __construct(private MongoBridgeClient $client)
    {
    }

    public function all(bool $onlyPublic = false): array
    {
        $filter = $onlyPublic ? ['is_public' => true] : (object) [];
        $res = $this->client->post('/find', [
            'collection' => 'collections',
            'filter' => $filter,
            'sort' => [['created_at', 1]],
        ]);
        return is_array($res['items'] ?? null) ? $res['items'] : [];
    }

    public function findById(string $id): ?array
    {
        $res = $this->client->post('/find-one', [
            'collection' => 'collections',
            'filter' => ['id' => $id],
        ]);
        return is_array($res['item'] ?? null) ? $res['item'] : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $res = $this->client->post('/find-one', [
            'collection' => 'collections',
            'filter' => ['slug' => $slug],
        ]);
        return is_array($res['item'] ?? null) ? $res['item'] : null;
    }

    public function create(array $collection): array
    {
        $res = $this->client->post('/insert', [
            'collection' => 'collections',
            'document' => $collection,
        ]);
        return $res['item'] ?? $collection;
    }

    public function update(string $id, array $fields): bool
    {
        $res = $this->client->post('/update', [
            'collection' => 'collections',
            'filter' => ['id' => $id],
            'update' => $fields,
        ]);
        return (int) ($res['modified'] ?? 0) >= 0;
    }

    public function delete(string $id): bool
    {
        $res = $this->client->post('/delete', [
            'collection' => 'collections',
            'filter' => ['id' => $id],
        ]);
        return (int) ($res['deleted'] ?? 0) > 0;
    }
}
