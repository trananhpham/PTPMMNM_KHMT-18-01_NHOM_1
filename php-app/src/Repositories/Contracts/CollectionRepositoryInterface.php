<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface CollectionRepositoryInterface
{
    /** @return list<array> */
    public function all(bool $onlyPublic = false): array;
    public function findById(string $id): ?array;
    public function findBySlug(string $slug): ?array;
    public function create(array $collection): array;
    public function update(string $id, array $fields): bool;
    public function delete(string $id): bool;
}
