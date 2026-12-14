<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Config\AppConfig;
use PDO;
use RuntimeException;

final class PdoConnection
{
    private static ?PDO $instance = null;

    public static function get(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $driver = AppConfig::dbDriver();
        $host = AppConfig::env('DB_HOST', '127.0.0.1');
        $name = AppConfig::env('DB_NAME', 'vietnamese_image_vault');
        $user = AppConfig::env('DB_USER', 'postgres');
        $pass = AppConfig::env('DB_PASS', '');

        if ($driver === 'pgsql' || $driver === 'postgres' || $driver === 'postgresql') {
            $port = AppConfig::env('DB_PORT', '5432');
            $dsn = "pgsql:host={$host};port={$port};dbname={$name}";
        } elseif ($driver === 'mysql') {
            $port = AppConfig::env('DB_PORT', '3306');
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        } else {
            throw new RuntimeException("DB_DRIVER SQL không được hỗ trợ: {$driver}");
        }

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        self::$instance = $pdo;
        return $pdo;
    }
}
