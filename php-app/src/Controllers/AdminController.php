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
        $filterQuery = trim((string) ($_GET['q'] ?? ''));
        $perPage = isset($_GET['per_page']) ? max(10, min(100, (int) $_GET['per_page'])) : 25;
        $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;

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

        $allImages = $this->repos->images->list($filters, true);
        if ($filterQuery !== '') {
            $needle = mb_strtolower($filterQuery, 'UTF-8');
            $allImages = array_values(array_filter(
                $allImages,
                static function (array $img) use ($needle): bool {
                    $hay = mb_strtolower(
                        (string) ($img['id'] ?? '') . ' ' .
                        (string) ($img['title'] ?? '') . ' ' .
                        (string) ($img['description_tags'] ?? '') . ' ' .
                        (string) ($img['author_name'] ?? '') . ' ' .
                        (string) ($img['license_code'] ?? ''),
                        'UTF-8'
                    );
                    return str_contains($hay, $needle);
                }
            ));
        }

        $totalFiltered = count($allImages);
        $totalPages = max(1, (int) ceil($totalFiltered / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $images = array_slice($allImages, $offset, $perPage);

        $collections = $this->repos->collections->all(false);
        $colMap = [];
        foreach ($collections as $c) {
            $colMap[(string) $c['id']] = $c;
        }

        $aiHealth = $this->python->health();

        render_view('admin/images', [
            'pageTitle' => 'Quản lý kho ảnh & giấy phép',
            'images' => $images,
            'totalFiltered' => $totalFiltered,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'collections' => $collections,
            'colMap' => $colMap,
            'filters' => [
                'collection_id' => $filterCollection,
                'status' => $filterStatus,
                'index_status' => $filterIndex,
                'q' => $filterQuery,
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
            'width' => (int) ($fileInfo['width'] ?? 0),
            'height' => (int) ($fileInfo['height'] ?? 0),
            'orientation' => (string) ($fileInfo['orientation'] ?? ''),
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

    /**
     * Giao diện nhập ảnh hàng loạt bằng tệp ZIP (chứa metadata.csv và tệp ảnh).
     */
    public function showBulkImportForm(): void
    {
        $this->requireAdmin();
        $collections = $this->repos->collections->all(false);
        render_view('admin/bulk_import', [
            'pageTitle' => 'Nhập ảnh hàng loạt (ZIP + CSV)',
            'collections' => $collections,
            'report' => null,
        ]);
    }

    /**
     * Xử lý nhập hàng loạt: giải nén an toàn (chống Zip-Slip), kiểm tra MIME/SHA-256/TASL,
     * ghi vào DB qua RepositoryInterface và lập chỉ mục SigLIP tự động.
     */
    public function handleBulkImport(): void
    {
        $this->requireAdmin();
        $this->requireCsrf('/admin/images/bulk-import');

        $collections = $this->repos->collections->all(false);
        $fallbackCollectionId = trim((string) ($_POST['default_collection_id'] ?? ''));

        if (!class_exists(\ZipArchive::class)) {
            flash('error', 'Máy chủ PHP chưa bật extension zip (ZipArchive).');
            redirect('/admin/images/bulk-import');
        }

        $zipFile = $_FILES['bundle_zip'] ?? null;
        if (!is_array($zipFile) || (int) ($zipFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('error', 'Vui lòng chọn tệp nén .zip hợp lệ (chứa metadata.csv và các tệp ảnh).');
            redirect('/admin/images/bulk-import');
        }

        $tmpZip = (string) ($zipFile['tmp_name'] ?? '');
        $zip = new \ZipArchive();
        if ($tmpZip === '' || $zip->open($tmpZip) !== true) {
            flash('error', 'Không thể mở tệp .zip tải lên.');
            redirect('/admin/images/bulk-import');
        }

        $extractDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'iv_bulk_' . uuid4();
        mkdir($extractDir, 0775, true);

        $report = [
            'imported' => 0,
            'indexed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'messages' => [],
        ];

        try {
            $csvPath = null;
            $imageFilesByBase = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) $zip->getNameIndex($i);
                if (
                    str_ends_with($entryName, '/')
                    || str_contains($entryName, '__MACOSX')
                    || str_contains($entryName, '..')
                ) {
                    continue;
                }
                $base = basename($entryName);
                if ($base === '' || str_starts_with($base, '.')) {
                    continue;
                }
                $stream = $zip->getStream($entryName);
                if ($stream === false) {
                    continue;
                }
                $dest = $extractDir . DIRECTORY_SEPARATOR . $base;
                $out = fopen($dest, 'wb');
                if ($out !== false) {
                    stream_copy_to_stream($stream, $out);
                    fclose($out);
                    if (strtolower($base) === 'metadata.csv') {
                        $csvPath = $dest;
                    } else {
                        $imageFilesByBase[$base] = $dest;
                    }
                }
                fclose($stream);
            }
            $zip->close();

            if ($csvPath === null || !is_file($csvPath)) {
                flash('error', 'Không tìm thấy tệp metadata.csv bên trong tệp .zip.');
                redirect('/admin/images/bulk-import');
            }

            $fh = fopen($csvPath, 'r');
            if ($fh === false) {
                flash('error', 'Không thể đọc tệp metadata.csv.');
                redirect('/admin/images/bulk-import');
            }

            $headers = fgetcsv($fh);
            if (!is_array($headers)) {
                fclose($fh);
                flash('error', 'Tệp metadata.csv rỗng hoặc sai định dạng.');
                redirect('/admin/images/bulk-import');
            }
            // Bỏ UTF-8 BOM ở cột đầu tiên nếu có
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            $headers = array_map('trim', $headers);

            $colBySlug = [];
            foreach ($collections as $c) {
                $colBySlug[(string) ($c['slug'] ?? '')] = (string) $c['id'];
            }

            $rowNum = 1;
            while (($row = fgetcsv($fh)) !== false) {
                $rowNum++;
                if (count($row) < count($headers)) {
                    continue;
                }
                $rec = array_combine($headers, $row);
                if (!is_array($rec)) {
                    continue;
                }

                $filename = basename(trim((string) ($rec['filename'] ?? '')));
                $title = trim((string) ($rec['title'] ?? ''));
                $author = trim((string) ($rec['author_name'] ?? ''));
                $source = trim((string) ($rec['source_url'] ?? ''));
                $license = trim((string) ($rec['license_code'] ?? ''));

                if ($filename === '' || $title === '' || $author === '' || $source === '' || $license === '') {
                    $report['failed']++;
                    $report['messages'][] = "Dòng {$rowNum}: Thiếu trường bắt buộc (filename, title, author_name, source_url, license_code).";
                    continue;
                }

                if (!isset($imageFilesByBase[$filename])) {
                    $report['failed']++;
                    $report['messages'][] = "Dòng {$rowNum}: Không tìm thấy tệp ảnh '{$filename}' trong ZIP.";
                    continue;
                }

                // Xác định bộ sưu tập (ưu tiên collection_slug trong CSV, tạo mới nếu chưa có, hoặc dùng bộ sưu tập mặc định)
                $colSlug = trim((string) ($rec['collection_slug'] ?? ''));
                $colName = trim((string) ($rec['collection_name'] ?? $colSlug));
                $collectionId = $fallbackCollectionId;
                if ($colSlug !== '') {
                    if (isset($colBySlug[$colSlug])) {
                        $collectionId = $colBySlug[$colSlug];
                    } else {
                        $existingCol = $this->repos->collections->findBySlug($colSlug);
                        if ($existingCol !== null) {
                            $collectionId = (string) $existingCol['id'];
                            $colBySlug[$colSlug] = $collectionId;
                        } else {
                            $newColId = 'col-' . slugify($colSlug);
                            if ($this->repos->collections->findById($newColId) !== null) {
                                $newColId = uuid4();
                            }
                            $this->repos->collections->create([
                                'id' => $newColId,
                                'name' => $colName !== '' ? $colName : $colSlug,
                                'slug' => $colSlug,
                                'description' => "Tạo tự động khi nhập hàng loạt: {$colName}",
                                'is_public' => true,
                                'created_at' => now_iso(),
                            ]);
                            $collectionId = $newColId;
                            $colBySlug[$colSlug] = $collectionId;
                        }
                    }
                }

                if ($collectionId === '') {
                    $report['failed']++;
                    $report['messages'][] = "Dòng {$rowNum}: Không xác định được bộ sưu tập.";
                    continue;
                }

                try {
                    $fileInfo = $this->storage->inspectLocalFile($imageFilesByBase[$filename]);
                } catch (Throwable $ex) {
                    $report['failed']++;
                    $report['messages'][] = "Dòng {$rowNum} ({$filename}): {$ex->getMessage()}";
                    continue;
                }

                if ($this->repos->images->findBySha256($fileInfo['sha256']) !== null) {
                    $report['skipped']++;
                    $report['messages'][] = "Dòng {$rowNum} ({$filename}): Bỏ qua do trùng SHA-256 với ảnh đã có.";
                    continue;
                }

                $imageId = trim((string) ($rec['image_id'] ?? ''));
                if ($imageId === '' || $this->repos->images->findById($imageId) !== null) {
                    $imageId = uuid4();
                }

                $stored = $this->storage->persist($fileInfo, $imageId, false);
                $status = in_array(trim((string) ($rec['status'] ?? 'published')), ['published', 'hidden'], true)
                    ? trim((string) ($rec['status'] ?? 'published'))
                    : 'published';

                $imgRecord = [
                    'id' => $imageId,
                    'collection_id' => $collectionId,
                    'title' => $title,
                    'description_tags' => trim((string) ($rec['description_tags'] ?? '')),
                    'file_path' => $stored['file_path'],
                    'thumb_path' => $stored['thumb_path'],
                    'mime_type' => $fileInfo['mime'],
                    'file_size_bytes' => $fileInfo['size'],
                    'width' => (int) ($fileInfo['width'] ?? 0),
                    'height' => (int) ($fileInfo['height'] ?? 0),
                    'orientation' => (string) ($fileInfo['orientation'] ?? ''),
                    'file_sha256' => $fileInfo['sha256'],
                    'author_name' => $author,
                    'source_url' => $source,
                    'license_code' => $license,
                    'license_url' => trim((string) ($rec['license_url'] ?? '')),
                    'attribution_note' => trim((string) ($rec['attribution_note'] ?? '')),
                    'status' => $status,
                    'index_status' => 'pending',
                    'index_error' => '',
                    'created_at' => now_iso(),
                    'updated_at' => now_iso(),
                ];

                $this->repos->images->create($imgRecord);
                $report['imported']++;

                if ($status === 'published') {
                    $idxRes = $this->sync->indexSingleImage($imgRecord);
                    if ($idxRes['ok']) {
                        $report['indexed']++;
                    }
                }
            }
            fclose($fh);
        } finally {
            // Dọn thư mục giải nén tạm
            foreach (glob($extractDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($extractDir);
        }

        render_view('admin/bulk_import', [
            'pageTitle' => 'Kết quả nhập ảnh hàng loạt',
            'collections' => $this->repos->collections->all(false),
            'report' => $report,
        ]);
    }

    /**
     * API quản trị (POST /admin/api/suggest-tags): Gợi ý tự động Bộ sưu tập & từ khóa tiếng Việt bằng SigLIP zero-shot.
     */
    public function apiSuggestTagsForImage(): void
    {
        if (!is_admin()) {
            json_response(['status' => 'error', 'error' => 'Yêu cầu đăng nhập quản trị.'], 401);
        }
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            json_response(['status' => 'error', 'error' => 'Thiếu hoặc sai mã xác thực CSRF.'], 403);
        }

        $file = $_FILES['image_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            json_response(['status' => 'error', 'error' => 'Vui lòng chọn tệp ảnh trước khi bấm gợi ý AI.'], 422);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmpPath === '' || !is_file($tmpPath) || $size <= 0 || $size > AppConfig::uploadMaxBytes()) {
            json_response(['status' => 'error', 'error' => 'Tệp ảnh không hợp lệ hoặc vượt quá giới hạn dung lượng.'], 422);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $realMime = (string) $finfo->file($tmpPath);
        if (!in_array($realMime, ['image/jpeg', 'image/png', 'image/webp'], true) || @getimagesize($tmpPath) === false) {
            json_response(['status' => 'error', 'error' => "Định dạng ảnh không hợp lệ ({$realMime})."], 422);
        }

        $rawBytes = @file_get_contents($tmpPath);
        if ($rawBytes === false || $rawBytes === '') {
            json_response(['status' => 'error', 'error' => 'Không đọc được nội dung tệp ảnh.'], 422);
        }

        $collections = $this->repos->collections->all(false);
        $colPayload = [];
        foreach ($collections as $c) {
            $colPayload[] = [
                'id' => (string) $c['id'],
                'name' => (string) ($c['name'] ?? ''),
                'description' => (string) ($c['description'] ?? ''),
            ];
        }

        // Gom danh sách thẻ tiếng Việt phổ biến trong kho để SigLIP zero-shot chấm điểm
        $tagFreq = [];
        foreach ($this->repos->images->list(['status' => 'published'], true) as $img) {
            $tags = (string) ($img['description_tags'] ?? '');
            foreach (preg_split('/[,;.|]+/u', $tags) ?: [] as $part) {
                $t = trim((string) $part);
                $len = mb_strlen($t, 'UTF-8');
                if ($len >= 3 && $len <= 36) {
                    $key = mb_strtolower($t, 'UTF-8');
                    if (!isset($tagFreq[$key])) {
                        $tagFreq[$key] = ['label' => $t, 'count' => 0];
                    }
                    $tagFreq[$key]['count']++;
                }
            }
        }
        usort($tagFreq, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
        $candidateTags = array_map(
            static fn(array $x): string => $x['label'],
            array_slice($tagFreq, 0, 48)
        );

        $this->sync->ensurePythonVectorsLoaded();
        $res = $this->python->suggestTagsForImage(base64_encode($rawBytes), $colPayload, $candidateTags, 8);
        if (!$res['ok'] || !is_array($res['data'])) {
            $code = ($res['status'] >= 400 && $res['status'] < 600) ? $res['status'] : 503;
            json_response([
                'status' => 'error',
                'error' => (string) ($res['error'] ?? 'Dịch vụ AI chưa phản hồi.'),
            ], $code);
        }

        json_response([
            'status' => 'ok',
            'best_collection_id' => $res['data']['best_collection_id'] ?? null,
            'best_collection_name' => $res['data']['best_collection_name'] ?? null,
            'collection_scores' => $res['data']['collection_scores'] ?? [],
            'suggested_tags' => $res['data']['suggested_tags'] ?? [],
            'latency_ms' => (int) ($res['data']['latency_ms'] ?? 0),
        ], 200);
    }

    /**
     * Màn hình Quản trị Thống kê & Phân tích truy vấn (GET /admin/analytics).
     */
    public function analyticsIndex(): void
    {
        $this->requireAdmin();

        $daysParam = isset($_GET['days']) ? (int) $_GET['days'] : 30;
        if (!in_array($daysParam, [7, 30, 0], true)) {
            $daysParam = 30;
        }

        $summary = [
            'total_searches' => 0,
            'text_searches' => 0,
            'image_searches' => 0,
            'with_results_count' => 0,
            'zero_results_count' => 0,
            'hit_rate_pct' => 0.0,
            'zero_rate_pct' => 0.0,
            'avg_latency_ms' => 0.0,
        ];
        $topQueries = [];
        $zeroQueries = [];
        $dailyTrend = [];
        $analyticsWarning = null;

        try {
            $summary = $this->repos->searchLogs->summary($daysParam);
            $topQueries = $this->repos->searchLogs->topQueries(15, $daysParam);
            $zeroQueries = $this->repos->searchLogs->zeroResultQueries(15, $daysParam);
            $dailyTrend = $this->repos->searchLogs->dailyTrend($daysParam);
        } catch (Throwable $e) {
            $analyticsWarning = 'Chưa đọc được nhật ký tìm kiếm: ' . $e->getMessage();
        }

        // Phân bố kho ảnh công bố theo Bộ sưu tập và theo 3 Khổ ảnh
        $collections = $this->repos->collections->all(false);
        $published = $this->repos->images->list(['status' => 'published'], true);
        $colCounts = [];
        foreach ($collections as $c) {
            $colCounts[(string) $c['id']] = [
                'id' => (string) $c['id'],
                'name' => (string) $c['name'],
                'slug' => (string) $c['slug'],
                'count' => 0,
            ];
        }
        $orientationCounts = [
            'landscape' => 0,
            'portrait' => 0,
            'square' => 0,
            'unknown' => 0,
        ];
        foreach ($published as $img) {
            $cid = (string) ($img['collection_id'] ?? '');
            if (isset($colCounts[$cid])) {
                $colCounts[$cid]['count']++;
            }
            $ori = image_dimensions_and_orientation($img)['orientation'];
            if (isset($orientationCounts[$ori])) {
                $orientationCounts[$ori]++;
            } else {
                $orientationCounts['unknown']++;
            }
        }
        $collectionDist = array_values($colCounts);
        usort($collectionDist, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);

        render_view('admin/analytics', [
            'pageTitle' => 'Thống kê & Phân tích truy vấn',
            'days' => $daysParam,
            'summary' => $summary,
            'topQueries' => $topQueries,
            'zeroQueries' => $zeroQueries,
            'dailyTrend' => $dailyTrend,
            'collectionDist' => $collectionDist,
            'orientationCounts' => $orientationCounts,
            'totalPublished' => count($published),
            'analyticsWarning' => $analyticsWarning,
        ]);
    }

    /**
     * Xuất báo cáo nhật ký tìm kiếm ra tệp CSV chuẩn UTF-8 BOM (GET /admin/analytics/export).
     */
    public function exportAnalyticsCsv(): void
    {
        $this->requireAdmin();

        $daysParam = isset($_GET['days']) ? (int) $_GET['days'] : 30;
        if (!in_array($daysParam, [7, 30, 0], true)) {
            $daysParam = 30;
        }

        $rows = [];
        try {
            $rows = $this->repos->searchLogs->recent(1000, $daysParam);
        } catch (Throwable) {
            $rows = [];
        }

        $filename = 'search-analytics-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');

        // UTF-8 BOM để Microsoft Excel mở đúng dấu tiếng Việt
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fputcsv($out, [
                'created_at',
                'search_type',
                'query_text',
                'collection_slug',
                'license_code',
                'orientation',
                'result_count',
                'top_score',
                'latency_ms',
            ]);
            foreach ($rows as $r) {
                fputcsv($out, [
                    (string) ($r['created_at'] ?? ''),
                    (string) ($r['search_type'] ?? 'text'),
                    (string) ($r['query_text'] ?? ''),
                    (string) ($r['collection_slug'] ?? ''),
                    (string) ($r['license_code'] ?? ''),
                    (string) ($r['orientation'] ?? ''),
                    (int) ($r['result_count'] ?? 0),
                    round((float) ($r['top_score'] ?? 0.0), 4),
                    (int) ($r['latency_ms'] ?? 0),
                ]);
            }
            fclose($out);
        }
        exit;
    }
}
