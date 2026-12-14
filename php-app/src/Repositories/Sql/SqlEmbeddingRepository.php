<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Repositories\Contracts\EmbeddingRepositoryInterface;
use PDO;

final class SqlEmbeddingRepository implements EmbeddingRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function upsert(string $imageId, string $modelName, int $dim, array $visionVector, array $metaVector): void
    {
        $existsStmt = $this->pdo->prepare('SELECT 1 FROM image_embeddings WHERE image_id = :id LIMIT 1');
        $existsStmt->execute(['id' => $imageId]);
        $exists = (bool) $existsStmt->fetchColumn();

        $vJson = json_encode(array_values($visionVector));
        $mJson = json_encode(array_values($metaVector));
        $now = now_iso();

        if ($exists) {
            $stmt = $this->pdo->prepare(
                'UPDATE image_embeddings
                 SET model_name = :model_name, embedding_dim = :dim, vision_vector = :v, meta_vector = :m, indexed_at = :at
                 WHERE image_id = :id'
            );
        } else {
            $stmt = $this->pdo->prepare(
                'INSERT INTO image_embeddings (image_id, model_name, embedding_dim, vision_vector, meta_vector, indexed_at)
                 VALUES (:id, :model_name, :dim, :v, :m, :at)'
            );
        }

        $stmt->execute([
            'id' => $imageId,
            'model_name' => $modelName,
            'dim' => $dim,
            'v' => $vJson,
            'm' => $mJson,
            'at' => $now,
        ]);
    }

    public function deleteByImageId(string $imageId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM image_embeddings WHERE image_id = :id');
        $stmt->execute(['id' => $imageId]);
    }

    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM image_embeddings');
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'image_id' => (string) $row['image_id'],
                'model_name' => (string) $row['model_name'],
                'embedding_dim' => (int) $row['embedding_dim'],
                'vision_vector' => json_decode((string) $row['vision_vector'], true) ?: [],
                'meta_vector' => json_decode((string) $row['meta_vector'], true) ?: [],
            ];
        }
        return $rows;
    }
}
