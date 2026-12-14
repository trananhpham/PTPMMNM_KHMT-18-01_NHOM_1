<?php

declare(strict_types=1);

/**
 * Kiểm thử trực tiếp 5 lớp Sql*Repository (PDO) trên MySQL 8.0 thật (dùng trong CI và khi chuyển từ MongoDB sang MySQL).
 * Yêu cầu biến môi trường: DB_DRIVER=mysql, DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS.
 *
 * Chạy: php tests/test_mysql_repositories.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'php-app' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Repositories\Sql\PdoConnection;
use App\Repositories\Sql\SqlCollectionRepository;
use App\Repositories\Sql\SqlEmbeddingRepository;
use App\Repositories\Sql\SqlEvalQueryRepository;
use App\Repositories\Sql\SqlImageRepository;
use App\Repositories\Sql\SqlUserRepository;

function assert_mysql(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$msg}\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

$pdo = PdoConnection::get();
$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
assert_mysql($driver === 'mysql', "Kết nối PDO MySQL thành công (driver={$driver})");

$suffix = substr(uuid4(), 0, 8);
$uid = "u-my-{$suffix}";
$cidPub = "c-pub-{$suffix}";
$cidPriv = "c-priv-{$suffix}";
$img1 = "i-1-{$suffix}";
$img2 = "i-2-{$suffix}";
$qid = "q-1-{$suffix}";

$userRepo = new SqlUserRepository($pdo);
$colRepo = new SqlCollectionRepository($pdo);
$imgRepo = new SqlImageRepository($pdo);
$embRepo = new SqlEmbeddingRepository($pdo);
$evalRepo = new SqlEvalQueryRepository($pdo);

try {
    // 1. User
    $userRepo->create([
        'id' => $uid,
        'username' => "mysql_admin_{$suffix}",
        'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
        'role' => 'admin',
        'created_at' => now_iso(),
    ]);
    $u = $userRepo->findByUsername("mysql_admin_{$suffix}");
    assert_mysql($u !== null && $u['role'] === 'admin', 'MySQL SqlUserRepository create & findByUsername');

    // 2. Collections (kiểm tra cả is_public = true và is_public = false dưới MySQL 8 strict mode)
    $colRepo->create([
        'id' => $cidPub,
        'name' => 'Công khai MySQL',
        'slug' => "pub-{$suffix}",
        'description' => 'Mô tả',
        'is_public' => true,
        'created_at' => now_iso(),
    ]);
    $colRepo->create([
        'id' => $cidPriv,
        'name' => 'Nội bộ MySQL',
        'slug' => "priv-{$suffix}",
        'description' => '',
        'is_public' => false,
        'created_at' => now_iso(),
    ]);
    assert_mysql($colRepo->findById($cidPriv)['is_public'] === false, 'MySQL SqlCollectionRepository is_public=false strict mode');
    $colRepo->update($cidPriv, ['is_public' => true]);
    assert_mysql($colRepo->findById($cidPriv)['is_public'] === true, 'MySQL SqlCollectionRepository update is_public=true');

    // 3. Images + Pagination + Sorting
    $imgRepo->create([
        'id' => $img1,
        'collection_id' => $cidPub,
        'title' => 'Ảnh B MySQL',
        'description_tags' => 'phòng máy, bảng trắng',
        'file_path' => "storage/uploads/originals/{$img1}.jpg",
        'thumb_path' => "storage/uploads/thumbs/{$img1}.jpg",
        'mime_type' => 'image/jpeg',
        'file_size_bytes' => 1024,
        'file_sha256' => hash('sha256', $img1),
        'author_name' => 'Tác giả MySQL',
        'source_url' => 'https://commons.wikimedia.org/wiki/File:Test1.jpg',
        'license_code' => 'CC-BY-4.0',
        'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
        'attribution_note' => '',
        'status' => 'published',
        'index_status' => 'indexed',
        'index_error' => '',
        'created_at' => now_iso(),
        'updated_at' => now_iso(),
    ]);
    $imgRepo->create([
        'id' => $img2,
        'collection_id' => $cidPub,
        'title' => 'Ảnh A MySQL',
        'description_tags' => 'thư viện',
        'file_path' => "storage/uploads/originals/{$img2}.jpg",
        'thumb_path' => "storage/uploads/thumbs/{$img2}.jpg",
        'mime_type' => 'image/jpeg',
        'file_size_bytes' => 2048,
        'file_sha256' => hash('sha256', $img2),
        'author_name' => 'Tác giả 2',
        'source_url' => 'https://commons.wikimedia.org/wiki/File:Test2.jpg',
        'license_code' => 'CC0-1.0',
        'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
        'attribution_note' => '',
        'status' => 'published',
        'index_status' => 'indexed',
        'index_error' => '',
        'created_at' => now_iso(),
        'updated_at' => now_iso(),
    ]);

    $paged = $imgRepo->listPaginated(['collection_id' => $cidPub, 'status' => 'published'], 1, 1, 'title_asc');
    assert_mysql($paged['total'] === 2 && $paged['total_pages'] === 2 && $paged['items'][0]['id'] === $img2, 'MySQL SqlImageRepository listPaginated + title_asc');
    $paged2 = $imgRepo->listPaginated(['collection_id' => $cidPub, 'status' => 'published'], 2, 1, 'title_asc');
    assert_mysql(count($paged2['items']) === 1 && $paged2['items'][0]['id'] === $img1, 'MySQL SqlImageRepository listPaginated page 2');

    // 4. Embeddings
    $embRepo->upsert($img1, 'google/siglip-base-patch16-256-multilingual', 4, [0.1, 0.2, 0.3, 0.4], [0.4, 0.3, 0.2, 0.1]);
    $embRepo->upsert($img1, 'google/siglip-base-patch16-256-multilingual', 4, [0.9, 0.1, 0.0, 0.0], []);
    $allEmb = array_values(array_filter($embRepo->all(), static fn(array $r): bool => $r['image_id'] === $img1));
    assert_mysql(count($allEmb) === 1 && abs((float) $allEmb[0]['vision_vector'][0] - 0.9) < 1e-6, 'MySQL SqlEmbeddingRepository upsert & all');

    // 5. Eval queries
    $evalRepo->createQuery([
        'id' => $qid,
        'query_text' => 'phòng máy có bảng trắng',
        'attribute_count' => 2,
        'author_group' => 'CI MySQL',
        'notes' => '',
        'created_at' => now_iso(),
    ]);
    $evalRepo->setTargets($qid, [$img1], [$img2]);
    $qf = $evalRepo->findByIdWithTargets($qid);
    assert_mysql($qf !== null && $qf['exact_image_ids'] === [$img1] && $qf['partial_image_ids'] === [$img2], 'MySQL SqlEvalQueryRepository CRUD');
} finally {
    // Dọn sạch dữ liệu test theo thứ tự khóa ngoại
    $evalRepo->deleteQuery($qid);
    $imgRepo->delete($img1);
    $imgRepo->delete($img2);
    $colRepo->delete($cidPub);
    $colRepo->delete($cidPriv);
    $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $uid]);
}

echo "=== TẤT CẢ 5 LỚP SQL PDO REPOSITORIES ĐẠT 100% TRÊN MYSQL 8.0 ===\n";
