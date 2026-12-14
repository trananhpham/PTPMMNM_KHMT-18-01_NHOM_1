<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface EmbeddingRepositoryInterface
{
    public function upsert(string $imageId, string $modelName, int $dim, array $visionVector, array $metaVector): void;
    public function deleteByImageId(string $imageId): void;
    /** @return list<array{image_id:string,model_name:string,embedding_dim:int,vision_vector:list<float>,meta_vector:list<float>}> */
    public function all(): array;
}
