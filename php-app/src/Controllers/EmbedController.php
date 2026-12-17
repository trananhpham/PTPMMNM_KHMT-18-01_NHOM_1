<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;

/**
 * Chức năng 5: Nhúng thư viện ảnh sang trang mẫu khác.
 * Luôn hiển thị đầy đủ tác giả, giấy phép và nút mở ảnh gốc (URL tuyệt đối) kể cả trên di động.
 */
final class EmbedController
{
    public function __construct(
        private RepositoryFactory $repos,
        private PythonClientService $python,
        private IndexSyncService $sync
    ) {
    }

    public function widget(): void
    {
        // Cho phép nhúng iframe trên các trang độc lập khác
        header('X-Frame-Options: ALLOWALL');
        header('Content-Security-Policy: frame-ancestors *');

        $query = trim((string) ($_GET['q'] ?? ''));
        $collectionSlug = trim((string) ($_GET['collection'] ?? ''));
        $orientation = normalize_orientation(isset($_GET['orientation']) ? (string) $_GET['orientation'] : '');
        $limit = isset($_GET['limit']) ? max(1, min(30, (int) $_GET['limit'])) : AppConfig::defaultTopK();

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

        $items = [];
        $searchError = null;

        if ($query !== '') {
            $this->sync->ensurePythonVectorsLoaded();
            if ($orientation !== '') {
                $filters = ['status' => 'published'];
                if ($activeColId !== null) {
                    $filters['collection_id'] = $activeColId;
                }
                $candidateIds = [];
                foreach ($this->repos->images->list($filters, true) as $rowImg) {
                    if (image_dimensions_and_orientation($rowImg)['orientation'] === $orientation) {
                        $candidateIds[] = (string) $rowImg['id'];
                    }
                }
            } else {
                $candidateIds = $this->repos->images->listPublishedIds($activeColId);
            }
            if (!empty($candidateIds)) {
                $res = $this->python->search($query, $candidateIds, $limit, 'hybrid', AppConfig::hybridAlpha(), true);
                if (!$res['ok'] || !is_array($res['data'])) {
                    $searchError = (string) ($res['error'] ?? 'Dịch vụ tìm kiếm tạm thời gián đoạn.');
                } else {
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
                    foreach ($rankedIds as $imgId) {
                        if (isset($foundMap[$imgId])) {
                            $img = enrich_image_orientation($foundMap[$imgId]);
                            if ($orientation !== '' && ($img['orientation'] ?? '') !== $orientation) {
                                continue;
                            }
                            $img['_score'] = $scoreMap[$imgId];
                            $items[] = $img;
                        }
                    }
                }
            }
        } else {
            $filters = ['status' => 'published'];
            if ($activeColId !== null) {
                $filters['collection_id'] = $activeColId;
            }
            $allItems = $this->repos->images->list($filters, true);
            if ($orientation !== '') {
                $allItems = array_values(array_filter(
                    $allItems,
                    static fn(array $img): bool => image_dimensions_and_orientation($img)['orientation'] === $orientation
                ));
            }
            $items = array_slice($allItems, 0, $limit);
        }

        render_view('embed/widget', [
            'pageTitle' => 'Thư viện ảnh nhúng',
            'query' => $query,
            'collections' => $collections,
            'colById' => $colById,
            'activeCollection' => $activeCollection,
            'orientation' => $orientation,
            'limit' => $limit,
            'items' => $items,
            'searchError' => $searchError,
        ], 'none');
    }

    public function generator(): void
    {
        $collections = $this->repos->collections->all(true);
        $selectedSlug = trim((string) ($_GET['collection'] ?? ''));
        $selectedOrientation = normalize_orientation(isset($_GET['orientation']) ? (string) $_GET['orientation'] : '');
        $sampleQuery = trim((string) ($_GET['q'] ?? 'phòng máy có bảng trắng'));
        $limit = isset($_GET['limit']) ? max(1, min(30, (int) $_GET['limit'])) : 6;

        $params = [];
        if ($selectedSlug !== '') {
            $params['collection'] = $selectedSlug;
        }
        if ($selectedOrientation !== '') {
            $params['orientation'] = $selectedOrientation;
        }
        if ($sampleQuery !== '') {
            $params['q'] = $sampleQuery;
        }
        $params['limit'] = $limit;

        $embedUrl = absolute_url('/embed?' . http_build_query($params));
        $apiUrl = absolute_url('/api/public/search?' . http_build_query($params));

        render_view('embed/generator', [
            'pageTitle' => 'Nhúng thư viện ảnh sang trang khác',
            'collections' => $collections,
            'selectedSlug' => $selectedSlug,
            'selectedOrientation' => $selectedOrientation,
            'sampleQuery' => $sampleQuery,
            'limit' => $limit,
            'embedUrl' => $embedUrl,
            'apiUrl' => $apiUrl,
        ]);
    }
}
