<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\RepositoryFactory;

/**
 * Điều phối đồng bộ chỉ mục giữa CSDL (MongoDB tạm / PostgreSQL / MySQL) và dịch vụ Python SigLIP.
 */
final class IndexSyncService
{
    public function __construct(
        private RepositoryFactory $repos,
        private PythonClientService $python,
        private ImageStorageService $storage
    ) {
    }

    public function buildMetadataText(array $image): string
    {
        $parts = array_filter([
            trim((string) ($image['title'] ?? '')),
            trim((string) ($image['description_tags'] ?? '')),
        ]);
        return implode('. ', $parts);
    }

    /**
     * Lập chỉ mục cho một ảnh cụ thể (idempotent theo image_id).
     * @return array{ok:bool,error:?string}
     */
    public function indexSingleImage(array $image): array
    {
        $imageId = (string) $image['id'];
        if (($image['status'] ?? '') !== 'published') {
            $this->python->deleteImage($imageId);
            return ['ok' => true, 'error' => null];
        }

        $absPath = $this->storage->absoluteFilePath((string) $image['file_path']);
        $metaText = $this->buildMetadataText($image);
        $res = $this->python->indexImage($imageId, $absPath, $metaText);

        if (!$res['ok'] || !is_array($res['data'])) {
            $err = (string) ($res['error'] ?? 'Lỗi lập chỉ mục không xác định.');
            $this->repos->images->update($imageId, [
                'index_status' => 'failed',
                'index_error' => $err,
            ]);
            return ['ok' => false, 'error' => $err];
        }

        $data = $res['data'];
        $this->repos->embeddings->upsert(
            $imageId,
            (string) ($data['model_name'] ?? 'google/siglip-base-patch16-256-multilingual'),
            (int) ($data['embedding_dim'] ?? 768),
            is_array($data['vision_vector'] ?? null) ? $data['vision_vector'] : [],
            is_array($data['meta_vector'] ?? null) ? $data['meta_vector'] : []
        );

        $this->repos->images->update($imageId, [
            'index_status' => 'indexed',
            'index_error' => '',
        ]);

        return ['ok' => true, 'error' => null];
    }

    /**
     * Dựng lại toàn bộ chỉ mục từ các ảnh đang công bố.
     * @return array{ok:bool,indexed:int,failed:int,error:?string}
     */
    public function reindexAllPublished(): array
    {
        $images = $this->repos->images->list(['status' => 'published']);
        $items = [];
        foreach ($images as $img) {
            $items[] = [
                'image_id' => (string) $img['id'],
                'image_path' => $this->storage->absoluteFilePath((string) $img['file_path']),
                'metadata_text' => $this->buildMetadataText($img),
            ];
        }

        $res = $this->python->reindexAll($items);
        if (!$res['ok'] || !is_array($res['data'])) {
            return [
                'ok' => false,
                'indexed' => 0,
                'failed' => count($items),
                'error' => (string) ($res['error'] ?? 'Không thể kết nối Python để dựng lại chỉ mục.'),
            ];
        }

        $data = $res['data'];
        $modelName = (string) ($data['model_name'] ?? 'google/siglip-base-patch16-256-multilingual');
        $dim = (int) ($data['embedding_dim'] ?? 768);

        foreach (($data['results'] ?? []) as $item) {
            $imgId = (string) ($item['image_id'] ?? '');
            if ($imgId === '') {
                continue;
            }
            $this->repos->embeddings->upsert(
                $imgId,
                $modelName,
                $dim,
                is_array($item['vision_vector'] ?? null) ? $item['vision_vector'] : [],
                is_array($item['meta_vector'] ?? null) ? $item['meta_vector'] : []
            );
            $this->repos->images->update($imgId, [
                'index_status' => 'indexed',
                'index_error' => '',
            ]);
        }

        foreach (($data['errors'] ?? []) as $errItem) {
            $imgId = (string) ($errItem['image_id'] ?? '');
            if ($imgId === '') {
                continue;
            }
            $this->repos->images->update($imgId, [
                'index_status' => 'failed',
                'index_error' => (string) ($errItem['error'] ?? 'Lỗi mã hóa ảnh'),
            ]);
        }

        return [
            'ok' => true,
            'indexed' => (int) ($data['indexed'] ?? 0),
            'failed' => (int) ($data['failed'] ?? 0),
            'error' => null,
        ];
    }

    /**
     * Đảm bảo Python RAM cache đã có vector khi chạy với PostgreSQL/MySQL và Python vừa khởi động lại.
     */
    public function ensurePythonVectorsLoaded(): void
    {
        $health = $this->python->health();
        if (!$health['ok'] || !is_array($health['data'])) {
            return;
        }
        $countInRam = (int) ($health['data']['indexed_count'] ?? 0);
        if ($countInRam > 0) {
            return;
        }
        $stored = $this->repos->embeddings->all();
        if (empty($stored)) {
            return;
        }
        $imgList = $this->repos->images->list([], true);
        $metaById = [];
        foreach ($imgList as $img) {
            $metaById[(string) $img['id']] = $this->buildMetadataText($img);
        }
        $payload = [];
        foreach ($stored as $row) {
            if (!empty($row['image_id']) && !empty($row['vision_vector'])) {
                $imgId = (string) $row['image_id'];
                $payload[] = [
                    'image_id' => $imgId,
                    'vision_vector' => $row['vision_vector'],
                    'meta_vector' => $row['meta_vector'] ?? [],
                    'metadata_text' => $metaById[$imgId] ?? '',
                ];
            }
        }
        if (!empty($payload)) {
            $this->python->loadVectors($payload);
        }
    }
}
