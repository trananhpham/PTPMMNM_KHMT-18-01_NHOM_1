<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Repositories\Contracts\SearchLogRepositoryInterface;
use App\Repositories\Sql\SqlSearchLogRepository;

/**
 * Triển khai nhật ký tìm kiếm qua MongoDB dev bridge (collection: search_logs).
 */
final class MongoSearchLogRepository implements SearchLogRepositoryInterface
{
    public function __construct(private MongoBridgeClient $client)
    {
    }

    public function record(array $log): void
    {
        $queryText = trim((string) ($log['query_text'] ?? ''));
        if (mb_strlen($queryText, 'UTF-8') > 255) {
            $queryText = mb_substr($queryText, 0, 255, 'UTF-8');
        }
        $doc = [
            'id' => trim((string) ($log['id'] ?? '')) ?: uuid4(),
            'query_text' => $queryText,
            'search_type' => (($log['search_type'] ?? 'text') === 'image') ? 'image' : 'text',
            'collection_slug' => substr(trim((string) ($log['collection_slug'] ?? '')), 0, 150),
            'license_code' => substr(trim((string) ($log['license_code'] ?? '')), 0, 64),
            'orientation' => normalize_orientation(isset($log['orientation']) ? (string) $log['orientation'] : ''),
            'result_count' => max(0, (int) ($log['result_count'] ?? 0)),
            'top_score' => (float) ($log['top_score'] ?? 0.0),
            'latency_ms' => max(0, (int) ($log['latency_ms'] ?? 0)),
            'created_at' => trim((string) ($log['created_at'] ?? '')) ?: now_iso(),
        ];

        $this->client->post('/insert', [
            'collection' => 'search_logs',
            'document' => $doc,
        ]);
    }

    public function summary(int $days = 30): array
    {
        $rows = $this->fetchSince($days);
        $total = count($rows);
        $textSearches = 0;
        $imageSearches = 0;
        $withResults = 0;
        $zeroResults = 0;
        $latencySum = 0;

        foreach ($rows as $r) {
            if (($r['search_type'] ?? 'text') === 'image') {
                $imageSearches++;
            } else {
                $textSearches++;
            }
            if ((int) ($r['result_count'] ?? 0) > 0) {
                $withResults++;
            } else {
                $zeroResults++;
            }
            $latencySum += max(0, (int) ($r['latency_ms'] ?? 0));
        }

        return [
            'total_searches' => $total,
            'text_searches' => $textSearches,
            'image_searches' => $imageSearches,
            'with_results_count' => $withResults,
            'zero_results_count' => $zeroResults,
            'hit_rate_pct' => $total > 0 ? round(($withResults / $total) * 100, 1) : 0.0,
            'zero_rate_pct' => $total > 0 ? round(($zeroResults / $total) * 100, 1) : 0.0,
            'avg_latency_ms' => $total > 0 ? round($latencySum / $total, 1) : 0.0,
        ];
    }

    public function topQueries(int $limit = 15, int $days = 30): array
    {
        $limit = max(1, min(100, $limit));
        $rows = $this->fetchSince($days);
        $grouped = [];

        foreach ($rows as $r) {
            if (($r['search_type'] ?? 'text') !== 'text') {
                continue;
            }
            $q = trim((string) ($r['query_text'] ?? ''));
            if ($q === '') {
                continue;
            }
            $created = (string) ($r['created_at'] ?? '');
            if (!isset($grouped[$q])) {
                $grouped[$q] = [
                    'query_text' => $q,
                    'count' => 0,
                    'res_sum' => 0,
                    'lat_sum' => 0,
                    'last_searched_at' => $created,
                ];
            }
            $grouped[$q]['count']++;
            $grouped[$q]['res_sum'] += (int) ($r['result_count'] ?? 0);
            $grouped[$q]['lat_sum'] += (int) ($r['latency_ms'] ?? 0);
            if ($created > $grouped[$q]['last_searched_at']) {
                $grouped[$q]['last_searched_at'] = $created;
            }
        }

        usort($grouped, static function (array $a, array $b): int {
            if ($a['count'] !== $b['count']) {
                return $b['count'] <=> $a['count'];
            }
            return strcmp($b['last_searched_at'], $a['last_searched_at']);
        });

        $out = [];
        foreach (array_slice($grouped, 0, $limit) as $g) {
            $cnt = max(1, $g['count']);
            $out[] = [
                'query_text' => $g['query_text'],
                'count' => $g['count'],
                'avg_results' => round($g['res_sum'] / $cnt, 1),
                'avg_latency_ms' => round($g['lat_sum'] / $cnt, 1),
                'last_searched_at' => $g['last_searched_at'],
            ];
        }
        return $out;
    }

    public function zeroResultQueries(int $limit = 15, int $days = 30): array
    {
        $limit = max(1, min(100, $limit));
        $rows = $this->fetchSince($days);
        $grouped = [];

        foreach ($rows as $r) {
            if (($r['search_type'] ?? 'text') !== 'text' || (int) ($r['result_count'] ?? 0) !== 0) {
                continue;
            }
            $q = trim((string) ($r['query_text'] ?? ''));
            if ($q === '') {
                continue;
            }
            $created = (string) ($r['created_at'] ?? '');
            if (!isset($grouped[$q])) {
                $grouped[$q] = [
                    'query_text' => $q,
                    'count' => 0,
                    'last_searched_at' => $created,
                ];
            }
            $grouped[$q]['count']++;
            if ($created > $grouped[$q]['last_searched_at']) {
                $grouped[$q]['last_searched_at'] = $created;
            }
        }

        usort($grouped, static function (array $a, array $b): int {
            if ($a['count'] !== $b['count']) {
                return $b['count'] <=> $a['count'];
            }
            return strcmp($b['last_searched_at'], $a['last_searched_at']);
        });

        return array_slice(array_values($grouped), 0, $limit);
    }

    public function dailyTrend(int $days = 14): array
    {
        if ($days <= 0) {
            $res = $this->client->post('/find', [
                'collection' => 'search_logs',
                'filter' => (object) [],
                'sort' => [['created_at', 1]],
                'limit' => 5000,
            ]);
            $rows = is_array($res['items'] ?? null) ? $res['items'] : [];
            return SqlSearchLogRepository::buildWeeklyBuckets($rows, 9);
        }

        $days = max(1, min(90, $days));
        $offset = max(0, $days - 1);
        $startTs = strtotime("-{$offset} days");
        $since = date('Y-m-d 00:00:00', $startTs !== false ? $startTs : time());

        $res = $this->client->post('/find', [
            'collection' => 'search_logs',
            'filter' => ['created_at' => ['$gte' => $since]],
            'sort' => [['created_at', 1]],
            'limit' => 5000,
        ]);
        $rows = is_array($res['items'] ?? null) ? $res['items'] : [];
        return SqlSearchLogRepository::buildDailyBuckets($rows, $days);
    }

    public function recent(int $limit = 100, int $days = 0): array
    {
        $limit = max(1, min(2000, $limit));
        $filter = [];
        if ($days > 0) {
            $offset = max(0, $days - 1);
            $ts = strtotime("-{$offset} days");
            $filter['created_at'] = ['$gte' => date('Y-m-d 00:00:00', $ts !== false ? $ts : time())];
        }
        $res = $this->client->post('/find', [
            'collection' => 'search_logs',
            'filter' => empty($filter) ? (object) [] : $filter,
            'sort' => [['created_at', -1]],
            'limit' => $limit,
        ]);
        return is_array($res['items'] ?? null) ? $res['items'] : [];
    }

    /** @return list<array> */
    private function fetchSince(int $days): array
    {
        $filter = [];
        if ($days > 0) {
            $offset = max(0, $days - 1);
            $ts = strtotime("-{$offset} days");
            $filter['created_at'] = ['$gte' => date('Y-m-d 00:00:00', $ts !== false ? $ts : time())];
        }
        $res = $this->client->post('/find', [
            'collection' => 'search_logs',
            'filter' => empty($filter) ? (object) [] : $filter,
            'sort' => [['created_at', -1]],
            'limit' => 5000,
        ]);
        return is_array($res['items'] ?? null) ? $res['items'] : [];
    }
}
