<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface EvalQueryRepositoryInterface
{
    /** @return list<array> */
    public function allWithTargets(): array;
    public function findByIdWithTargets(string $id): ?array;
    public function createQuery(array $query): array;
    public function setTargets(string $queryId, array $exactImageIds, array $partialImageIds): void;
    public function deleteQuery(string $id): bool;
}
