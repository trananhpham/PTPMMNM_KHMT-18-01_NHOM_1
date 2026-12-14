<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Repositories\Contracts\EmbeddingRepositoryInterface;

final class MongoEmbeddingRepository implements EmbeddingRepositoryInterface
{
    public function __construct(private MongoBridgeClient $client)
    {
    }

    public function upsert(string $imageId, string $modelName, int $dim, array $visionVector, array $metaVector): void
    {
        $this->client->post('/upsert', [
            'collection' => 'image_embeddings',
            'filter' => ['image_id' => $imageId],
            'document' => [
                'image_id' => $imageId,
                'model_name' => $modelName,
                'embedding_dim' => $dim,
                'vision_vector' => array_values($visionVector),
                'meta_vector' => array_values($metaVector),
                'indexed_at' => now_iso(),
            ],
        ]);
    }

    public function deleteByImageId(string $imageId): void
    {
        $this->client->post('/delete', [
            'collection' => 'image_embeddings',
            'filter' => ['image_id' => $imageId],
        ]);
    }

    public function all(): array
    {
        $res = $this->client->post('/find', [
            'collection' => 'image_embeddings',
            'filter' => (object) [],
        ]);
        return is_array($res['items'] ?? null) ? $res['items'] : [];
    }
}
