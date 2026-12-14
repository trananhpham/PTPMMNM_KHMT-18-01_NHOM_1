<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Giới hạn tần suất truy cập (Sliding Window Rate Limiter) lưu bằng tệp tạm.
 * Độc lập hoàn toàn với CSDL (hoạt động đồng nhất trên MongoDB, MySQL, PostgreSQL và SQLite).
 */
final class RateLimiterService
{
    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'iv_ratelimit');
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    public static function clientIp(): string
    {
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        return $ip !== '' ? $ip : '127.0.0.1';
    }

    /**
     * Kiểm tra trạng thái giới hạn mà không tăng bộ đếm.
     * @return array{allowed:bool,remaining:int,retry_after:int}
     */
    public function check(string $bucket, string $key, int $maxRequests, int $windowSeconds): array
    {
        return $this->mutate($bucket, $key, $maxRequests, $windowSeconds, false);
    }

    /**
     * Kiểm tra và ghi nhận 1 lượt truy cập mới nếu còn trong ngưỡng cho phép.
     * @return array{allowed:bool,remaining:int,retry_after:int}
     */
    public function hit(string $bucket, string $key, int $maxRequests, int $windowSeconds): array
    {
        return $this->mutate($bucket, $key, $maxRequests, $windowSeconds, true);
    }

    public function clear(string $bucket, string $key): void
    {
        $path = $this->filePath($bucket, $key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function filePath(string $bucket, string $key): string
    {
        $hash = hash('sha256', $bucket . '|' . $key);
        return $this->dir . DIRECTORY_SEPARATOR . $hash . '.json';
    }

    /** @return array{allowed:bool,remaining:int,retry_after:int} */
    private function mutate(string $bucket, string $key, int $maxRequests, int $windowSeconds, bool $record): array
    {
        $path = $this->filePath($bucket, $key);
        $now = time();
        $cutoff = $now - $windowSeconds;
        $timestamps = [];

        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return ['allowed' => true, 'remaining' => $maxRequests, 'retry_after' => 0];
        }

        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $ts) {
                        if (is_int($ts) && $ts > $cutoff) {
                            $timestamps[] = $ts;
                        }
                    }
                }
            }

            if (count($timestamps) >= $maxRequests) {
                $oldest = min($timestamps);
                $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'retry_after' => $retryAfter,
                ];
            }

            if ($record) {
                $timestamps[] = $now;
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, json_encode(array_values($timestamps)));
                fflush($fh);
            }

            return [
                'allowed' => true,
                'remaining' => max(0, $maxRequests - count($timestamps)),
                'retry_after' => 0,
            ];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
