<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface UserRepositoryInterface
{
    public function findByUsername(string $username): ?array;
    public function create(array $user): array;
}
