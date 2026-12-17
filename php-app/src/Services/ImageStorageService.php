<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;
use RuntimeException;

/**
 * Xử lý lưu tệp ảnh an toàn (kiểm tra MIME thực, kích thước, SHA-256) và tạo thumbnail bằng GD.
 */
final class ImageStorageService
{
    private string $origDir;
    private string $thumbDir;

    public function __construct()
    {
        $this->origDir = PUBLIC_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'originals';
        $this->thumbDir = PUBLIC_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'thumbs';
        if (!is_dir($this->origDir)) {
            mkdir($this->origDir, 0775, true);
        }
        if (!is_dir($this->thumbDir)) {
            mkdir($this->thumbDir, 0775, true);
        }
    }

    /**
     * Kiểm tra tệp tải lên từ form HTML và trả về metadata chưa di chuyển tệp.
     * @return array{tmp_name:string,mime:string,size:int,sha256:string,ext:string}
     */
    public function inspectUpload(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadErrorMessage($error));
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_file($tmpName)) {
            throw new RuntimeException('Không tìm thấy tệp tạm sau khi tải lên.');
        }

        return $this->inspectLocalFile($tmpName);
    }

    /**
     * Kiểm tra một tệp cục bộ (dùng cho cả upload và seed dữ liệu mẫu).
     * @return array{tmp_name:string,mime:string,size:int,sha256:string,ext:string}
     */
    public function inspectLocalFile(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new RuntimeException("Không tìm thấy tệp ảnh nguồn: {$filePath}");
        }

        $size = (int) filesize($filePath);
        if ($size <= 0) {
            throw new RuntimeException('Tệp ảnh rỗng.');
        }
        if ($size > AppConfig::uploadMaxBytes()) {
            $maxMb = round(AppConfig::uploadMaxBytes() / (1024 * 1024), 1);
            throw new RuntimeException("Tệp ảnh vượt quá dung lượng tối đa ({$maxMb} MB).");
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $filePath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        $allowed = AppConfig::allowedMimeTypes();
        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException("Định dạng tệp không được hỗ trợ ({$mime}). Chỉ chấp nhận: " . implode(', ', $allowed));
        }

        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $ext = $extMap[$mime] ?? 'jpg';
        $sha256 = (string) hash_file('sha256', $filePath);
        $dims = @getimagesize($filePath);
        $width = (is_array($dims) && isset($dims[0])) ? (int) $dims[0] : 0;
        $height = (is_array($dims) && isset($dims[1])) ? (int) $dims[1] : 0;
        $orientation = classify_orientation($width, $height);

        return [
            'tmp_name' => $filePath,
            'mime' => $mime,
            'size' => $size,
            'sha256' => $sha256,
            'ext' => $ext,
            'width' => $width,
            'height' => $height,
            'orientation' => $orientation,
        ];
    }

    /**
     * Lưu ảnh gốc vào kho tệp và sinh ảnh thu nhỏ (chiều rộng tối đa 480px).
     * @param array{tmp_name:string,mime:string,size:int,sha256:string,ext:string} $info
     * @return array{file_path:string,thumb_path:string,abs_path:string}
     */
    public function persist(array $info, string $imageId, bool $isUploadedFile = true): array
    {
        $filename = $imageId . '.' . $info['ext'];
        $destOrig = $this->origDir . DIRECTORY_SEPARATOR . $filename;
        $destThumb = $this->thumbDir . DIRECTORY_SEPARATOR . $imageId . '.jpg';

        $ok = $isUploadedFile
            ? move_uploaded_file($info['tmp_name'], $destOrig)
            : copy($info['tmp_name'], $destOrig);

        if (!$ok) {
            throw new RuntimeException('Không thể lưu tệp ảnh vào thư mục lưu trữ.');
        }

        $thumbRel = 'storage/uploads/originals/' . $filename;
        if ($this->createThumbnail($destOrig, $destThumb, $info['mime'], 480)) {
            $thumbRel = 'storage/uploads/thumbs/' . $imageId . '.jpg';
        }

        return [
            'file_path' => 'storage/uploads/originals/' . $filename,
            'thumb_path' => $thumbRel,
            'abs_path' => $destOrig,
        ];
    }

    public function deleteFiles(?string $filePath, ?string $thumbPath): void
    {
        foreach ([$filePath, $thumbPath] as $rel) {
            if ($rel === null || $rel === '') {
                continue;
            }
            $abs = PUBLIC_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($rel, '/'));
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }

    public function absoluteFilePath(string $relativePath): string
    {
        return PUBLIC_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($relativePath, '/'));
    }

    private function createThumbnail(string $srcPath, string $dstPath, string $mime, int $maxWidth): bool
    {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($srcPath),
            'image/png' => @imagecreatefrompng($srcPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
            default => false,
        };
        if ($src === false) {
            return false;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($src);
            return false;
        }

        if ($w <= $maxWidth) {
            $newW = $w;
            $newH = $h;
        } else {
            $newW = $maxWidth;
            $newH = max(1, (int) round($h * ($maxWidth / $w)));
        }

        $dst = imagecreatetruecolor($newW, $newH);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
        $saved = @imagejpeg($dst, $dstPath, 84);

        imagedestroy($src);
        imagedestroy($dst);
        return $saved;
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Tệp ảnh quá lớn so với giới hạn cho phép.',
            UPLOAD_ERR_PARTIAL => 'Tệp tải lên bị gián đoạn giữa chừng.',
            UPLOAD_ERR_NO_FILE => 'Vui lòng chọn một tệp ảnh để tải lên.',
            default => "Lỗi tải tệp (mã {$code}).",
        };
    }
}
