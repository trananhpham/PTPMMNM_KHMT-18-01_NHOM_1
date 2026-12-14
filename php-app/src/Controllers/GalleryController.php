<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;

final class GalleryController
{
    public function __construct(
        private RepositoryFactory $repos,
        private PythonClientService $python,
        private IndexSyncService $sync
    ) {
    }

    /**
     * Trang chủ: Duyệt kho ảnh + Tìm kiếm theo mô tả tiếng Việt.
     */
    public function index(): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));
        $collectionSlug = trim((string) ($_GET['collection'] ?? ''));
        $licenseCode = trim((string) ($_GET['license'] ?? ''));
        $limit = isset($_GET['limit']) ? max(1, min(60, (int) $_GET['limit'])) : AppConfig::defaultTopK();

        $collections = $this->repos->collections->all(true);
        $colById = [];
        $activeCollection = null;
        foreach ($collections as $c) {
            $colById[(string) $c['id']] = $c;
            if ($collectionSlug !== '' && (string) ($c['slug'] ?? '') === $collectionSlug) {
                $activeCollection = $c;
            }
        }

        $activeColId = $activeCollection !== null ? (string) $activeCollection['id'] : null;
        $searchError = null;
        $searchMeta = null;
        $items = [];

        $totalPublishedCount = null;
        if ($query !== '') {
            $this->sync->ensurePythonVectorsLoaded();
            $candidateIds = $this->repos->images->listPublishedIds($activeColId, $licenseCode !== '' ? $licenseCode : null);

            if (empty($candidateIds)) {
                $items = [];
                $searchMeta = ['latency_ms' => 0, 'total_candidates' => 0, 'mode' => 'hybrid'];
            } else {
                $res = $this->python->search($query, $candidateIds, $limit, 'hybrid', AppConfig::hybridAlpha(), true);
                if (!$res['ok'] || !is_array($res['data'])) {
                    $searchError = (string) ($res['error'] ?? 'Dịch vụ tìm kiếm AI tạm thời gián đoạn.');
                } else {
                    $data = $res['data'];
                    $searchMeta = [
                        'latency_ms' => (int) ($data['latency_ms'] ?? 0),
                        'total_candidates' => (int) ($data['total_candidates'] ?? 0),
                        'mode' => (string) ($data['mode'] ?? 'hybrid'),
                    ];
                    $rankedIds = [];
                    $scoreById = [];
                    foreach (($data['results'] ?? []) as $row) {
                        $imgId = (string) ($row['image_id'] ?? '');
                        if ($imgId !== '') {
                            $rankedIds[] = $imgId;
                            $scoreById[$imgId] = $row;
                        }
                    }

                    // PHP luôn lọc lại chỉ lấy ảnh đang published để đảm bảo kiểm soát quyền hiển thị
                    $foundMap = $this->repos->images->findByIds($rankedIds, true);
                    foreach ($rankedIds as $imgId) {
                        if (!isset($foundMap[$imgId])) {
                            continue;
                        }
                        $img = $foundMap[$imgId];
                        $img['_score'] = $scoreById[$imgId];
                        $items[] = $img;
                    }
                }
            }
        } else {
            $filters = ['status' => 'published'];
            if ($activeColId !== null) {
                $filters['collection_id'] = $activeColId;
            }
            if ($licenseCode !== '') {
                $filters['license_code'] = $licenseCode;
            }
            $allPublished = $this->repos->images->list($filters, true);
            $totalPublishedCount = count($allPublished);
            $browseLimit = isset($_GET['limit']) ? $limit : max(24, $limit);
            $items = array_slice($allPublished, 0, $browseLimit);
            $limit = $browseLimit;
        }

        render_view('gallery/index', [
            'pageTitle' => $query !== '' ? "Kết quả: {$query}" : 'Kho ảnh tra cứu tiếng Việt',
            'query' => $query,
            'collections' => $collections,
            'colById' => $colById,
            'activeCollection' => $activeCollection,
            'licenseCode' => $licenseCode,
            'licenses' => license_catalog(),
            'limit' => $limit,
            'items' => $items,
            'totalPublishedCount' => $totalPublishedCount,
            'searchError' => $searchError,
            'searchMeta' => $searchMeta,
        ]);
    }

    /**
     * Trang chi tiết ảnh: Hiện đầy đủ tác giả, giấy phép, đường dẫn nguồn và nút mở tệp gốc.
     */
    public function show(string $id): void
    {
        $image = $this->repos->images->findById($id);
        if ($image === null || (($image['status'] ?? '') !== 'published' && !is_admin())) {
            http_response_code(404);
            render_view('gallery/not_found', ['pageTitle' => 'Không tìm thấy ảnh']);
            return;
        }

        $collection = $this->repos->collections->findById((string) ($image['collection_id'] ?? ''));
        $lic = license_info((string) ($image['license_code'] ?? ''), (string) ($image['license_url'] ?? ''));

        render_view('gallery/detail', [
            'pageTitle' => (string) $image['title'],
            'image' => $image,
            'collection' => $collection,
            'license' => $lic,
        ]);
    }

    /**
     * Public Read JSON API (CORS enabled) cho trang nhúng độc lập & kiểm thử tự động PHP-Python.
     */
    public function apiPublicSearch(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            json_response(['status' => 'ok'], 200, true);
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        $collectionSlug = trim((string) ($_GET['collection'] ?? ''));
        $limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : AppConfig::defaultTopK();
        $mode = (string) ($_GET['mode'] ?? 'hybrid');
        if (!in_array($mode, ['hybrid', 'vision_only', 'meta_only'], true)) {
            $mode = 'hybrid';
        }
        $applyThreshold = (($_GET['apply_threshold'] ?? '1') !== '0');

        $collections = $this->repos->collections->all(true);
        $colById = [];
        $activeColId = null;
        foreach ($collections as $c) {
            $colById[(string) $c['id']] = $c;
            if ($collectionSlug !== '' && (string) ($c['slug'] ?? '') === $collectionSlug) {
                $activeColId = (string) $c['id'];
            }
        }

        if ($collectionSlug !== '' && $activeColId === null) {
            json_response([
                'status' => 'ok',
                'query' => $query,
                'count' => 0,
                'results' => [],
                'message' => 'Không tìm thấy bộ sưu tập được chọn.',
            ], 200, true);
        }

        $formatItem = static function (array $img, ?array $scoreData) use ($colById): array {
            $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
            $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
            return [
                'id' => (string) $img['id'],
                'title' => (string) $img['title'],
                'description_tags' => (string) ($img['description_tags'] ?? ''),
                'collection_name' => $col !== null ? (string) $col['name'] : '',
                'collection_slug' => $col !== null ? (string) $col['slug'] : '',
                'thumb_url' => absolute_url((string) $img['thumb_path']),
                'original_url' => absolute_url((string) $img['file_path']),
                'detail_url' => absolute_url('/image/' . urlencode((string) $img['id'])),
                'author_name' => (string) $img['author_name'],
                'source_url' => (string) $img['source_url'],
                'license_code' => (string) $img['license_code'],
                'license_label' => $lic['label'],
                'license_url' => $lic['url'],
                'attribution_note' => (string) ($img['attribution_note'] ?? ''),
                'score' => $scoreData !== null ? (float) ($scoreData['score'] ?? 0.0) : null,
                'vision_score' => $scoreData !== null ? (float) ($scoreData['vision_score'] ?? 0.0) : null,
                'meta_score' => $scoreData['meta_score'] ?? null,
                'siglip_prob' => $scoreData !== null ? (float) ($scoreData['siglip_prob'] ?? 0.0) : null,
            ];
        };

        if ($query === '') {
            $filters = ['status' => 'published'];
            if ($activeColId !== null) {
                $filters['collection_id'] = $activeColId;
            }
            $list = array_slice($this->repos->images->list($filters, true), 0, $limit);
            $out = array_map(static fn(array $img): array => $formatItem($img, null), $list);
            json_response([
                'status' => 'ok',
                'query' => '',
                'count' => count($out),
                'results' => $out,
            ], 200, true);
        }

        $this->sync->ensurePythonVectorsLoaded();
        $candidateIds = $this->repos->images->listPublishedIds($activeColId);
        if (empty($candidateIds)) {
            json_response([
                'status' => 'ok',
                'query' => $query,
                'count' => 0,
                'results' => [],
            ], 200, true);
        }

        $res = $this->python->search($query, $candidateIds, $limit, $mode, AppConfig::hybridAlpha(), $applyThreshold);
        if (!$res['ok'] || !is_array($res['data'])) {
            json_response([
                'status' => 'error',
                'query' => $query,
                'error' => (string) ($res['error'] ?? 'Dịch vụ AI Python hiện không phản hồi.'),
                'results' => [],
            ], 503, true);
        }

        $rankedIds = [];
        $scoreMap = [];
        foreach (($res['data']['results'] ?? []) as $r) {
            $imgId = (string) ($r['image_id'] ?? '');
            if ($imgId !== '') {
                $rankedIds[] = $imgId;
                $scoreMap[$imgId] = $r;
            }
        }

        $foundMap = $this->repos->images->findByIds($rankedIds, true);
        $out = [];
        foreach ($rankedIds as $imgId) {
            if (!isset($foundMap[$imgId])) {
                continue;
            }
            $out[] = $formatItem($foundMap[$imgId], $scoreMap[$imgId]);
        }

        json_response([
            'status' => 'ok',
            'query' => $query,
            'mode' => $mode,
            'latency_ms' => (int) ($res['data']['latency_ms'] ?? 0),
            'count' => count($out),
            'results' => $out,
        ], 200, true);
    }

    public function apiPublicCollections(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            json_response(['status' => 'ok'], 200, true);
        }
        $cols = $this->repos->collections->all(true);
        json_response(['status' => 'ok', 'collections' => $cols], 200, true);
    }
}
