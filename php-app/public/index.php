<?php

declare(strict_types=1);

// Hỗ trợ PHP built-in server (php -S): phục vụ tệp tĩnh (CSS, JS, ảnh gốc/thumb) trực tiếp
if (PHP_SAPI === 'cli-server') {
    $urlPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $staticFile = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $urlPath);
    if ($urlPath !== '/' && is_file($staticFile)) {
        return false;
    }
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\EmbedController;
use App\Controllers\EvalController;
use App\Controllers\GalleryController;
use App\Repositories\RepositoryFactory;
use App\Services\ImageStorageService;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

try {
    $repos = new RepositoryFactory();
    $python = new PythonClientService();
    $storage = new ImageStorageService();
    $sync = new IndexSyncService($repos, $python, $storage);

    $authCtrl = new AuthController($repos);
    $galleryCtrl = new GalleryController($repos, $python, $sync);
    $adminCtrl = new AdminController($repos, $python, $storage, $sync);
    $evalCtrl = new EvalController($repos, $python, $sync);
    $embedCtrl = new EmbedController($repos, $python, $sync);

    // Health check endpoint của ứng dụng PHP (tự đồng bộ vector nếu Python vừa khởi động lại với SQL)
    if ($path === '/health') {
        $sync->ensurePythonVectorsLoaded();
        $pyHealth = $python->health();
        json_response([
            'status' => 'ok',
            'app' => 'php-vietnamese-image-vault',
            'db_driver' => \App\Config\AppConfig::dbDriver(),
            'python_service' => $pyHealth['ok'] ? $pyHealth['data'] : ['status' => 'unavailable', 'error' => $pyHealth['error']],
        ]);
    }

    // --- Public routes ---
    if ($path === '/' && $method === 'GET') {
        $galleryCtrl->homeOrGallery();
        exit;
    }
    if ($path === '/gallery' && $method === 'GET') {
        $galleryCtrl->index();
        exit;
    }
    if (preg_match('#^/image/([^/]+)$#', $path, $m) && $method === 'GET') {
        $galleryCtrl->show(urldecode($m[1]));
        exit;
    }
    if ($path === '/embed' && $method === 'GET') {
        $embedCtrl->widget();
        exit;
    }
    if ($path === '/embed/code' && $method === 'GET') {
        $embedCtrl->generator();
        exit;
    }
    if ($path === '/api/public/search' && ($method === 'GET' || $method === 'OPTIONS')) {
        $galleryCtrl->apiPublicSearch();
        exit;
    }
    if ($path === '/api/public/suggest' && ($method === 'GET' || $method === 'OPTIONS')) {
        $galleryCtrl->apiPublicSuggest();
        exit;
    }
    if ($path === '/api/public/collections' && ($method === 'GET' || $method === 'OPTIONS')) {
        $galleryCtrl->apiPublicCollections();
        exit;
    }
    if ($path === '/api/public/similar' && ($method === 'GET' || $method === 'OPTIONS')) {
        $galleryCtrl->apiPublicSimilar();
        exit;
    }
    if ($path === '/api/public/search-by-image' && ($method === 'POST' || $method === 'OPTIONS')) {
        $galleryCtrl->apiPublicSearchByImage();
        exit;
    }

    // --- Auth routes ---
    if ($path === '/login' && $method === 'GET') {
        $authCtrl->showLogin();
        exit;
    }
    if ($path === '/login' && $method === 'POST') {
        $authCtrl->login();
        exit;
    }
    if ($path === '/logout' && $method === 'POST') {
        $authCtrl->logout();
        exit;
    }

    // --- Admin routes ---
    if ($path === '/admin' && $method === 'GET') {
        redirect('/admin/images');
    }
    if ($path === '/admin/collections' && $method === 'GET') {
        $adminCtrl->collectionsIndex();
        exit;
    }
    if ($path === '/admin/collections/create' && $method === 'POST') {
        $adminCtrl->createCollection();
        exit;
    }
    if (preg_match('#^/admin/collections/([^/]+)/delete$#', $path, $m) && $method === 'POST') {
        $adminCtrl->deleteCollection(urldecode($m[1]));
        exit;
    }
    if ($path === '/admin/images' && $method === 'GET') {
        $adminCtrl->imagesIndex();
        exit;
    }
    if ($path === '/admin/images/upload' && $method === 'GET') {
        $adminCtrl->showUploadForm();
        exit;
    }
    if ($path === '/admin/images/upload' && $method === 'POST') {
        $adminCtrl->storeImage();
        exit;
    }
    if ($path === '/admin/api/suggest-tags' && $method === 'POST') {
        $adminCtrl->apiSuggestTagsForImage();
        exit;
    }
    if ($path === '/admin/images/bulk-import' && $method === 'GET') {
        $adminCtrl->showBulkImportForm();
        exit;
    }
    if ($path === '/admin/images/bulk-import' && $method === 'POST') {
        $adminCtrl->handleBulkImport();
        exit;
    }
    if (preg_match('#^/admin/images/([^/]+)/edit$#', $path, $m) && $method === 'GET') {
        $adminCtrl->showEditForm(urldecode($m[1]));
        exit;
    }
    if (preg_match('#^/admin/images/([^/]+)/edit$#', $path, $m) && $method === 'POST') {
        $adminCtrl->updateImage(urldecode($m[1]));
        exit;
    }
    if (preg_match('#^/admin/images/([^/]+)/toggle$#', $path, $m) && $method === 'POST') {
        $adminCtrl->toggleStatus(urldecode($m[1]));
        exit;
    }
    if (preg_match('#^/admin/images/([^/]+)/delete$#', $path, $m) && $method === 'POST') {
        $adminCtrl->deleteImage(urldecode($m[1]));
        exit;
    }
    if (preg_match('#^/admin/images/([^/]+)/retry-index$#', $path, $m) && $method === 'POST') {
        $adminCtrl->retryIndex(urldecode($m[1]));
        exit;
    }
    if ($path === '/admin/reindex-all' && $method === 'POST') {
        $adminCtrl->reindexAll();
        exit;
    }
    if ($path === '/admin/analytics' && $method === 'GET') {
        $adminCtrl->analyticsIndex();
        exit;
    }
    if ($path === '/admin/analytics/export' && $method === 'GET') {
        $adminCtrl->exportAnalyticsCsv();
        exit;
    }

    // --- Eval routes (Chức năng 4) ---
    if ($path === '/admin/eval' && $method === 'GET') {
        $evalCtrl->index();
        exit;
    }
    if ($path === '/admin/eval/queries' && $method === 'POST') {
        $evalCtrl->createQuery();
        exit;
    }
    if (preg_match('#^/admin/eval/queries/([^/]+)/delete$#', $path, $m) && $method === 'POST') {
        $evalCtrl->deleteQuery(urldecode($m[1]));
        exit;
    }

    http_response_code(404);
    render_view('gallery/not_found', ['pageTitle' => 'Không tìm thấy trang (404)']);
} catch (Throwable $ex) {
    http_response_code(500);
    if (str_starts_with($path, '/api/')) {
        json_response([
            'status' => 'error',
            'error' => 'Lỗi máy chủ ứng dụng PHP: ' . $ex->getMessage(),
        ], 500, true);
    }
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Lỗi hệ thống</title></head><body style="font-family:system-ui;max-width:720px;margin:2rem auto;padding:1rem;">';
    echo '<h1>Hệ thống tạm thời gặp sự cố</h1>';
    echo '<p><strong>Chi tiết:</strong> ' . e($ex->getMessage()) . '</p>';
    echo '<p><a href="/">Quay lại trang chủ</a></p>';
    echo '</body></html>';
}
