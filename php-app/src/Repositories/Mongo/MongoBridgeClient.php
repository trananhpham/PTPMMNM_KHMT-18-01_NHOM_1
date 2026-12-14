<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Config\AppConfig;
use RuntimeException;

/**
 * HTTP Client gọi tới internal MongoDB dev bridge (chỉ dùng khi DB_DRIVER=mongodb).
 */
final class MongoBridgeClient
{
    private string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? AppConfig::mongoBridgeUrl(), '/');
    }

    public function post(string $endpoint, array $payload): array
    {
        $url = $this->baseUrl . $endpoint;
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Không thể khởi tạo cURL tới MongoDB bridge.');
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
        ];
        $token = AppConfig::internalApiToken();
        if ($token !== '') {
            $headers[] = 'X-Internal-Token: ' . $token;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || $raw === false) {
            throw new RuntimeException("Lỗi kết nối MongoDB bridge ({$url}): " . ($err ?: "cURL #{$errno}"));
        }

        $decoded = json_decode((string) $raw, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            $detail = is_array($decoded) && isset($decoded['detail']) ? (string) $decoded['detail'] : "HTTP {$status}";
            throw new RuntimeException("Lỗi thao tác MongoDB: {$detail}");
        }

        return $decoded;
    }
}
