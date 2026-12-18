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
            || isset($_GET['orientation'])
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

        // Lập bảng tra cứu nhanh theo ID cho 36 ảnh vệ tinh nổi bật và 20 bìa album thực tế
        $byId = [];
        foreach ($published as $img) {
            $byId[(string) $img['id']] = $img;
        }

        // Chọn 36 ảnh thực tế phân tán đều khắp các bộ sưu tập cho Section 3 (Neural Vault)
        $preferredFeaturedIds = ['img-01', 'img-07', 'img-09', 'img-25', 'img-27', 'img-28'];
        $featuredImages = [];
        $usedFeaturedIds = [];
        foreach ($preferredFeaturedIds as $pid) {
            if (isset($byId[$pid])) {
                $featuredImages[] = $byId[$pid];
                $usedFeaturedIds[$pid] = true;
            }
        }
        // Bổ sung ảnh đại diện từ tất cả bộ sưu tập và phân tán đều khắp kho để đủ 36 ảnh vệ tinh đa dạng
        foreach ($coverByCol as $cid => $coverImg) {
            $fid = (string) ($coverImg['id'] ?? '');
            if ($fid !== '' && !isset($usedFeaturedIds[$fid])) {
                $featuredImages[] = $coverImg;
                $usedFeaturedIds[$fid] = true;
            }
            if (count($featuredImages) >= 36) {
                break;
            }
        }
        if (count($featuredImages) < 36 && !empty($published)) {
            $step = max(1, (int) floor(count($published) / 40));
            for ($idx = 0; $idx < count($published) && count($featuredImages) < 36; $idx += $step) {
                $img = $published[$idx];
                $fid = (string) ($img['id'] ?? '');
                if ($fid !== '' && !isset($usedFeaturedIds[$fid])) {
                    $featuredImages[] = $img;
                    $usedFeaturedIds[$fid] = true;
                }
            }
            foreach ($published as $img) {
                if (count($featuredImages) >= 36) {
                    break;
                }
                $fid = (string) ($img['id'] ?? '');
                if ($fid !== '' && !isset($usedFeaturedIds[$fid])) {
                    $featuredImages[] = $img;
                    $usedFeaturedIds[$fid] = true;
                }
            }
        }

        // Xây dựng đúng 20 album bìa folder từ 8 bộ sưu tập gốc + 12 chủ đề thực tế trong kho 1.000 ảnh
        $colBySlug = [];
        foreach ($collections as $c) {
            $colBySlug[(string) $c['slug']] = $c;
        }

        $folderSpecs = [
            // 8 bộ sưu tập gốc (liên kết trực tiếp /gallery?collection=...)
            ['type' => 'col', 'slug' => 'thien-nhien-va-kien-truc-viet-nam', 'title' => 'Thiên nhiên & Kiến trúc Việt Nam', 'cover' => 'img-28', 'tab' => '#10B981', 'ink' => '#FFFFFF', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'vịnh hạ long, hội an, hà nội, ninh bình'],
            ['type' => 'col', 'slug' => 'phong-may-va-lop-hoc', 'title' => 'Phòng máy tính & Lớp học', 'cover' => 'img-01', 'tab' => '#2563EB', 'ink' => '#FFFFFF', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'phòng máy tính, bảng trắng, giảng đường'],
            ['type' => 'col', 'slug' => 'thu-vien-va-goc-hoc-tap', 'title' => 'Thư viện & Góc học tập', 'cover' => 'img-07', 'tab' => '#FACC15', 'ink' => '#1D1D1F', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'thư viện, giá sách gỗ, không gian đọc'],
            ['type' => 'col', 'slug' => 'am-thuc-viet-nam-va-do-uong', 'title' => 'Ẩm thực Việt Nam & Đồ uống', 'cover' => 'exp-877', 'tab' => '#EF4444', 'ink' => '#FFFFFF', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'phở hà nội, bánh mì, gỏi cuốn, cà phê'],
            ['type' => 'col', 'slug' => 'doi-song-va-do-vat', 'title' => 'Đời sống & Đồ vật quen thuộc', 'cover' => 'img-09', 'tab' => '#F59E0B', 'ink' => '#1D1D1F', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'bàn gỗ laptop, đồng hồ, đồ vật hàng ngày'],
            ['type' => 'col', 'slug' => 'cong-nghe-giao-thong-va-do-thi', 'title' => 'Công nghệ, Giao thông & Đô thị', 'cover' => 'exp-1115', 'tab' => '#4F46E5', 'ink' => '#FFFFFF', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'đô thị, xe đạp, cầu đường, kiến trúc'],
            ['type' => 'col', 'slug' => 'dong-vat-va-thien-nhien-hoang-da', 'title' => 'Động vật & Thiên nhiên hoang dã', 'cover' => 'exp-1087', 'tab' => '#16A34A', 'ink' => '#FFFFFF', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'gấu trúc, mèo, chim hoang dã, rừng xanh'],
            ['type' => 'col', 'slug' => 'khuon-vien-va-hoi-truong', 'title' => 'Khuôn viên & Hội trường', 'cover' => 'exp-853', 'tab' => '#0284C7', 'ink' => '#FFFFFF', 'cat' => 'Bộ sưu tập gốc', 'tags' => 'sân trường, giảng đường, công viên cây xanh'],
            // 12 chủ đề thực tế trích xuất từ 1.000 ảnh (liên kết trực tiếp /gallery?q=...)
            ['type' => 'topic', 'kw' => 'hạ long', 'q' => 'vịnh hạ long có núi đá và thuyền', 'title' => 'Vịnh Hạ Long & Biển đảo', 'cover' => 'exp-738', 'tab' => '#06B6D4', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề di sản', 'tags' => 'núi đá vôi, thuyền du lịch, nước xanh ngọc'],
            ['type' => 'topic', 'kw' => 'hội an', 'q' => 'phố cổ hội an đèn lồng', 'title' => 'Phố cổ Hội An & Đèn lồng', 'cover' => 'exp-973', 'tab' => '#F97316', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề di sản', 'tags' => 'phố cổ hội an, đèn lồng, kiến trúc mái ngói'],
            ['type' => 'topic', 'kw' => 'hà nội', 'q' => 'hà nội hồ hoàn kiếm', 'title' => 'Hà Nội & Di sản Thủ đô', 'cover' => 'img-25', 'tab' => '#E11D48', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề di sản', 'tags' => 'hồ hoàn kiếm, tháp rùa, nhà hát lớn'],
            ['type' => 'topic', 'kw' => 'núi', 'q' => 'ninh bình núi đá sông nước', 'title' => 'Ninh Bình & Sơn thủy', 'cover' => 'exp-1016', 'tab' => '#0D9488', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề thiên nhiên', 'tags' => 'tràng an, tam cốc, thuyền nan, núi non'],
            ['type' => 'topic', 'kw' => 'cà phê', 'q' => 'cốc cà phê nóng', 'title' => 'Cà phê & Không gian làm việc', 'cover' => 'exp-903', 'tab' => '#B45309', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề đời sống', 'tags' => 'latte art, bàn gỗ, quán cà phê sáng'],
            ['type' => 'topic', 'kw' => 'bánh', 'q' => 'bánh mì việt nam', 'title' => 'Bánh mì & Ẩm thực đường phố', 'cover' => 'exp-880', 'tab' => '#D97706', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề ẩm thực', 'tags' => 'bánh mì giòn, món ăn truyền thống Việt'],
            ['type' => 'topic', 'kw' => 'mèo', 'q' => 'chú mèo', 'title' => 'Mèo & Thú cưng', 'cover' => 'exp-1091', 'tab' => '#EC4899', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề động vật', 'tags' => 'mèo nhà, thú cưng, chân dung động vật'],
            ['type' => 'topic', 'kw' => 'chim', 'q' => 'chim hoang dã', 'title' => 'Chim & Thế giới tự nhiên', 'cover' => 'exp-1041', 'tab' => '#0EA5E9', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề động vật', 'tags' => 'chim bói cá, cánh chim tự nhiên'],
            ['type' => 'topic', 'kw' => 'biển', 'q' => 'biển hoàng hôn', 'title' => 'Biển xanh & Hoàng hôn', 'cover' => 'exp-1063', 'tab' => '#F43F5E', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề thiên nhiên', 'tags' => 'bờ biển, sóng nước, ánh nắng hoàng hôn'],
            ['type' => 'topic', 'kw' => 'thí nghiệm', 'q' => 'phòng thí nghiệm điện tử', 'title' => 'Khoa học & Phòng thí nghiệm', 'cover' => 'img-20', 'tab' => '#4338CA', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề học thuật', 'tags' => 'mạch điện, máy đo dao động, phòng lab'],
            ['type' => 'topic', 'kw' => 'đàn', 'q' => 'đàn violin nhạc cụ', 'title' => 'Âm nhạc & Nhạc cụ cổ điển', 'cover' => 'exp-1154', 'tab' => '#9333EA', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề nghệ thuật', 'tags' => 'đàn violin, nhạc cụ gỗ, nghệ thuật'],
            ['type' => 'topic', 'kw' => 'đồng hồ', 'q' => 'đồng hồ', 'title' => 'Đồng hồ & Đồ vật tinh xảo', 'cover' => 'exp-1138', 'tab' => '#334155', 'ink' => '#FFFFFF', 'cat' => 'Chủ đề đời sống', 'tags' => 'đồng hồ đeo tay, phụ kiện, chế tác'],
        ];

        $albumFolders = [];
        foreach ($folderSpecs as $spec) {
            $coverImg = $byId[$spec['cover']] ?? null;
            $realCount = 0;
            $href = '/gallery';
            $desc = '';
            if ($spec['type'] === 'col') {
                $colRow = $colBySlug[$spec['slug']] ?? null;
                if ($colRow !== null) {
                    $cid = (string) $colRow['id'];
                    $realCount = (int) ($countByCol[$cid] ?? 0);
                    if ($coverImg === null && isset($coverByCol[$cid])) {
                        $coverImg = $coverByCol[$cid];
                    }
                    $desc = (string) ($colRow['description'] ?? '');
                }
                $href = '/gallery?collection=' . urlencode((string) $spec['slug']);
            } else {
                $kwLow = mb_strtolower((string) $spec['kw'], 'UTF-8');
                foreach ($published as $pImg) {
                    $hay = mb_strtolower(((string) ($pImg['title'] ?? '')) . ' ' . ((string) ($pImg['description_tags'] ?? '')), 'UTF-8');
                    if (mb_strpos($hay, $kwLow) !== false) {
                        $realCount++;
                        if ($coverImg === null) {
                            $coverImg = $pImg;
                        }
                    }
                }
                $href = '/gallery?q=' . urlencode((string) $spec['q']);
                $desc = 'Tuyển chọn ảnh thực tế khớp ngữ nghĩa chủ đề ' . $spec['title'] . ' trên nền tảng SigLIP 768D.';
            }

            if ($coverImg === null || $realCount <= 0) {
                continue;
            }
            $albumFolders[] = [
                'title' => (string) $spec['title'],
                'category' => (string) $spec['cat'],
                'count' => $realCount,
                'tags' => (string) $spec['tags'],
                'desc' => $desc,
                'href' => $href,
                'tab' => (string) $spec['tab'],
                'ink' => (string) $spec['ink'],
                'thumb' => absolute_url((string) ($coverImg['thumb_path'] ?? '')),
                'author' => (string) ($coverImg['author_name'] ?? 'Wikimedia Commons'),
                'license' => (string) ($coverImg['license_code'] ?? 'CC-BY-SA-4.0'),
            ];
        }

        render_view('gallery/home', [
            'pageTitle' => 'Trang chủ giới thiệu',
            'collections' => $collections,
            'totalPublished' => count($published),
            'totalCollections' => count($collections),
            'featuredImages' => $featuredImages,
            'albumFolders' => $albumFolders,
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
        $orientation = normalize_orientation(isset($_GET['orientation']) ? (string) $_GET['orientation'] : '');
        $limit = isset($_GET['limit']) ? max(1, min(60, (int) $_GET['limit'])) : max(24, AppConfig::defaultTopK());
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
            $candidateIds = $this->listPublishedCandidateIds($activeColId, $licenseCode !== '' ? $licenseCode : null, $orientation);

            if (empty($candidateIds)) {
                $items = [];
                $searchMeta = ['latency_ms' => 0, 'total_candidates' => 0, 'mode' => 'hybrid'];
                $this->logSearchSafe([
                    'query_text' => $query,
                    'search_type' => 'text',
                    'collection_slug' => $collectionSlug,
                    'license_code' => $licenseCode,
                    'orientation' => $orientation,
                    'result_count' => 0,
                    'top_score' => 0.0,
                    'latency_ms' => 0,
                ]);
            } else {
                // Lấy tối đa 120 ảnh đạt ngưỡng để hỗ trợ phân trang kết quả tìm kiếm (tránh cắt mất ảnh đúng sau hạng 24)
                $searchPoolLimit = max($limit, 120);
                $res = $this->python->search($query, $candidateIds, $searchPoolLimit, 'hybrid', AppConfig::hybridAlpha(), true);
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
                    $allMatched = [];
                    foreach ($rankedIds as $imgId) {
                        if (!isset($foundMap[$imgId])) {
                            continue;
                        }
                        $img = enrich_image_orientation($foundMap[$imgId]);
                        if ($orientation !== '' && ($img['orientation'] ?? '') !== $orientation) {
                            continue;
                        }
                        $img['_score'] = $scoreById[$imgId];
                        $allMatched[] = $img;
                    }

                    $totalMatches = count($allMatched);
                    $totalPages = max(1, (int) ceil($totalMatches / $limit));
                    $curPage = min($page, $totalPages);
                    $offset = ($curPage - 1) * $limit;
                    $items = array_slice($allMatched, $offset, $limit);
                    $pagination = [
                        'page' => $curPage,
                        'per_page' => $limit,
                        'total' => $totalMatches,
                        'total_pages' => $totalPages,
                    ];

                    $topScore = !empty($allMatched) ? (float) ($allMatched[0]['_score']['score'] ?? 0.0) : 0.0;
                    $this->logSearchSafe([
                        'query_text' => $query,
                        'search_type' => 'text',
                        'collection_slug' => $collectionSlug,
                        'license_code' => $licenseCode,
                        'orientation' => $orientation,
                        'result_count' => $totalMatches,
                        'top_score' => $topScore,
                        'latency_ms' => (int) ($searchMeta['latency_ms'] ?? 0),
                    ]);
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
            if ($orientation !== '') {
                $paged = $this->paginateWithOrientation($filters, $orientation, $page, $browseLimit, $sort);
            } else {
                $paged = $this->repos->images->listPaginated($filters, $page, $browseLimit, $sort, true);
                $paged['items'] = array_map('enrich_image_orientation', $paged['items']);
            }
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
            'orientation' => $orientation,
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

        $image = enrich_image_orientation($image);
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
        $orientation = normalize_orientation(isset($_GET['orientation']) ? (string) $_GET['orientation'] : '');
        $limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : AppConfig::defaultTopK();
        $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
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
            $img = enrich_image_orientation($img);
            $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
            $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
            $ori = (string) ($img['orientation'] ?? '');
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
                'width' => (int) ($img['width'] ?? 0),
                'height' => (int) ($img['height'] ?? 0),
                'orientation' => $ori,
                'orientation_label' => orientation_label($ori),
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
            $allList = $this->repos->images->list($filters, true);
            if ($orientation !== '') {
                $allList = array_values(array_filter(
                    $allList,
                    static fn(array $img): bool => image_dimensions_and_orientation($img)['orientation'] === $orientation
                ));
            }
            $list = array_slice($allList, 0, $limit);
            $out = array_map(static fn(array $img): array => $formatItem($img, null), $list);
            json_response([
                'status' => 'ok',
                'query' => '',
                'orientation' => $orientation,
                'count' => count($out),
                'results' => $out,
            ], 200, true);
        }

        $this->sync->ensurePythonVectorsLoaded();
        $candidateIds = $this->listPublishedCandidateIds($activeColId, $licenseCode !== '' ? $licenseCode : null, $orientation);
        if (empty($candidateIds)) {
            $this->logSearchSafe([
                'query_text' => $query,
                'search_type' => 'text',
                'collection_slug' => $collectionSlug,
                'license_code' => $licenseCode,
                'orientation' => $orientation,
                'result_count' => 0,
                'top_score' => 0.0,
                'latency_ms' => 0,
            ]);
            json_response([
                'status' => 'ok',
                'query' => $query,
                'orientation' => $orientation,
                'count' => 0,
                'results' => [],
            ], 200, true);
        }

        $searchPoolLimit = $applyThreshold ? max($limit * $page, 120) : ($limit * $page);
        $res = $this->python->search($query, $candidateIds, min(500, $searchPoolLimit), $mode, AppConfig::hybridAlpha(), $applyThreshold);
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
        $allOut = [];
        foreach ($rankedIds as $imgId) {
            if (!isset($foundMap[$imgId])) {
                continue;
            }
            $formatted = $formatItem($foundMap[$imgId], $scoreMap[$imgId]);
            if ($orientation !== '' && $formatted['orientation'] !== $orientation) {
                continue;
            }
            $allOut[] = $formatted;
        }

        $totalMatches = count($allOut);
        $totalPages = max(1, (int) ceil($totalMatches / $limit));
        $curPage = min($page, $totalPages);
        $out = array_slice($allOut, ($curPage - 1) * $limit, $limit);

        $latencyMs = (int) ($res['data']['latency_ms'] ?? 0);
        $topScore = !empty($allOut) ? (float) ($allOut[0]['score'] ?? 0.0) : 0.0;
        $this->logSearchSafe([
            'query_text' => $query,
            'search_type' => 'text',
            'collection_slug' => $collectionSlug,
            'license_code' => $licenseCode,
            'orientation' => $orientation,
            'result_count' => $totalMatches,
            'top_score' => $topScore,
            'latency_ms' => $latencyMs,
        ]);

        json_response([
            'status' => 'ok',
            'query' => $query,
            'mode' => $mode,
            'orientation' => $orientation,
            'latency_ms' => $latencyMs,
            'count' => count($out),
            'total_matches' => $totalMatches,
            'page' => $curPage,
            'total_pages' => $totalPages,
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
        $colNameById = [];
        $activeColId = null;
        foreach ($collections as $c) {
            $colNameById[(string) $c['id']] = (string) ($c['name'] ?? '');
            if ($collectionSlug !== '' && (string) ($c['slug'] ?? '') === $collectionSlug) {
                $activeColId = (string) $c['id'];
            }
        }
        if ($collectionSlug !== '' && $activeColId === null) {
            json_response([
                'status' => 'ok',
                'query' => $query,
                'count' => 0,
                'suggestions' => [],
                'related_images' => [],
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

        // Nhóm từ đồng nghĩa / liên quan mở rộng để gõ từ ngắn (vd: "xe", "hoa", "nhà", "ăn") luôn có ảnh liên quan phong phú
        $relatedExpansions = [
            'xe' => ['xe đạp', 'xe buýt', 'xe máy', 'ô tô', 'tàu hỏa', 'máy bay', 'giao thông', 'phương tiện'],
            'o to' => ['ô tô', 'xe buýt', 'xe đạp', 'giao thông'],
            'tau' => ['tàu hỏa', 'đường sắt', 'thuyền', 'máy bay'],
            'thuyen' => ['thuyền', 'vịnh hạ long', 'sông', 'biển'],
            'hoa' => ['hoa sen', 'hoa hướng dương', 'bông hoa', 'cánh bướm', 'vườn'],
            'cay' => ['cây xanh', 'vườn thực vật', 'rừng', 'công viên', 'hoa'],
            'nha' => ['nhà', 'tòa nhà', 'phố cổ', 'kiến trúc', 'hội trường', 'chùa'],
            'phong' => ['phòng máy', 'phòng thí nghiệm', 'phòng học', 'phòng đọc', 'giảng đường'],
            'sach' => ['sách', 'thư viện', 'hiệu sách', 'phòng đọc', 'sổ tay'],
            'an' => ['phở', 'bánh mì', 'gỏi cuốn', 'ẩm thực', 'trái cây', 'cà phê'],
            'do an' => ['phở', 'bánh mì', 'gỏi cuốn', 'ẩm thực', 'trái cây'],
            'uong' => ['cà phê', 'đồ uống', 'trà'],
            'thu' => ['con mèo', 'con chó', 'chim', 'bướm', 'thú cưng', 'động vật'],
            'dong vat' => ['con mèo', 'con chó', 'chim', 'bướm', 'động vật'],
            'bien' => ['biển', 'vịnh hạ long', 'đà nẵng', 'hoàng hôn', 'sóng'],
            'may' => ['phòng máy', 'máy chủ', 'máy bay', 'laptop', 'robot'],
        ];
        $expandedNeedles = $relatedExpansions[$qAscii] ?? [];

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

        // 2. Tiêu đề ảnh công bố, cụm ngắn sạch & chấm điểm ảnh liên quan trực quan
        $imageMatches = [];
        foreach ($publishedImages as $img) {
            $title = trim((string) ($img['title'] ?? ''));
            $tags = trim((string) ($img['description_tags'] ?? ''));
            $colName = $colNameById[(string) ($img['collection_id'] ?? '')] ?? '';

            if ($title !== '') {
                // Tách phần tiêu đề tiếng Việt chính trước dấu " — " để gợi ý từ khóa gọn, không trùng lặp
                $cleanTitle = trim(explode(' — ', $title, 2)[0]);
                $consider($cleanTitle, 'title', 82);
                $shortParts = preg_split('/\s+(?:với|bên|tại|ở|giữa|và)\s+/iu', $cleanTitle) ?: [];
                foreach ($shortParts as $sp) {
                    $sp = trim((string) $sp, " ,.;:-");
                    if ($sp !== '' && $sp !== $cleanTitle && mb_strlen($sp, 'UTF-8') >= 4) {
                        $consider($sp, 'phrase', 86);
                    }
                }
            }

            // Chấm điểm ảnh liên quan trực tiếp (tiêu đề + thẻ mô tả + tên bộ sưu tập + từ mở rộng)
            $titleLower = mb_strtolower($title, 'UTF-8');
            $tagsLower = mb_strtolower($tags, 'UTF-8');
            $colLower = mb_strtolower($colName, 'UTF-8');

            $titleHay = $queryHasAccents ? $titleLower : self::stripVietnameseAccents($titleLower);
            $tagsHay = $queryHasAccents ? $tagsLower : self::stripVietnameseAccents($tagsLower);
            $colHay = $queryHasAccents ? $colLower : self::stripVietnameseAccents($colLower);

            $imgRank = 0;
            if ($titleHay !== '' && preg_match($wordPrefixPattern, $titleHay)) {
                $imgRank += 120;
                if (str_starts_with($titleHay, $needle)) {
                    $imgRank += 25;
                }
            }
            if ($tagsHay !== '' && preg_match($wordPrefixPattern, $tagsHay)) {
                $imgRank += 85;
            }
            if ($colHay !== '' && preg_match($wordPrefixPattern, $colHay)) {
                $imgRank += 55;
            }

            if ($imgRank === 0 && !empty($expandedNeedles)) {
                $fullAsciiHay = self::stripVietnameseAccents($titleLower . ' ' . $tagsLower . ' ' . $colLower);
                foreach ($expandedNeedles as $expTerm) {
                    $expAscii = self::stripVietnameseAccents($expTerm);
                    if (preg_match('/(?:^|[^\p{L}\p{N}])' . preg_quote($expAscii, '/') . '/u', $fullAsciiHay)) {
                        $imgRank = 45;
                        break;
                    }
                }
            }

            if ($imgRank > 0) {
                $imageMatches[] = [
                    'rank' => $imgRank,
                    'prefix' => mb_strtolower(trim(explode(' — ', $title, 2)[0]), 'UTF-8'),
                    'img' => $img,
                    'col_name' => $colName,
                ];
            }
        }

        // 3. Bổ sung gợi ý từ description_tags nếu số gợi ý còn ít (< 5)
        if (count($scored) < 5) {
            foreach ($publishedImages as $img) {
                $tags = trim((string) ($img['description_tags'] ?? ''));
                if ($tags === '') {
                    continue;
                }
                $tagParts = preg_split('/[,;.|]+/u', $tags) ?: [];
                foreach ($tagParts as $tp) {
                    $tp = trim((string) $tp);
                    if ($tp !== '' && mb_strlen($tp, 'UTF-8') >= 3 && mb_strlen($tp, 'UTF-8') <= 55) {
                        $consider($tp, 'tag', 55);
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
            array_slice(array_values($scored), 0, min($limit, 6))
        );

        // Sắp xếp ảnh liên quan: ưu tiên khớp cao & đa dạng chủ đề (tối đa 2 ảnh mỗi nhóm tiêu đề trước khi lấy tiếp)
        usort($imageMatches, static fn(array $a, array $b): int => $b['rank'] <=> $a['rank']);
        $selectedImages = [];
        $seenPrefixCount = [];
        $deferredImages = [];
        foreach ($imageMatches as $m) {
            $pref = $m['prefix'];
            $cnt = $seenPrefixCount[$pref] ?? 0;
            if ($cnt < 2) {
                $selectedImages[] = $m;
                $seenPrefixCount[$pref] = $cnt + 1;
            } else {
                $deferredImages[] = $m;
            }
            if (count($selectedImages) >= 6) {
                break;
            }
        }
        if (count($selectedImages) < 6) {
            foreach ($deferredImages as $m) {
                $selectedImages[] = $m;
                if (count($selectedImages) >= 6) {
                    break;
                }
            }
        }

        $relatedImages = array_map(
            static function (array $m): array {
                $img = $m['img'];
                $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
                return [
                    'id' => (string) $img['id'],
                    'title' => (string) $img['title'],
                    'thumb_url' => absolute_url((string) $img['thumb_path']),
                    'detail_url' => '/image/' . urlencode((string) $img['id']),
                    'license_code' => $lic['code'],
                    'collection_name' => $m['col_name'],
                ];
            },
            $selectedImages
        );

        json_response([
            'status' => 'ok',
            'query' => $query,
            'count' => count($suggestions),
            'suggestions' => $suggestions,
            'related_images' => $relatedImages,
            'total_related_matches' => count($imageMatches),
        ], 200, true);
    }

    /**
     * API công khai (POST /api/public/search-by-image): Tìm kiếm ngược bằng tệp ảnh tải lên.
     */
    public function apiPublicSearchByImage(): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'POST') === 'OPTIONS') {
            json_response(['status' => 'ok'], 200, true);
        }

        $rl = $this->limiter->hit(
            'api_search_image',
            RateLimiterService::clientIp(),
            AppConfig::rateLimitSearchMax(),
            AppConfig::rateLimitSearchWindow()
        );
        header('X-RateLimit-Remaining: ' . $rl['remaining']);
        if (!$rl['allowed']) {
            header('Retry-After: ' . $rl['retry_after']);
            json_response([
                'status' => 'error',
                'error' => "Bạn đã gửi quá nhiều yêu cầu tìm kiếm. Vui lòng thử lại sau {$rl['retry_after']} giây.",
            ], 429, true);
        }

        $file = $_FILES['image_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            json_response([
                'status' => 'error',
                'error' => 'Vui lòng chọn một tệp ảnh hợp lệ (JPEG, PNG hoặc WebP) để tìm kiếm.',
            ], 422, true);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmpPath === '' || !is_file($tmpPath) || $size <= 0) {
            json_response(['status' => 'error', 'error' => 'Tệp ảnh tải lên rỗng hoặc không tồn tại.'], 422, true);
        }
        $maxBytes = min(5 * 1024 * 1024, AppConfig::uploadMaxBytes());
        if ($size > $maxBytes) {
            json_response(['status' => 'error', 'error' => 'Ảnh tìm kiếm vượt quá giới hạn 5 MB.'], 413, true);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $realMime = (string) $finfo->file($tmpPath);
        if (!in_array($realMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            json_response([
                'status' => 'error',
                'error' => "Định dạng tệp không hợp lệ ({$realMime}). Chỉ hỗ trợ JPEG, PNG hoặc WebP.",
            ], 422, true);
        }
        if (@getimagesize($tmpPath) === false) {
            json_response(['status' => 'error', 'error' => 'Tệp tải lên không phải là ảnh hợp lệ hoặc đã bị hỏng.'], 422, true);
        }

        $collectionSlug = trim((string) ($_POST['collection'] ?? $_GET['collection'] ?? ''));
        $licenseCode = trim((string) ($_POST['license'] ?? $_GET['license'] ?? ''));
        $orientation = normalize_orientation((string) ($_POST['orientation'] ?? $_GET['orientation'] ?? ''));
        $limit = isset($_POST['limit']) ? max(1, min(36, (int) $_POST['limit'])) : (isset($_GET['limit']) ? max(1, min(36, (int) $_GET['limit'])) : 12);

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
                'mode' => 'reverse_image',
                'count' => 0,
                'latency_ms' => 0,
                'results' => [],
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
        if ($orientation !== '') {
            $publishedImages = array_values(array_filter(
                $publishedImages,
                static fn(array $img): bool => image_dimensions_and_orientation($img)['orientation'] === $orientation
            ));
        }
        if (empty($publishedImages)) {
            $this->logSearchSafe([
                'query_text' => '[Tìm bằng ảnh]',
                'search_type' => 'image',
                'collection_slug' => $collectionSlug,
                'license_code' => $licenseCode,
                'orientation' => $orientation,
                'result_count' => 0,
                'top_score' => 0.0,
                'latency_ms' => 0,
            ]);
            json_response([
                'status' => 'ok',
                'mode' => 'reverse_image',
                'count' => 0,
                'latency_ms' => 0,
                'results' => [],
            ], 200, true);
        }

        $byId = [];
        $candidateIds = [];
        foreach ($publishedImages as $img) {
            $id = (string) $img['id'];
            $byId[$id] = enrich_image_orientation($img);
            $candidateIds[] = $id;
        }

        $rawBytes = @file_get_contents($tmpPath);
        if ($rawBytes === false || $rawBytes === '') {
            json_response(['status' => 'error', 'error' => 'Không thể đọc dữ liệu ảnh tải lên.'], 422, true);
        }

        $this->sync->ensurePythonVectorsLoaded();
        $res = $this->python->searchByImage(base64_encode($rawBytes), $candidateIds, $limit);
        if (!$res['ok'] || !is_array($res['data'])) {
            $code = ($res['status'] >= 400 && $res['status'] < 600) ? $res['status'] : 503;
            json_response([
                'status' => 'error',
                'error' => (string) ($res['error'] ?? 'Dịch vụ AI tạm thời không phản hồi.'),
            ], $code, true);
        }

        $enriched = [];
        foreach (($res['data']['results'] ?? []) as $hit) {
            $imgId = (string) ($hit['image_id'] ?? '');
            if (!isset($byId[$imgId])) {
                continue;
            }
            $img = $byId[$imgId];
            $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
            $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
            $simScore = (float) ($hit['vision_score'] ?? $hit['score'] ?? 0.0);
            $ori = (string) ($img['orientation'] ?? '');
            $enriched[] = [
                'id' => $imgId,
                'title' => (string) $img['title'],
                'description_tags' => (string) ($img['description_tags'] ?? ''),
                'collection_name' => $col !== null ? (string) $col['name'] : '',
                'collection_slug' => $col !== null ? (string) $col['slug'] : '',
                'author_name' => (string) $img['author_name'],
                'source_url' => (string) $img['source_url'],
                'license_code' => $lic['code'],
                'license_label' => $lic['label'],
                'license_url' => $lic['url'],
                'attribution_note' => (string) ($img['attribution_note'] ?? ''),
                'original_url' => absolute_url((string) $img['file_path']),
                'thumb_url' => absolute_url((string) $img['thumb_path']),
                'detail_url' => '/image/' . urlencode($imgId),
                'width' => (int) ($img['width'] ?? 0),
                'height' => (int) ($img['height'] ?? 0),
                'orientation' => $ori,
                'orientation_label' => orientation_label($ori),
                'vision_score' => round($simScore, 4),
                'similarity_pct' => (int) max(1, min(99, round($simScore * 100))),
            ];
        }

        $latencyMs = (int) ($res['data']['latency_ms'] ?? 0);
        $topScore = !empty($enriched) ? (float) ($enriched[0]['vision_score'] ?? 0.0) : 0.0;
        $this->logSearchSafe([
            'query_text' => '[Tìm bằng ảnh]',
            'search_type' => 'image',
            'collection_slug' => $collectionSlug,
            'license_code' => $licenseCode,
            'orientation' => $orientation,
            'result_count' => count($enriched),
            'top_score' => $topScore,
            'latency_ms' => $latencyMs,
        ]);

        json_response([
            'status' => 'ok',
            'mode' => 'reverse_image',
            'orientation' => $orientation,
            'total_candidates' => (int) ($res['data']['total_candidates'] ?? count($candidateIds)),
            'count' => count($enriched),
            'latency_ms' => $latencyMs,
            'results' => $enriched,
        ], 200, true);
    }

    /**
     * Trả về danh sách ID ảnh đang published phù hợp bộ sưu tập, giấy phép và khổ ảnh (nếu có).
     * @return list<string>
     */
    private function listPublishedCandidateIds(?string $collectionId, ?string $licenseCode, string $orientation): array
    {
        if ($orientation === '') {
            return $this->repos->images->listPublishedIds($collectionId, $licenseCode);
        }
        $filters = ['status' => 'published'];
        if ($collectionId !== null && $collectionId !== '') {
            $filters['collection_id'] = $collectionId;
        }
        if ($licenseCode !== null && $licenseCode !== '') {
            $filters['license_code'] = $licenseCode;
        }
        $rows = $this->repos->images->list($filters, true);
        $ids = [];
        foreach ($rows as $img) {
            if (image_dimensions_and_orientation($img)['orientation'] === $orientation) {
                $ids[] = (string) $img['id'];
            }
        }
        return $ids;
    }

    /**
     * Phân trang an toàn kết hợp bộ lọc khổ ảnh (tương thích cả ảnh cũ chưa lưu width/height trong DB).
     * @return array{items:list<array>,total:int,page:int,per_page:int,total_pages:int}
     */
    private function paginateWithOrientation(array $filters, string $orientation, int $page, int $perPage, string $sort): array
    {
        $all = $this->repos->images->list($filters, true);
        $matched = [];
        foreach ($all as $img) {
            $enriched = enrich_image_orientation($img);
            if (($enriched['orientation'] ?? '') === $orientation) {
                $matched[] = $enriched;
            }
        }

        usort($matched, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'title_asc' => strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''))
                    ?: strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? '')),
                'license' => strcmp((string) ($a['license_code'] ?? ''), (string) ($b['license_code'] ?? ''))
                    ?: strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? '')),
                default => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''))
                    ?: strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? '')),
            };
        });

        $total = count($matched);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($matched, $offset, $perPage),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Ghi nhật ký tìm kiếm theo cơ chế fail-safe (không bao giờ làm gián đoạn luồng tìm kiếm chính).
     */
    private function logSearchSafe(array $payload): void
    {
        try {
            $this->repos->searchLogs->record($payload);
        } catch (\Throwable) {
            // Bỏ qua lặng lẽ nếu bảng/collection chưa sẵn sàng
        }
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
