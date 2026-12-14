<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\ImageStorageService;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;
use Throwable;

final class AdminController
{
    public function __construct(
        private RepositoryFactory $repos,
        private PythonClientService $python,
        private ImageStorageService $storage,
        private IndexSyncService $sync
    ) {
    }

    private function requireAdmin(): void
    {
        if (!is_admin()) {
            flash('error', 'Bạn cần đăng nhập bằng tài khoản quản trị để truy cập chức năng này.');
            redirect('/login');
        }
    }

    private function requireCsrf(string $fallbackUrl): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Yêu cầu không hợp lệ (thiếu mã xác thực CSRF).');
            redirect($fallbackUrl);
        }
    }

    public function collectionsIndex(): void
    {
        $this->requireAdmin();
        $collections = $this->repos->collections->all(false);
        $images = $this->repos->images->list([], true);
        $counts = [];
        foreach ($images as $img) {
            $cid = (string) ($img['collection_id'] ?? '');
            $counts[$cid] = ($counts[$cid] ?? 0) + 1;
        }

        render_view('admin/collections', [
            'pageTitle' => 'Quản lý bộ sưu tập',
            'collections' => $collections,
            'imageCounts' => $counts,
        ]);
    }

    public function createCollection(): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/collections');

        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $isPublic = isset($_POST['is_public']) && $_POST['is_public'] === '1';

        if ($name === '') {
            flash('error', 'Tên bộ sưu tập không được để trống.');
            redirect('/admin/collections');
        }

        $slug = slugify($name);
        if ($this->repos->collections->findBySlug($slug) !== null) {
            $slug .= '-' . substr(uuid4(), 0, 4);
        }

        $this->repos->collections->create([
            'id' => uuid4(),
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'is_public' => $isPublic,
            'created_at' => now_iso(),
        ]);

        flash('success', "Đã tạo bộ sưu tập \"{$name}\".");
        redirect('/admin/collections');
    }

    public function deleteCollection(string $id): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/collections');

        $existingImages = $this->repos->images->list(['collection_id' => $id], true);
        if (!empty($existingImages)) {
            flash('error', 'Không thể xóa bộ sưu tập vẫn còn ảnh bên trong. Hãy chuyển hoặc gỡ ảnh trước.');
            redirect('/admin/collections');
        }

        $this->repos->collections->delete($id);
        flash('success', 'Đã xóa bộ sưu tập.');
        redirect('/admin/collections');
    }

    public function imagesIndex(): void
    {
        $this->requireAdmin();
        $filterCollection = trim((string) ($_GET['collection_id'] ?? ''));
        $filterStatus = trim((string) ($_GET['status'] ?? ''));
        $filterIndex = trim((string) ($_GET['index_status'] ?? ''));

        $filters = [];
        if ($filterCollection !== '') {
            $filters['collection_id'] = $filterCollection;
        }
        if ($filterStatus !== '') {
            $filters['status'] = $filterStatus;
        }
        if ($filterIndex !== '') {
            $filters['index_status'] = $filterIndex;
        }

        $images = $this->repos->images->list($filters, true);
        $collections = $this->repos->collections->all(false);
        $colMap = [];
        foreach ($collections as $c) {
            $colMap[(string) $c['id']] = $c;
        }

        $aiHealth = $this->python->health();

        render_view('admin/images', [
            'pageTitle' => 'Quản lý kho ảnh & giấy phép',
            'images' => $images,
            'collections' => $collections,
            'colMap' => $colMap,
            'filters' => [
                'collection_id' => $filterCollection,
                'status' => $filterStatus,
                'index_status' => $filterIndex,
            ],
            'aiHealth' => $aiHealth,
            'dbDriver' => AppConfig::dbDriver(),
        ]);
    }

    public function showUploadForm(): void
    {
        $this->requireAdmin();
        render_view('admin/image_form', [
            'pageTitle' => 'Thêm ảnh mới vào kho',
            'mode' => 'create',
            'image' => null,
            'collections' => $this->repos->collections->all(false),
            'licenses' => license_catalog(),
            'maxMb' => round(AppConfig::uploadMaxBytes() / (1024 * 1024), 1),
        ]);
    }

    public function storeImage(): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/images/upload');

        $title = trim((string) ($_POST['title'] ?? ''));
        $collectionId = trim((string) ($_POST['collection_id'] ?? ''));
        $descriptionTags = trim((string) ($_POST['description_tags'] ?? ''));
        $authorName = trim((string) ($_POST['author_name'] ?? ''));
        $sourceUrl = trim((string) ($_POST['source_url'] ?? ''));
        $licenseCode = trim((string) ($_POST['license_code'] ?? ''));
        $licenseUrl = trim((string) ($_POST['license_url'] ?? ''));
        $attributionNote = trim((string) ($_POST['attribution_note'] ?? ''));
        $status = (($_POST['status'] ?? 'published') === 'hidden') ? 'hidden' : 'published';

        $errors = [];
        if ($title === '') {
            $errors[] = 'Tên ảnh không được để trống.';
        }
        if ($collectionId === '' || $this->repos->collections->findById($collectionId) === null) {
            $errors[] = 'Vui lòng chọn một bộ sưu tập hợp lệ.';
        }
        if ($authorName === '') {
            $errors[] = 'Bắt buộc khai báo tên tác giả theo quy định ghi công.';
        }
        if ($sourceUrl === '') {
            $errors[] = 'Bắt buộc khai báo nguồn ảnh (URL hoặc mô tả nguồn tự chụp).';
        }
        if ($licenseCode === '') {
            $errors[] = 'Bắt buộc chọn giấy phép / quyền sử dụng.';
        }

        if (!empty($errors)) {
            flash('error', implode(' ', $errors));
            redirect('/admin/images/upload');
        }

        try {
            $fileInfo = $this->storage->inspectUpload($_FILES['image_file'] ?? []);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect('/admin/images/upload');
        }

        // Chống tạo bản ghi trùng lặp khi người dùng bấm thử lại cùng tệp ảnh
        $duplicate = $this->repos->images->findBySha256($fileInfo['sha256']);
        if ($duplicate !== null && ($duplicate['status'] ?? '') !== 'deleted') {
            flash(
                'warning',
                'Tệp ảnh này đã tồn tại trong kho ("' . (string) $duplicate['title'] . '"). Hệ thống giữ nguyên bản ghi cũ để tránh tạo trùng.'
            );
            redirect('/admin/images/' . urlencode((string) $duplicate['id']) . '/edit');
        }

        $imageId = uuid4();
        try {
            $stored = $this->storage->persist($fileInfo, $imageId, true);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect('/admin/images/upload');
        }

        $licMeta = license_info($licenseCode, $licenseUrl);
        $record = [
            'id' => $imageId,
            'collection_id' => $collectionId,
            'title' => $title,
            'description_tags' => $descriptionTags,
            'file_path' => $stored['file_path'],
            'thumb_path' => $stored['thumb_path'],
            'mime_type' => $fileInfo['mime'],
            'file_size_bytes' => $fileInfo['size'],
            'file_sha256' => $fileInfo['sha256'],
            'author_name' => $authorName,
            'source_url' => $sourceUrl,
            'license_code' => $licenseCode,
            'license_url' => $licMeta['url'],
            'attribution_note' => $attributionNote,
            'status' => $status,
            'index_status' => $status === 'published' ? 'pending' : 'indexed',
            'index_error' => '',
            'created_at' => now_iso(),
            'updated_at' => now_iso(),
        ];

        $this->repos->images->create($record);

        if ($status === 'published') {
            $syncRes = $this->sync->indexSingleImage($record);
            if ($syncRes['ok']) {
                flash('success', "Đã tải ảnh \"{$title}\" và lập chỉ mục SigLIP thành công.");
            } else {
                flash(
                    'warning',
                    "Đã lưu ảnh \"{$title}\" vào kho nhưng dịch vụ AI Python gặp lỗi ({$syncRes['error']}). Ảnh được giữ nguyên ở trạng thái lỗi chỉ mục — bạn có thể bấm \"Thử lập chỉ mục lại\" mà không lo tạo trùng bản ghi."
                );
            }
        } else {
            flash('success', "Đã lưu ảnh \"{$title}\" ở trạng thái Ẩn (chưa xuất hiện trong tìm kiếm công khai).");
        }

        redirect('/admin/images');
    }

    public function showEditForm(string $id): void
    {
        $this->requireAdmin();
        $image = $this->repos->images->findById($id);
        if ($image === null) {
            flash('error', 'Không tìm thấy ảnh cần chỉnh sửa.');
            redirect('/admin/images');
        }

        render_view('admin/image_form', [
            'pageTitle' => 'Chỉnh sửa ảnh & ghi công',
            'mode' => 'edit',
            'image' => $image,
            'collections' => $this->repos->collections->all(false),
            'licenses' => license_catalog(),
            'maxMb' => round(AppConfig::uploadMaxBytes() / (1024 * 1024), 1),
        ]);
    }

    public function updateImage(string $id): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/images/' . urlencode($id) . '/edit');

        $existing = $this->repos->images->findById($id);
        if ($existing === null) {
            flash('error', 'Không tìm thấy ảnh cần cập nhật.');
            redirect('/admin/images');
        }

        $title = trim((string) ($_POST['title'] ?? ''));
        $collectionId = trim((string) ($_POST['collection_id'] ?? ''));
        $descriptionTags = trim((string) ($_POST['description_tags'] ?? ''));
        $authorName = trim((string) ($_POST['author_name'] ?? ''));
        $sourceUrl = trim((string) ($_POST['source_url'] ?? ''));
        $licenseCode = trim((string) ($_POST['license_code'] ?? ''));
        $licenseUrl = trim((string) ($_POST['license_url'] ?? ''));
        $attributionNote = trim((string) ($_POST['attribution_note'] ?? ''));
        $status = (($_POST['status'] ?? 'published') === 'hidden') ? 'hidden' : 'published';

        if ($title === '' || $authorName === '' || $sourceUrl === '' || $licenseCode === '' || $collectionId === '') {
            flash('error', 'Tên ảnh, bộ sưu tập, tác giả, nguồn và giấy phép là các trường bắt buộc.');
            redirect('/admin/images/' . urlencode($id) . '/edit');
        }

        $licMeta = license_info($licenseCode, $licenseUrl);
        $fields = [
            'collection_id' => $collectionId,
            'title' => $title,
            'description_tags' => $descriptionTags,
            'author_name' => $authorName,
            'source_url' => $sourceUrl,
            'license_code' => $licenseCode,
            'license_url' => $licMeta['url'],
            'attribution_note' => $attributionNote,
            'status' => $status,
        ];
        $this->repos->images->update($id, $fields);

        $updated = array_merge($existing, $fields);
        if ($status === 'published') {
            $syncRes = $this->sync->indexSingleImage($updated);
            if ($syncRes['ok']) {
                flash('success', 'Đã cập nhật thông tin ảnh và đồng bộ lại chỉ mục tìm kiếm.');
            } else {
                flash('warning', 'Đã lưu thay đổi thông tin ảnh nhưng đồng bộ chỉ mục Python bị lỗi: ' . $syncRes['error']);
            }
        } else {
            $this->python->deleteImage($id);
            flash('success', 'Đã cập nhật và ẩn ảnh khỏi kết quả tìm kiếm công khai.');
        }

        $returnTo = trim((string) ($_POST['return_to'] ?? ''));
        redirect($returnTo !== '' ? $returnTo : '/admin/images');
    }

    public function toggleStatus(string $id): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/images');

        $img = $this->repos->images->findById($id);
        if ($img === null) {
            flash('error', 'Không tìm thấy ảnh.');
            redirect('/admin/images');
        }

        $newStatus = (($img['status'] ?? 'published') === 'published') ? 'hidden' : 'published';
        $this->repos->images->update($id, ['status' => $newStatus]);
        $img['status'] = $newStatus;

        if ($newStatus === 'hidden') {
            $this->python->deleteImage($id);
            flash('success', 'Đã ẩn ảnh "' . $img['title'] . '" và loại khỏi kết quả tìm kiếm.');
        } else {
            $syncRes = $this->sync->indexSingleImage($img);
            if ($syncRes['ok']) {
                flash('success', 'Đã công bố lại ảnh "' . $img['title'] . '" và cập nhật chỉ mục tìm kiếm.');
            } else {
                flash('warning', 'Đã công bố lại ảnh nhưng chưa lập chỉ mục được do Python lỗi: ' . $syncRes['error']);
            }
        }

        redirect('/admin/images');
    }

    public function deleteImage(string $id): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/images');

        $img = $this->repos->images->findById($id);
        if ($img === null) {
            flash('error', 'Không tìm thấy ảnh cần gỡ.');
            redirect('/admin/images');
        }

        $this->python->deleteImage($id);
        $this->repos->embeddings->deleteByImageId($id);
        $this->repos->images->delete($id);
        $this->storage->deleteFiles((string) ($img['file_path'] ?? ''), (string) ($img['thumb_path'] ?? ''));

        flash('success', 'Đã gỡ ảnh "' . $img['title'] . '" khỏi kho và xóa khỏi chỉ mục tìm kiếm.');
        redirect('/admin/images');
    }

    public function retryIndex(string $id): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/images');

        $img = $this->repos->images->findById($id);
        if ($img === null) {
            flash('error', 'Không tìm thấy ảnh.');
            redirect('/admin/images');
        }

        $res = $this->sync->indexSingleImage($img);
        if ($res['ok']) {
            flash('success', 'Đã lập chỉ mục lại thành công cho ảnh "' . $img['title'] . '" (không tạo bản ghi trùng).');
        } else {
            flash('error', 'Thử lại thất bại: ' . $res['error']);
        }
        redirect('/admin/images');
    }

    public function reindexAll(): void
    {
        $this->requireAdmin();
        $returnTo = trim((string) ($_POST['return_to'] ?? '/admin/images'));
        $this->requireCsrf($returnTo);

        $res = $this->sync->reindexAllPublished();
        if ($res['ok']) {
            flash('success', "Đã dựng lại chỉ mục toàn kho: {$res['indexed']} ảnh thành công, {$res['failed']} ảnh lỗi.");
        } else {
            flash('error', 'Không thể dựng lại chỉ mục: ' . $res['error']);
        }

        redirect($returnTo);
    }
}
