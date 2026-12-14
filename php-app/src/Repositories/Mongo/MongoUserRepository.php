<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Repositories\Contracts\UserRepositoryInterface;

final class MongoUserRepository implements UserRepositoryInterface
{
    public function __construct(private MongoBridgeClient $client)
    {
    }

    public function findByUsername(string $username): ?array
    {
        $res = $this->client->post('/find-one', [
            'collection' => 'users',
            'filter' => ['username' => $username],
        ]);
        return is_array($res['item'] ?? null) ? $res['item'] : null;
    }

    public function create(array $user): array
    {
        $res = $this->client->post('/insert', [
            'collection' => 'users',
            'document' => $user,
        ]);
        return $res['item'] ?? $user;
    }
}
