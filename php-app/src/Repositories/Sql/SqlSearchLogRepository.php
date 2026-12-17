<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Repositories\Contracts\SearchLogRepositoryInterface;
use PDO;

/**
 * Triển khai nhật ký tìm kiếm qua PDO — tương thích 100% SQLite, MySQL 8 strict mode và PostgreSQL.
 */
final class SqlSearchLogRepository implements SearchLogRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function record(array $log): void
    {
        $queryText = trim((string) ($log['query_text'] ?? ''));
        if (mb_strlen($queryText, 'UTF-8') > 255) {
            $queryText = mb_substr($queryText, 0, 255, 'UTF-8');
        }
        $searchType = (($log['search_type'] ?? 'text') === 'image') ? 'image' : 'text';
        $collectionSlug = substr(trim((string) ($log['collection_slug'] ?? '')), 0, 150);
        $licenseCode = substr(trim((string) ($log['license_code'] ?? '')), 0, 64);
        $orientation = normalize_orientation(isset($log['orientation']) ? (string) $log['orientation'] : '');
        $resultCount = max(0, (int) ($log['result_count'] ?? 0));
        $topScore = (float) ($log['top_score'] ?? 0.0);
        $latencyMs = max(0, (int) ($log['latency_ms'] ?? 0));
        $createdAt = trim((string) ($log['created_at'] ?? '')) ?: now_iso();
        $id = trim((string) ($log['id'] ?? '')) ?: uuid4();

        $stmt = $this->pdo->prepare(
            'INSERT INTO search_logs (
                id, query_text, search_type, collection_slug, license_code,
                orientation, result_count, top_score, latency_ms, created_at
             ) VALUES (
                :id, :query_text, :search_type, :collection_slug, :license_code,
                :orientation, :result_count, :top_score, :latency_ms, :created_at
             )'
        );
        $stmt->execute([
            'id' => $id,
            'query_text' => $queryText,
            'search_type' => $searchType,
            'collection_slug' => $collectionSlug,
            'license_code' => $licenseCode,
            'orientation' => $orientation,
            'result_count' => $resultCount,
            'top_score' => $topScore,
            'latency_ms' => $latencyMs,
            'created_at' => $createdAt,
        ]);
    }

    public function summary(int $days = 30): array
    {
        $where = '';
        $params = [];
        if ($days > 0) {
            $where = ' WHERE created_at >= :since';
            $params['since'] = $this->sinceDateTime($days);
        }

        $sql = 'SELECT
                    COUNT(*) AS total_searches,
                    SUM(CASE WHEN search_type = \'text\' THEN 1 ELSE 0 END) AS text_searches,
                    SUM(CASE WHEN search_type = \'image\' THEN 1 ELSE 0 END) AS image_searches,
                    SUM(CASE WHEN result_count > 0 THEN 1 ELSE 0 END) AS with_results_count,
                    SUM(CASE WHEN result_count = 0 THEN 1 ELSE 0 END) AS zero_results_count,
                    AVG(latency_ms) AS avg_latency_ms
                FROM search_logs' . $where;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];

        $total = (int) ($row['total_searches'] ?? 0);
        $withRes = (int) ($row['with_results_count'] ?? 0);
        $zeroRes = (int) ($row['zero_results_count'] ?? 0);
        $hitRate = $total > 0 ? round(($withRes / $total) * 100, 1) : 0.0;
        $zeroRate = $total > 0 ? round(($zeroRes / $total) * 100, 1) : 0.0;

        return [
            'total_searches' => $total,
            'text_searches' => (int) ($row['text_searches'] ?? 0),
            'image_searches' => (int) ($row['image_searches'] ?? 0),
            'with_results_count' => $withRes,
            'zero_results_count' => $zeroRes,
            'hit_rate_pct' => $hitRate,
            'zero_rate_pct' => $zeroRate,
            'avg_latency_ms' => $total > 0 ? round((float) ($row['avg_latency_ms'] ?? 0.0), 1) : 0.0,
        ];
    }

    public function topQueries(int $limit = 15, int $days = 30): array
    {
        $limit = max(1, min(100, $limit));
        $where = ["search_type = 'text'", "query_text <> ''"];
        $params = [];
        if ($days > 0) {
            $where[] = 'created_at >= :since';
            $params['since'] = $this->sinceDateTime($days);
        }

        $sql = 'SELECT
                    query_text,
                    COUNT(*) AS cnt,
                    AVG(result_count) AS avg_results,
                    AVG(latency_ms) AS avg_latency_ms,
                    MAX(created_at) AS last_searched_at
                FROM search_logs
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY query_text
                ORDER BY cnt DESC, last_searched_at DESC
                LIMIT :limit';

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":{$k}", $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'query_text' => (string) $row['query_text'],
                'count' => (int) $row['cnt'],
                'avg_results' => round((float) ($row['avg_results'] ?? 0.0), 1),
                'avg_latency_ms' => round((float) ($row['avg_latency_ms'] ?? 0.0), 1),
                'last_searched_at' => (string) ($row['last_searched_at'] ?? ''),
            ];
        }
        return $out;
    }

    public function zeroResultQueries(int $limit = 15, int $days = 30): array
    {
        $limit = max(1, min(100, $limit));
        $where = ["search_type = 'text'", "query_text <> ''", 'result_count = 0'];
        $params = [];
        if ($days > 0) {
            $where[] = 'created_at >= :since';
            $params['since'] = $this->sinceDateTime($days);
        }

        $sql = 'SELECT
                    query_text,
                    COUNT(*) AS cnt,
                    MAX(created_at) AS last_searched_at
                FROM search_logs
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY query_text
                ORDER BY cnt DESC, last_searched_at DESC
                LIMIT :limit';

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":{$k}", $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'query_text' => (string) $row['query_text'],
                'count' => (int) $row['cnt'],
                'last_searched_at' => (string) ($row['last_searched_at'] ?? ''),
            ];
        }
        return $out;
    }

    public function dailyTrend(int $days = 14): array
    {
        if ($days <= 0) {
            // Toàn bộ lịch sử: gom nhóm theo tuần (9 tuần gần nhất hoặc từ bản ghi sớm nhất)
            $stmt = $this->pdo->query('SELECT created_at, result_count FROM search_logs ORDER BY created_at ASC');
            $rows = $stmt !== false ? $stmt->fetchAll() : [];
            return self::buildWeeklyBuckets($rows, 9);
        }

        $days = max(1, min(90, $days));
        $since = $this->sinceDateTime($days);

        $stmt = $this->pdo->prepare(
            'SELECT created_at, result_count FROM search_logs WHERE created_at >= :since ORDER BY created_at ASC'
        );
        $stmt->execute(['since' => $since]);
        $rows = $stmt->fetchAll();

        return self::buildDailyBuckets($rows, $days);
    }

    public function recent(int $limit = 100, int $days = 0): array
    {
        $limit = max(1, min(2000, $limit));
        $where = '';
        $params = [];
        if ($days > 0) {
            $where = ' WHERE created_at >= :since';
            $params['since'] = $this->sinceDateTime($days);
        }

        $sql = 'SELECT * FROM search_logs' . $where . ' ORDER BY created_at DESC, id DESC LIMIT :limit';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":{$k}", $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function sinceDateTime(int $days): string
    {
        // Căn mốc 00:00:00 của ngày đầu tiên trong chuỗi N ngày (vd 7 ngày = từ 6 ngày trước 00:00:00 đến nay)
        // để tổng KPI khớp chính xác 100% với tổng các cột trên biểu đồ xu hướng.
        $offset = max(0, $days - 1);
        $ts = strtotime("-{$offset} days");
        return date('Y-m-d 00:00:00', $ts !== false ? $ts : time());
    }

    /**
     * @param list<array> $rows
     * @return list<array{date:string,label:string,total:int,zero_count:int}>
     */
    public static function buildDailyBuckets(array $rows, int $days): array
    {
        $buckets = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $ts = strtotime("-{$i} days");
            $dayKey = date('Y-m-d', $ts !== false ? $ts : time());
            $buckets[$dayKey] = [
                'date' => $dayKey,
                'label' => date('d/m', $ts !== false ? $ts : time()),
                'total' => 0,
                'zero_count' => 0,
            ];
        }

        foreach ($rows as $row) {
            $rawDate = (string) ($row['created_at'] ?? '');
            $dayKey = substr($rawDate, 0, 10);
            if (!isset($buckets[$dayKey])) {
                continue;
            }
            $buckets[$dayKey]['total']++;
            if ((int) ($row['result_count'] ?? 0) === 0) {
                $buckets[$dayKey]['zero_count']++;
            }
        }

        return array_values($buckets);
    }

    /**
     * Gom nhóm theo từng cửa sổ 7 ngày (tuần) cho chế độ "Tất cả".
     * @param list<array> $rows
     * @return list<array{date:string,label:string,total:int,zero_count:int}>
     */
    public static function buildWeeklyBuckets(array $rows, int $weeks = 9): array
    {
        $weeks = max(4, min(16, $weeks));
        $todayEnd = strtotime(date('Y-m-d 23:59:59')) ?: time();
        $buckets = [];

        for ($w = $weeks - 1; $w >= 0; $w--) {
            $endDayOffset = $w * 7;
            $startDayOffset = $endDayOffset + 6;
            $startTs = strtotime("-{$startDayOffset} days");
            $endTs = strtotime("-{$endDayOffset} days");
            $startKey = date('Y-m-d', $startTs !== false ? $startTs : $todayEnd);
            $endKey = date('Y-m-d', $endTs !== false ? $endTs : $todayEnd);
            $buckets[] = [
                'start' => $startKey,
                'end' => $endKey,
                'date' => "{$startKey} → {$endKey}",
                'label' => date('d/m', $startTs !== false ? $startTs : $todayEnd),
                'total' => 0,
                'zero_count' => 0,
            ];
        }

        foreach ($rows as $row) {
            $dayKey = substr((string) ($row['created_at'] ?? ''), 0, 10);
            if ($dayKey === '') {
                continue;
            }
            $placed = false;
            foreach ($buckets as &$b) {
                if ($dayKey >= $b['start'] && $dayKey <= $b['end']) {
                    $b['total']++;
                    if ((int) ($row['result_count'] ?? 0) === 0) {
                        $b['zero_count']++;
                    }
                    $placed = true;
                    break;
                }
            }
            unset($b);
            // Nếu có bản ghi cũ hơn cửa sổ đầu tiên, gộp vào cột đầu tiên ("Trước đó")
            if (!$placed && $dayKey < $buckets[0]['start']) {
                $buckets[0]['total']++;
                if ((int) ($row['result_count'] ?? 0) === 0) {
                    $buckets[0]['zero_count']++;
                }
            }
        }

        return array_map(
            static fn(array $b): array => [
                'date' => $b['date'],
                'label' => $b['label'],
                'total' => $b['total'],
                'zero_count' => $b['zero_count'],
            ],
            $buckets
        );
    }
}
