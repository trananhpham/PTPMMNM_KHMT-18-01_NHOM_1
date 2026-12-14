<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Repositories\Contracts\UserRepositoryInterface;
use PDO;

final class SqlUserRepository implements UserRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function create(array $user): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (id, username, password_hash, role, created_at)
             VALUES (:id, :username, :password_hash, :role, :created_at)'
        );
        $stmt->execute([
            'id' => $user['id'],
            'username' => $user['username'],
            'password_hash' => $user['password_hash'],
            'role' => $user['role'] ?? 'viewer',
            'created_at' => $user['created_at'] ?? now_iso(),
        ]);
        return $user;
    }
}
