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
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } elseif ($driver === 'mysql') {
            $port = AppConfig::env('DB_PORT', '3306');
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } elseif ($driver === 'sqlite') {
            $sqlitePath = AppConfig::env('DB_SQLITE_PATH', 'database/vault.sqlite');
            if ($sqlitePath !== ':memory:' && !preg_match('#^(?:[a-zA-Z]:[\\\\/]|/)#', $sqlitePath)) {
                $sqlitePath = PROJECT_ROOT . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $sqlitePath);
            }
            if ($sqlitePath !== ':memory:') {
                $dir = dirname($sqlitePath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
            }
            $pdo = new PDO("sqlite:{$sqlitePath}", null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $schemaFile = PROJECT_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema_pgsql.sql';
            if (is_file($schemaFile)) {
                $schemaSql = file_get_contents($schemaFile);
                if (is_string($schemaSql) && $schemaSql !== '') {
                    $pdo->exec($schemaSql);
                }
            }
        } else {
            throw new RuntimeException("DB_DRIVER SQL không được hỗ trợ: {$driver}");
        }

        self::$instance = $pdo;
        return $pdo;
    }
}
