<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;
use App\Services\RateLimiterService;

final class GalleryController
{
    private RateLimiterService $limiter;

    public function __construct(
        private RepositoryFactory $repos,
        private PythonClientService $python,
        private IndexSyncService $sync,
        ?RateLimiterService $limiter = null
    ) {
        $this->limiter = $limiter ?? new RateLimiterService();
    }

    /**
     * Trang chủ giới thiệu (/) khi người dùng truy cập trực tiếp không kèm bộ lọc;
     * nếu có tham số tìm kiếm/lọc/phân trang (?q=, ?collection=, ?page=, ?limit=...)
     * tự động phục vụ giao diện Kho ảnh & Tra cứu để tương thích ngược tuyệt đối.
     */
    public function homeOrGallery(): void
    {
        $hasGalleryParams = isset($_GET['q'])
            || isset($_GET['collection'])
            || isset($_GET['license'])
            || isset($_GET['page'])
            || isset($_GET['limit'])
            || isset($_GET['sort']);

        if ($hasGalleryParams) {
            $this->index();
            return;
        }

        $collections = $this->repos->collections->all(true);
        $published = $this->repos->images->list(['status' => 'published'], true);

        $colById = [];
        $countByCol = [];
        $coverByCol = [];
        foreach ($collections as $c) {
            $cid = (string) $c['id'];
            $colById[$cid] = $c;
            $countByCol[$cid] = 0;
        }
        foreach ($published as $img) {
            $cid = (string) ($img['collection_id'] ?? '');
            if (isset($countByCol[$cid])) {
                $countByCol[$cid]++;
                if (!isset($coverByCol[$cid])) {
                    $coverByCol[$cid] = $img;
                }
            }
        }

        // Chọn 3 ảnh nổi bật cho Floating Organic Cards ở Hero và 6 ảnh đa chủ đề cho lưới 3 cột 4/5
        $preferredHeroIds = ['img-01', 'img-25', 'img-27'];
        $preferredFeaturedIds = ['img-01', 'img-07', 'img-09', 'img-25', 'img-27', 'img-28', 'img-02', 'img-10'];
        $byId = [];
        foreach ($published as $img) {
            $byId[(string) $img['id']] = $img;
        }

        $heroImages = [];
        foreach ($preferredHeroIds as $pid) {
            if (isset($byId[$pid])) {
                $heroImages[] = $byId[$pid];
            }
        }
        if (count($heroImages) < 3) {
            foreach ($published as $img) {
                if (!in_array($img, $heroImages, true)) {
                    $heroImages[] = $img;
                }
                if (count($heroImages) >= 3) {
                    break;
                }
            }
        }

        $featuredImages = [];
        foreach ($preferredFeaturedIds as $pid) {
            if (isset($byId[$pid])) {
                $featuredImages[] = $byId[$pid];
            }
            if (count($featuredImages) >= 6) {
                break;
            }
        }
        if (count($featuredImages) < 6) {
            foreach ($published as $img) {
                if (!in_array($img, $featuredImages, true)) {
                    $featuredImages[] = $img;
                }
                if (count($featuredImages) >= 6) {
                    break;
                }
            }
        }

        render_view('gallery/home', [
            'pageTitle' => 'Trang chủ giới thiệu',
            'collections' => $collections,
            'colById' => $colById,
            'countByCol' => $countByCol,
            'coverByCol' => $coverByCol,
            'totalPublished' => count($published),
            'totalCollections' => count($collections),
            'heroImages' => $heroImages,
            'featuredImages' => $featuredImages,
        ], 'landing');
    }

    /**
     * Trang Kho ảnh & Tra cứu (/gallery): Duyệt kho ảnh + Tìm kiếm theo mô tả tiếng Việt.
     */
    public function index(): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));
        $collectionSlug = trim((string) ($_GET['collection'] ?? ''));
        $licenseCode = trim((string) ($_GET['license'] ?? ''));
        $limit = isset($_GET['limit']) ? max(1, min(60, (int) $_GET['limit'])) : AppConfig::defaultTopK();
        $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $sort = (string) ($_GET['sort'] ?? 'newest');
        if (!in_array($sort, ['newest', 'title_asc', 'license'], true)) {
            $sort = 'newest';
        }
        $pagination = null;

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
            $browseLimit = isset($_GET['limit']) ? $limit : max(24, $limit);
            $paged = $this->repos->images->listPaginated($filters, $page, $browseLimit, $sort, true);
            $items = $paged['items'];
            $totalPublishedCount = $paged['total'];
            $limit = $browseLimit;
            $pagination = [
                'page' => $paged['page'],
                'per_page' => $paged['per_page'],
                'total' => $paged['total'],
                'total_pages' => $paged['total_pages'],
            ];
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
            'sort' => $sort,
            'pagination' => $pagination,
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

        // Tìm tối đa 4 ảnh tương tự về mặt thị giác (SigLIP Image-to-Image)
        $similarImages = [];
        if (($image['status'] ?? '') === 'published') {
            $this->sync->ensurePythonVectorsLoaded();
            $candidateIds = $this->repos->images->listPublishedIds();
            $simRes = $this->python->similar((string) $image['id'], $candidateIds, 4);
            if ($simRes['ok'] && is_array($simRes['data'])) {
                $simIds = [];
                $simScoreMap = [];
                foreach (($simRes['data']['results'] ?? []) as $row) {
                    $sid = (string) ($row['image_id'] ?? '');
                    if ($sid !== '' && $sid !== (string) $image['id']) {
                        $simIds[] = $sid;
                        $simScoreMap[$sid] = $row;
                    }
                }
                $foundSim = $this->repos->images->findByIds($simIds, true);
                foreach ($simIds as $sid) {
                    if (isset($foundSim[$sid])) {
                        $simImg = $foundSim[$sid];
                        $simImg['_score'] = $simScoreMap[$sid];
                        $similarImages[] = $simImg;
                    }
                }
            }
        }

        render_view('gallery/detail', [
            'pageTitle' => (string) $image['title'],
            'image' => $image,
            'collection' => $collection,
            'license' => $lic,
            'similarImages' => $similarImages,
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

        $rl = $this->limiter->hit(
            'api_search',
            RateLimiterService::clientIp(),
            AppConfig::rateLimitSearchMax(),
            AppConfig::rateLimitSearchWindow()
        );
        header('X-RateLimit-Remaining: ' . $rl['remaining']);
        if (!$rl['allowed']) {
            header('Retry-After: ' . $rl['retry_after']);
            json_response([
                'status' => 'error',
                'error' => "Bạn gửi quá nhiều yêu cầu tìm kiếm. Vui lòng thử lại sau {$rl['retry_after']} giây.",
                'results' => [],
            ], 429, true);
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        $collectionSlug = trim((string) ($_GET['collection'] ?? ''));
        $licenseCode = trim((string) ($_GET['license'] ?? ''));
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
            if ($licenseCode !== '') {
                $filters['license_code'] = $licenseCode;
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
        $candidateIds = $this->repos->images->listPublishedIds($activeColId, $licenseCode !== '' ? $licenseCode : null);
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

    /**
     * Public JSON API tìm ảnh tương tự theo thị giác (CORS enabled).
     */
    public function apiPublicSimilar(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            json_response(['status' => 'ok'], 200, true);
        }

        $imageId = trim((string) ($_GET['id'] ?? ''));
        $limit = isset($_GET['limit']) ? max(1, min(20, (int) $_GET['limit'])) : 4;
        if ($imageId === '') {
            json_response(['status' => 'error', 'error' => 'Thiếu tham số id ảnh nguồn.', 'results' => []], 400, true);
        }

        $source = $this->repos->images->findById($imageId);
        if ($source === null || ($source['status'] ?? '') !== 'published') {
            json_response(['status' => 'error', 'error' => 'Không tìm thấy ảnh công bố tương ứng.', 'results' => []], 404, true);
        }

        $this->sync->ensurePythonVectorsLoaded();
        $candidateIds = $this->repos->images->listPublishedIds();
        $res = $this->python->similar($imageId, $candidateIds, $limit);
        if (!$res['ok'] || !is_array($res['data'])) {
            json_response([
                'status' => 'error',
                'error' => (string) ($res['error'] ?? 'Dịch vụ AI Python hiện không phản hồi.'),
                'results' => [],
            ], 503, true);
        }

        $collections = $this->repos->collections->all(true);
        $colById = [];
        foreach ($collections as $c) {
            $colById[(string) $c['id']] = $c;
        }

        $simIds = [];
        $scoreMap = [];
        foreach (($res['data']['results'] ?? []) as $r) {
            $sid = (string) ($r['image_id'] ?? '');
            if ($sid !== '' && $sid !== $imageId) {
                $simIds[] = $sid;
                $scoreMap[$sid] = $r;
            }
        }

        $foundMap = $this->repos->images->findByIds($simIds, true);
        $out = [];
        foreach ($simIds as $sid) {
            if (!isset($foundMap[$sid])) {
                continue;
            }
            $img = $foundMap[$sid];
            $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
            $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
            $out[] = [
                'id' => (string) $img['id'],
                'title' => (string) $img['title'],
                'collection_name' => $col !== null ? (string) $col['name'] : '',
                'thumb_url' => absolute_url((string) $img['thumb_path']),
                'original_url' => absolute_url((string) $img['file_path']),
                'detail_url' => absolute_url('/image/' . urlencode((string) $img['id'])),
                'author_name' => (string) $img['author_name'],
                'source_url' => (string) $img['source_url'],
                'license_code' => (string) $img['license_code'],
                'license_url' => $lic['url'],
                'score' => (float) ($scoreMap[$sid]['score'] ?? 0.0),
            ];
        }

        json_response([
            'status' => 'ok',
            'source_image_id' => $imageId,
            'latency_ms' => (int) ($res['data']['latency_ms'] ?? 0),
            'count' => count($out),
            'results' => $out,
        ], 200, true);
    }

    /**
     * Public JSON API gợi ý từ khóa liên quan động khi người dùng gõ trong ô tìm kiếm (CORS enabled).
     * Chỉ trả về các từ/cụm từ liên quan trực tiếp tới từ khóa đang gõ từ các ảnh đang công bố (published).
     */
    public function apiPublicSuggest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            json_response(['status' => 'ok'], 200, true);
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        $collectionSlug = trim((string) ($_GET['collection'] ?? ''));
        $licenseCode = trim((string) ($_GET['license'] ?? ''));
        $limit = isset($_GET['limit']) ? max(1, min(15, (int) $_GET['limit'])) : 8;

        if ($query === '') {
            json_response([
                'status' => 'ok',
                'query' => '',
                'suggestions' => [],
            ], 200, true);
        }

        $collections = $this->repos->collections->all(true);
        $activeColId = null;
        foreach ($collections as $c) {
            if ($collectionSlug !== '' && (string) ($c['slug'] ?? '') === $collectionSlug) {
                $activeColId = (string) $c['id'];
                break;
            }
        }
        if ($collectionSlug !== '' && $activeColId === null) {
            json_response([
                'status' => 'ok',
                'query' => $query,
                'suggestions' => [],
            ], 200, true);
        }

        $filters = ['status' => 'published'];
        if ($activeColId !== null) {
            $filters['collection_id'] = $activeColId;
        }
        if ($licenseCode !== '') {
            $filters['license_code'] = $licenseCode;
        }
        $publishedImages = $this->repos->images->list($filters, true);
        $publishedIdSet = [];
        foreach ($publishedImages as $img) {
            $publishedIdSet[(string) $img['id']] = true;
        }

        $qLower = mb_strtolower(preg_replace('/\s+/u', ' ', $query) ?? $query, 'UTF-8');
        $qAscii = self::stripVietnameseAccents($qLower);
        $queryHasAccents = ($qLower !== $qAscii);
        $needle = $queryHasAccents ? $qLower : $qAscii;
        $wordPrefixPattern = '/(?:^|[^\p{L}\p{N}])' . preg_quote($needle, '/') . '/u';

        $scored = [];
        $consider = static function (string $rawText, string $type, int $basePriority) use (
            &$scored,
            $queryHasAccents,
            $needle,
            $wordPrefixPattern
        ): void {
            $text = trim(preg_replace('/\s+/u', ' ', $rawText) ?? $rawText);
            if ($text === '' || mb_strlen($text, 'UTF-8') < 2) {
                return;
            }
            $hayLower = mb_strtolower($text, 'UTF-8');
            $haystack = $queryHasAccents ? $hayLower : self::stripVietnameseAccents($hayLower);

            if (!preg_match($wordPrefixPattern, $haystack)) {
                return;
            }

            $key = $hayLower;
            $rank = $basePriority;
            if (str_starts_with($haystack, $needle)) {
                $rank += 25;
            }
            // Ưu tiên cụm từ ngắn gọn, tự nhiên hơn câu quá dài
            $lenPenalty = (int) min(20, floor(mb_strlen($text, 'UTF-8') / 10));
            $rank -= $lenPenalty;

            if (!isset($scored[$key]) || $rank > $scored[$key]['rank']) {
                $scored[$key] = [
                    'text' => $text,
                    'type' => $type,
                    'rank' => $rank,
                ];
            }
        };

        // 1. Ưu tiên các cụm mô tả mẫu (eval_queries) có ảnh mục tiêu đang published
        foreach ($this->repos->evalQueries->allWithTargets() as $eq) {
            $exactIds = $eq['exact_image_ids'] ?? [];
            $hasValidTarget = empty($exactIds);
            foreach ($exactIds as $eid) {
                if (isset($publishedIdSet[(string) $eid])) {
                    $hasValidTarget = true;
                    break;
                }
            }
            if ($hasValidTarget) {
                $consider((string) ($eq['query_text'] ?? ''), 'query', 100);
            }
        }

        // 2. Tiêu đề ảnh công bố & các cụm ngắn trích từ tiêu đề
        foreach ($publishedImages as $img) {
            $title = trim((string) ($img['title'] ?? ''));
            if ($title !== '') {
                $consider($title, 'title', 80);
                // Tách cụm ngắn trước từ nối "với / bên / tại / có / ở / giữa" để gợi ý gọn hơn
                $shortParts = preg_split('/\s+(?:với|bên|tại|ở|giữa|và)\s+/iu', $title) ?: [];
                foreach ($shortParts as $sp) {
                    $sp = trim((string) $sp, " ,.;:-");
                    if ($sp !== '' && $sp !== $title && mb_strlen($sp, 'UTF-8') >= 4) {
                        $consider($sp, 'phrase', 85);
                    }
                }
            }
        }

        // 3. Chỉ fallback sang description_tags khi tiêu đề & mô tả mẫu chưa có gợi ý nào khớp
        if (empty($scored)) {
            foreach ($publishedImages as $img) {
                $tags = trim((string) ($img['description_tags'] ?? ''));
                if ($tags === '') {
                    continue;
                }
                $tagParts = preg_split('/[,;.|]+/u', $tags) ?: [];
                foreach ($tagParts as $tp) {
                    $tp = trim((string) $tp);
                    if ($tp !== '' && mb_strlen($tp, 'UTF-8') >= 4 && mb_strlen($tp, 'UTF-8') <= 60) {
                        $consider($tp, 'tag', 50);
                    }
                }
            }
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['rank'] !== $b['rank']) {
                return $b['rank'] <=> $a['rank'];
            }
            return mb_strlen($a['text'], 'UTF-8') <=> mb_strlen($b['text'], 'UTF-8');
        });

        $suggestions = array_map(
            static fn(array $item): array => [
                'text' => $item['text'],
                'type' => $item['type'],
            ],
            array_slice(array_values($scored), 0, $limit)
        );

        json_response([
            'status' => 'ok',
            'query' => $query,
            'count' => count($suggestions),
            'suggestions' => $suggestions,
        ], 200, true);
    }

    private static function stripVietnameseAccents(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
        ];
        return strtr($lower, $map);
    }
}
