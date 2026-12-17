<?php

declare(strict_types=1);

/**
 * Script nạp dữ liệu mẫu từ CSDL rỗng (tài khoản admin, bộ sưu tập, ảnh có ghi công & mô tả kiểm thử).
 * Chạy được với cả MongoDB (tạm), PostgreSQL và MySQL thông qua RepositoryFactory.
 *
 * Sử dụng: php database/seed.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'php-app' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\ImageStorageService;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;

$repos = new RepositoryFactory();
$python = new PythonClientService();
$storage = new ImageStorageService();
$sync = new IndexSyncService($repos, $python, $storage);

// Hỗ trợ tùy chọn CLI: --csv=data/metadata_expanded.csv --img-dir=data/expanded_images --skip-reindex
$cliCsv = '';
$cliImgDir = '';
$skipReindex = false;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (str_starts_with($arg, '--csv=')) {
        $cliCsv = substr($arg, 6);
    } elseif (str_starts_with($arg, '--img-dir=')) {
        $cliImgDir = substr($arg, 10);
    } elseif ($arg === '--skip-reindex') {
        $skipReindex = true;
    }
}

echo "=== Nạp dữ liệu mẫu (DB_DRIVER=" . AppConfig::dbDriver() . ") ===\n";

// 1. Tạo tài khoản admin mặc định (idempotent)
$adminUser = AppConfig::env('DEMO_ADMIN_USER', 'admin');
$adminPass = AppConfig::env('DEMO_ADMIN_PASS', 'admin123');
if ($repos->users->findByUsername($adminUser) === null) {
    $repos->users->create([
        'id' => 'user-admin-01',
        'username' => $adminUser,
        'password_hash' => password_hash($adminPass, PASSWORD_BCRYPT),
        'role' => 'admin',
        'created_at' => now_iso(),
    ]);
    echo "[OK] Tạo tài khoản quản trị: {$adminUser}\n";
} else {
    echo "[SKIP] Tài khoản quản trị '{$adminUser}' đã tồn tại.\n";
}

// 2. Đọc tệp CSV metadata để nạp bộ sưu tập & ảnh
$metaCsv = $cliCsv !== ''
    ? (preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $cliCsv) ? $cliCsv : PROJECT_ROOT . DIRECTORY_SEPARATOR . $cliCsv)
    : PROJECT_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'metadata.csv';
$imgBaseDir = $cliImgDir !== ''
    ? (preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $cliImgDir) ? $cliImgDir : PROJECT_ROOT . DIRECTORY_SEPARATOR . $cliImgDir)
    : PROJECT_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sample_images';
if (!is_file($metaCsv)) {
    fwrite(STDERR, "[LỖI] Không tìm thấy tệp {$metaCsv}\n");
    exit(1);
}

$fh = fopen($metaCsv, 'r');
if ($fh === false) {
    fwrite(STDERR, "[LỖI] Không mở được {$metaCsv}\n");
    exit(1);
}

$headers = fgetcsv($fh);
if (!is_array($headers)) {
    fwrite(STDERR, "[LỖI] Tệp metadata.csv rỗng.\n");
    exit(1);
}

$colIdsBySlug = [];
$seededImages = 0;

while (($row = fgetcsv($fh)) !== false) {
    if (count($row) < count($headers)) {
        continue;
    }
    $rec = array_combine($headers, $row);
    if (!is_array($rec)) {
        continue;
    }

    $colSlug = trim((string) ($rec['collection_slug'] ?? ''));
    $colName = trim((string) ($rec['collection_name'] ?? $colSlug));
    if (!isset($colIdsBySlug[$colSlug])) {
        $existingCol = $repos->collections->findBySlug($colSlug);
        if ($existingCol !== null) {
            $colIdsBySlug[$colSlug] = (string) $existingCol['id'];
        } else {
            $newColId = 'col-' . $colSlug;
            if (strlen($newColId) > 64) {
                $newColId = 'col-' . substr($colSlug, 0, 48) . '-' . substr(md5($colSlug), 0, 8);
            }
            $repos->collections->create([
                'id' => $newColId,
                'name' => $colName,
                'slug' => $colSlug,
                'description' => "Bộ sưu tập mẫu: {$colName}",
                'is_public' => true,
                'created_at' => now_iso(),
            ]);
            $colIdsBySlug[$colSlug] = $newColId;
            echo "[OK] Tạo bộ sưu tập: {$colName} ({$colSlug})\n";
        }
    }

    $imageId = trim((string) ($rec['image_id'] ?? ''));
    $filename = trim((string) ($rec['filename'] ?? ''));
    $srcPath = $imgBaseDir . DIRECTORY_SEPARATOR . $filename;

    if (!is_file($srcPath)) {
        echo "[WARN] Thiếu tệp ảnh mẫu {$srcPath}, bỏ qua {$imageId}.\n";
        continue;
    }

    $existingImg = $repos->images->findById($imageId);
    if ($existingImg !== null) {
        echo "[SKIP] Ảnh '{$imageId}' đã tồn tại.\n";
        continue;
    }

    $fileInfo = $storage->inspectLocalFile($srcPath);
    $dupSha = $repos->images->findBySha256($fileInfo['sha256']);
    if ($dupSha !== null) {
        echo "[SKIP] Tệp {$filename} trùng SHA-256 với ảnh '{$dupSha['id']}'.\n";
        continue;
    }

    $stored = $storage->persist($fileInfo, $imageId, false);
    $imgRecord = [
        'id' => $imageId,
        'collection_id' => $colIdsBySlug[$colSlug],
        'title' => trim((string) $rec['title']),
        'description_tags' => trim((string) ($rec['description_tags'] ?? '')),
        'file_path' => $stored['file_path'],
        'thumb_path' => $stored['thumb_path'],
        'mime_type' => $fileInfo['mime'],
        'file_size_bytes' => $fileInfo['size'],
        'width' => (int) ($fileInfo['width'] ?? 0),
        'height' => (int) ($fileInfo['height'] ?? 0),
        'orientation' => (string) ($fileInfo['orientation'] ?? ''),
        'file_sha256' => $fileInfo['sha256'],
        'author_name' => trim((string) $rec['author_name']),
        'source_url' => trim((string) $rec['source_url']),
        'license_code' => trim((string) $rec['license_code']),
        'license_url' => trim((string) ($rec['license_url'] ?? '')),
        'attribution_note' => trim((string) ($rec['attribution_note'] ?? '')),
        'status' => trim((string) ($rec['status'] ?? 'published')),
        'index_status' => 'pending',
        'index_error' => '',
        'created_at' => now_iso(),
        'updated_at' => now_iso(),
    ];
    $repos->images->create($imgRecord);
    $seededImages++;
    echo "[OK] Nạp ảnh: {$imageId} — {$imgRecord['title']} ({$imgRecord['license_code']})\n";
}
fclose($fh);

// 3. Nạp bộ mô tả kiểm thử (1 thuộc tính & 2 thuộc tính)
$evalCsv = PROJECT_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'eval_queries.csv';
if (is_file($evalCsv)) {
    $efh = fopen($evalCsv, 'r');
    if ($efh !== false) {
        $eHeaders = fgetcsv($efh);
        while (is_array($eHeaders) && ($row = fgetcsv($efh)) !== false) {
            if (count($row) < count($eHeaders)) {
                continue;
            }
            $rec = array_combine($eHeaders, $row);
            if (!is_array($rec)) {
                continue;
            }
            $qid = trim((string) ($rec['query_id'] ?? ''));
            if ($qid === '' || $repos->evalQueries->findByIdWithTargets($qid) !== null) {
                continue;
            }
            $repos->evalQueries->createQuery([
                'id' => $qid,
                'query_text' => trim((string) $rec['query_text']),
                'attribute_count' => (int) ($rec['attribute_count'] ?? 1),
                'author_group' => trim((string) ($rec['author_group'] ?? 'Nhóm đối chiếu')),
                'notes' => trim((string) ($rec['notes'] ?? '')),
                'created_at' => now_iso(),
            ]);
            $exact = array_filter(explode('|', trim((string) ($rec['exact_image_ids'] ?? ''))));
            $partial = array_filter(explode('|', trim((string) ($rec['partial_image_ids'] ?? ''))));
            $repos->evalQueries->setTargets($qid, $exact, $partial);
            echo "[OK] Nạp mô tả thử: \"{$rec['query_text']}\" ({$rec['attribute_count']} thuộc tính)\n";
        }
        fclose($efh);
    }
}

// 4. Đồng bộ chỉ mục toàn bộ ảnh với Python AI nếu dịch vụ đang chạy (trừ khi truyền --skip-reindex)
if ($skipReindex) {
    echo "[INFO] Bỏ qua re-index trong PHP (--skip-reindex); sẽ lập chỉ mục theo lô bằng Python.\n";
} else {
    $health = $python->health();
    if ($health['ok']) {
        echo "=== Đồng bộ chỉ mục SigLIP với dịch vụ Python ===\n";
        $res = $sync->reindexAllPublished();
        if ($res['ok']) {
            echo "[OK] Đã lập chỉ mục {$res['indexed']} ảnh (lỗi: {$res['failed']}).\n";
        } else {
            echo "[WARN] Re-index thất bại: {$res['error']}\n";
        }
    } else {
        echo "[INFO] Dịch vụ Python chưa chạy lúc seed ({$health['error']}). Khởi động Python rồi bấm 'Dựng lại toàn bộ chỉ mục' trong /admin/images hoặc chạy lại seed.\n";
    }
}

echo "=== Hoàn tất seed (thêm mới {$seededImages} ảnh) ===\n";
