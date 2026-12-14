<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Repositories\Contracts\CollectionRepositoryInterface;
use PDO;

final class SqlCollectionRepository implements CollectionRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(bool $onlyPublic = false): array
    {
        $sql = $onlyPublic
            ? 'SELECT * FROM collections WHERE is_public = :pub ORDER BY created_at ASC'
            : 'SELECT * FROM collections ORDER BY created_at ASC';
        $stmt = $this->pdo->prepare($sql);
        if ($onlyPublic) {
            $stmt->bindValue(':pub', true, PDO::PARAM_BOOL);
        }
        $stmt->execute();
        return array_map([$this, 'normalize'], $stmt->fetchAll());
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM collections WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $this->normalize($row) : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM collections WHERE slug = :slug LIMIT 1');
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch();
        return is_array($row) ? $this->normalize($row) : null;
    }

    public function create(array $collection): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO collections (id, name, slug, description, is_public, created_at)
             VALUES (:id, :name, :slug, :description, :is_public, :created_at)'
        );
        $stmt->bindValue(':id', (string) $collection['id']);
        $stmt->bindValue(':name', (string) $collection['name']);
        $stmt->bindValue(':slug', (string) $collection['slug']);
        $stmt->bindValue(':description', (string) ($collection['description'] ?? ''));
        $stmt->bindValue(':is_public', (bool) ($collection['is_public'] ?? true), PDO::PARAM_BOOL);
        $stmt->bindValue(':created_at', (string) ($collection['created_at'] ?? now_iso()));
        $stmt->execute();
        return $collection;
    }

    public function update(string $id, array $fields): bool
    {
        if (empty($fields)) {
            return true;
        }
        $allowed = ['name', 'slug', 'description', 'is_public'];
        $sets = [];
        $params = ['id' => $id];
        foreach ($fields as $k => $v) {
            if (!in_array($k, $allowed, true)) {
                continue;
            }
            $sets[] = "{$k} = :{$k}";
            $params[$k] = $v;
        }
        if (empty($sets)) {
            return true;
        }
        $stmt = $this->pdo->prepare('UPDATE collections SET ' . implode(', ', $sets) . ' WHERE id = :id');
        foreach ($params as $k => $v) {
            if ($k === 'is_public') {
                $stmt->bindValue(":{$k}", (bool) $v, PDO::PARAM_BOOL);
            } else {
                $stmt->bindValue(":{$k}", $v);
            }
        }
        return $stmt->execute();
    }

    public function delete(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM collections WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    private function normalize(array $row): array
    {
        $row['is_public'] = (bool) ($row['is_public'] ?? true);
        return $row;
    }
}
