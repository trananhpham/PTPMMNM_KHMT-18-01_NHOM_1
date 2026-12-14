<?php

declare(strict_types=1);

/**
 * Kiểm thử trực tiếp toàn bộ 5 lớp Sql*Repository (PDO) bằng SQLite in-memory
 * dùng cấu trúc bảng tương thích 1-1 với database/schema_pgsql.sql và database/schema_mysql.sql.
 * Giúp phát hiện sớm mọi lỗi SQL trước khi chuyển DB_DRIVER sang pgsql/mysql trên Linux.
 *
 * Chạy: php tests/test_sql_repositories.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'php-app' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Repositories\Sql\SqlCollectionRepository;
use App\Repositories\Sql\SqlEmbeddingRepository;
use App\Repositories\Sql\SqlEvalQueryRepository;
use App\Repositories\Sql\SqlImageRepository;
use App\Repositories\Sql\SqlUserRepository;

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$msg}\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON;');

// Nạp schema từ schema_pgsql.sql (chuẩn hóa tương thích SQLite)
$schemaSql = file_get_contents(PROJECT_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema_pgsql.sql');
assert_true(is_string($schemaSql) && $schemaSql !== '', 'Đọc thành công database/schema_pgsql.sql');
$pdo->exec($schemaSql);
echo "[PASS] Khởi tạo đầy đủ 6 bảng từ database/schema_pgsql.sql\n";

// 1. Test SqlUserRepository
$userRepo = new SqlUserRepository($pdo);
$userRepo->create([
    'id' => 'u-1',
    'username' => 'admin_sql',
    'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
    'role' => 'admin',
    'created_at' => now_iso(),
]);
$foundUser = $userRepo->findByUsername('admin_sql');
assert_true($foundUser !== null && $foundUser['role'] === 'admin', 'SqlUserRepository create & findByUsername');

// 2. Test SqlCollectionRepository
$colRepo = new SqlCollectionRepository($pdo);
$colRepo->create([
    'id' => 'c-1',
    'name' => 'Phòng máy',
    'slug' => 'phong-may',
    'description' => 'Mô tả',
    'is_public' => true,
    'created_at' => now_iso(),
]);
$colRepo->create([
    'id' => 'c-2',
    'name' => 'Nội bộ',
    'slug' => 'noi-bo',
    'description' => 'Ẩn',
    'is_public' => false,
    'created_at' => now_iso(),
]);
assert_true(count($colRepo->all(false)) === 2, 'SqlCollectionRepository all(false) = 2');
assert_true(count($colRepo->all(true)) === 1, 'SqlCollectionRepository all(true) = 1');
assert_true($colRepo->findBySlug('phong-may') !== null, 'SqlCollectionRepository findBySlug');

// 3. Test SqlImageRepository
$imgRepo = new SqlImageRepository($pdo);
$sha = str_repeat('a', 64);
$imgRepo->create([
    'id' => 'i-1',
    'collection_id' => 'c-1',
    'title' => 'Phòng máy có bảng trắng',
    'description_tags' => 'phòng máy, bảng trắng',
    'file_path' => 'storage/uploads/originals/i-1.jpg',
    'thumb_path' => 'storage/uploads/thumbs/i-1.jpg',
    'mime_type' => 'image/jpeg',
    'file_size_bytes' => 12345,
    'file_sha256' => $sha,
    'author_name' => 'Tác giả SQL',
    'source_url' => 'https://commons.wikimedia.org/wiki/File:Test.jpg',
    'license_code' => 'CC-BY-4.0',
    'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
    'attribution_note' => 'Ghi công',
    'status' => 'published',
    'index_status' => 'indexed',
    'index_error' => '',
    'created_at' => now_iso(),
    'updated_at' => now_iso(),
]);
assert_true($imgRepo->findBySha256($sha) !== null, 'SqlImageRepository findBySha256 (chống trùng)');
assert_true($imgRepo->listPublishedIds('c-1') === ['i-1'], 'SqlImageRepository listPublishedIds');
assert_true(count($imgRepo->findByIds(['i-1'], true)) === 1, 'SqlImageRepository findByIds(onlyPublished=true)');
$paged = $imgRepo->listPaginated(['collection_id' => 'c-1', 'status' => 'published'], 1, 10, 'title_asc');
assert_true($paged['total'] === 1 && count($paged['items']) === 1 && $paged['items'][0]['id'] === 'i-1', 'SqlImageRepository listPaginated');

$imgRepo->update('i-1', ['status' => 'hidden', 'title' => 'Đã ẩn']);
assert_true($imgRepo->listPublishedIds('c-1') === [], 'SqlImageRepository ẩn ảnh loại khỏi listPublishedIds');
assert_true(count($imgRepo->findByIds(['i-1'], true)) === 0, 'SqlImageRepository ẩn ảnh loại khỏi findByIds(onlyPublished)');

// 4. Test SqlEmbeddingRepository
$embRepo = new SqlEmbeddingRepository($pdo);
$embRepo->upsert('i-1', 'google/siglip-base-patch16-256-multilingual', 4, [0.1, 0.2, 0.3, 0.4], [0.4, 0.3, 0.2, 0.1]);
$embRepo->upsert('i-1', 'google/siglip-base-patch16-256-multilingual', 4, [0.5, 0.5, 0.5, 0.5], []);
$allEmb = $embRepo->all();
assert_true(count($allEmb) === 1 && $allEmb[0]['vision_vector'][0] == 0.5, 'SqlEmbeddingRepository upsert (insert + update) & all');

// 5. Test SqlEvalQueryRepository
$evalRepo = new SqlEvalQueryRepository($pdo);
$evalRepo->createQuery([
    'id' => 'q-1',
    'query_text' => 'phòng máy có bảng trắng',
    'attribute_count' => 2,
    'author_group' => 'Nhóm bạn',
    'notes' => 'Test SQL',
    'created_at' => now_iso(),
]);
$evalRepo->setTargets('q-1', ['i-1'], []);
$qFound = $evalRepo->findByIdWithTargets('q-1');
assert_true($qFound !== null && $qFound['exact_image_ids'] === ['i-1'], 'SqlEvalQueryRepository createQuery, setTargets & findByIdWithTargets');
assert_true($evalRepo->deleteQuery('q-1') === true, 'SqlEvalQueryRepository deleteQuery');

// Xóa ảnh & bộ sưu tập
assert_true($imgRepo->delete('i-1') === true, 'SqlImageRepository delete (cascade embedding)');
assert_true(count($embRepo->all()) === 0, 'Foreign key ON DELETE CASCADE xóa sạch image_embeddings');
assert_true($colRepo->delete('c-1') === true, 'SqlCollectionRepository delete');

echo "=== TẤT CẢ 5 LỚP SQL PDO REPOSITORIES ĐẠT 100% ===\n";
