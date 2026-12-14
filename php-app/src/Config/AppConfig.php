<?php

declare(strict_types=1);

namespace App\Config;

final class AppConfig
{
    public static function env(string $key, string $default = ''): string
    {
        $val = getenv($key);
        return $val === false ? $default : (string) $val;
    }

    public static function appName(): string
    {
        return self::env('APP_NAME', 'Kho ảnh tra cứu tiếng Việt');
    }

    public static function appUrl(): string
    {
        return rtrim(self::env('APP_URL', 'http://127.0.0.1:8080'), '/');
    }

    public static function dbDriver(): string
    {
        return strtolower(self::env('DB_DRIVER', 'pgsql'));
    }

    public static function pythonServiceUrl(): string
    {
        return rtrim(self::env('PYTHON_SERVICE_URL', 'http://127.0.0.1:8001'), '/');
    }

    public static function mongoBridgeUrl(): string
    {
        return rtrim(self::env('MONGODB_BRIDGE_URL', self::pythonServiceUrl() . '/_internal/mongo'), '/');
    }

    public static function pythonSearchTimeout(): int
    {
        return max(1, (int) self::env('PYTHON_TIMEOUT_SEARCH', '15'));
    }

    public static function pythonIndexTimeout(): int
    {
        return max(5, (int) self::env('PYTHON_TIMEOUT_INDEX', '45'));
    }

    public static function pythonConnectTimeout(): int
    {
        return max(1, (int) self::env('PYTHON_CONNECT_TIMEOUT', '3'));
    }

    public static function internalApiToken(): string
    {
        return trim(self::env('INTERNAL_API_TOKEN', ''));
    }

    public static function rateLimitLoginMax(): int
    {
        return max(3, (int) self::env('RATE_LIMIT_LOGIN_MAX', '20'));
    }

    public static function rateLimitLoginWindow(): int
    {
        return max(30, (int) self::env('RATE_LIMIT_LOGIN_WINDOW', '300'));
    }

    public static function rateLimitSearchMax(): int
    {
        return max(10, (int) self::env('RATE_LIMIT_SEARCH_MAX', '120'));
    }

    public static function rateLimitSearchWindow(): int
    {
        return max(10, (int) self::env('RATE_LIMIT_SEARCH_WINDOW', '60'));
    }

    public static function defaultTopK(): int
    {
        return max(1, min(100, (int) self::env('SEARCH_DEFAULT_TOP_K', '12')));
    }

    public static function hybridAlpha(): float
    {
        $alpha = (float) self::env('SEARCH_HYBRID_ALPHA', '0.80');
        return max(0.0, min(1.0, $alpha));
    }

    public static function minScore(): float
    {
        return (float) self::env('SEARCH_MIN_SCORE', '0.04');
    }

    public static function uploadMaxBytes(): int
    {
        return max(1024 * 1024, (int) self::env('UPLOAD_MAX_BYTES', (string) (10 * 1024 * 1024)));
    }

    /** @return list<string> */
    public static function allowedMimeTypes(): array
    {
        $raw = self::env('ALLOWED_MIME_TYPES', 'image/jpeg,image/png,image/webp');
        $parts = array_filter(array_map('trim', explode(',', $raw)));
        return array_values($parts);
    }
}
