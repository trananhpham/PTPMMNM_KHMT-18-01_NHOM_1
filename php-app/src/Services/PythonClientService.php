<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;

/**
 * Giao tiếp HTTP/JSON giữa ứng dụng PHP và dịch vụ Python (FastAPI + SigLIP Multilingual).
 * Luôn xử lý lỗi kết nối / timeout an toàn, không ném fatal error làm sập giao diện web.
 */
final class PythonClientService
{
    private string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? AppConfig::pythonServiceUrl(), '/');
    }

    /** @return array{ok:bool,status:int,data:?array,error:?string} */
    public function health(): array
    {
        return $this->request('GET', '/health', null, AppConfig::pythonConnectTimeout() + 2);
    }

    /** @return array{ok:bool,status:int,data:?array,error:?string} */
    public function indexImage(string $imageId, string $imagePath, string $metadataText = '', ?string $requestId = null): array
    {
        return $this->request(
            'POST',
            '/index-image',
            [
                'request_id' => $requestId ?? uuid4(),
                'image_id' => $imageId,
                'image_path' => $imagePath,
                'metadata_text' => $metadataText,
            ],
            AppConfig::pythonIndexTimeout()
        );
    }

    /** @return array{ok:bool,status:int,data:?array,error:?string} */
    public function deleteImage(string $imageId): array
    {
        return $this->request('POST', '/delete-image', ['image_id' => $imageId], 10);
    }

    /**
     * @param list<array{image_id:string,image_path:string,metadata_text:string}> $items
     * @return array{ok:bool,status:int,data:?array,error:?string}
     */
    public function reindexAll(array $items): array
    {
        $timeout = max(60, count($items) * 5);
        return $this->request('POST', '/reindex-all', ['items' => $items], $timeout);
    }

    /**
     * @param list<array{image_id:string,vision_vector:list<float>,meta_vector:list<float>}> $items
     * @return array{ok:bool,status:int,data:?array,error:?string}
     */
    public function loadVectors(array $items): array
    {
        return $this->request('POST', '/load-vectors', ['items' => $items], 30);
    }

    /**
     * @param list<string>|null $candidateIds
     * @return array{ok:bool,status:int,data:?array,error:?string}
     */
    public function search(
        string $query,
        ?array $candidateIds = null,
        ?int $topK = null,
        string $mode = 'hybrid',
        ?float $alpha = null,
        bool $applyThreshold = true
    ): array {
        $payload = [
            'query' => $query,
            'candidate_ids' => $candidateIds,
            'top_k' => $topK ?? AppConfig::defaultTopK(),
            'mode' => $mode,
            'alpha' => $alpha ?? AppConfig::hybridAlpha(),
            'min_score' => AppConfig::minScore(),
            'apply_threshold' => $applyThreshold,
        ];
        return $this->request('POST', '/search', $payload, AppConfig::pythonSearchTimeout());
    }

    /**
     * Tìm các ảnh tương tự về mặt thị giác dựa trên vector SigLIP đã lưu.
     * @param list<string>|null $candidateIds
     * @return array{ok:bool,status:int,data:?array,error:?string}
     */
    public function similar(string $imageId, ?array $candidateIds = null, int $topK = 4): array
    {
        $payload = [
            'image_id' => $imageId,
            'candidate_ids' => $candidateIds,
            'top_k' => max(1, min(24, $topK)),
        ];
        return $this->request('POST', '/similar', $payload, AppConfig::pythonSearchTimeout());
    }

    /**
     * Tìm kiếm ngược bằng hình ảnh tải lên (Reverse Image Search).
     * @param list<string>|null $candidateIds
     * @return array{ok:bool,status:int,data:?array,error:?string}
     */
    public function searchByImage(string $imageBase64, ?array $candidateIds = null, int $topK = 12): array
    {
        $payload = [
            'image_base64' => $imageBase64,
            'candidate_ids' => $candidateIds,
            'top_k' => max(1, min(60, $topK)),
        ];
        return $this->request('POST', '/search-by-image', $payload, max(20, AppConfig::pythonSearchTimeout()));
    }

    /**
     * Zero-shot Auto-Tagging & gợi ý Bộ sưu tập tự động khi quản trị viên tải ảnh mới.
     * @param list<array{id:string,name:string,description:string}> $collections
     * @param list<string> $candidateTags
     * @return array{ok:bool,status:int,data:?array,error:?string}
     */
    public function suggestTagsForImage(
        string $imageBase64,
        array $collections,
        array $candidateTags,
        int $topKTags = 8
    ): array {
        $payload = [
            'image_base64' => $imageBase64,
            'collections' => $collections,
            'candidate_tags' => $candidateTags,
            'top_k_tags' => max(1, min(15, $topKTags)),
        ];
        return $this->request('POST', '/suggest-tags-for-image', $payload, max(25, AppConfig::pythonIndexTimeout()));
    }

    /** @return array{ok:bool,status:int,data:?array,error:?string} */
    private function request(string $method, string $path, ?array $payload, int $timeout): array
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'Không khởi tạo được kết nối cURL.'];
        }

        $headers = ['Accept: application/json'];
        $token = AppConfig::internalApiToken();
        if ($token !== '') {
            $headers[] = 'X-Internal-Token: ' . $token;
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => AppConfig::pythonConnectTimeout(),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
        ];

        if ($payload !== null) {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json; charset=utf-8';
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $errMsg = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || $raw === false) {
            if ($errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_OPERATION_TIMEOUTED) {
                return [
                    'ok' => false,
                    'status' => 504,
                    'data' => null,
                    'error' => "Dịch vụ AI Python quá thời gian chờ ({$timeout}s). Vui lòng thử lại.",
                ];
            }
            return [
                'ok' => false,
                'status' => 503,
                'data' => null,
                'error' => 'Không kết nối được dịch vụ AI Python (' . ($errMsg !== '' ? $errMsg : "cURL #{$errno}") . ').',
            ];
        }

        $decoded = json_decode((string) $raw, true);
        if ($status >= 200 && $status < 300 && is_array($decoded)) {
            return ['ok' => true, 'status' => $status, 'data' => $decoded, 'error' => null];
        }

        $detail = is_array($decoded) && isset($decoded['detail'])
            ? (is_string($decoded['detail']) ? $decoded['detail'] : json_encode($decoded['detail'], JSON_UNESCAPED_UNICODE))
            : "Dịch vụ Python trả về mã lỗi HTTP {$status}.";

        return ['ok' => false, 'status' => $status, 'data' => is_array($decoded) ? $decoded : null, 'error' => $detail];
    }
}
