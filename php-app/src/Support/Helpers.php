<?php

declare(strict_types=1);

use App\Config\AppConfig;

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function uuid4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function now_iso(): string
{
    return date('Y-m-d H:i:s');
}

function slugify(string $text): string
{
    $map = [
        'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
        'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
        'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
        'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
        'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
        'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y','đ'=>'d',
    ];
    $lower = mb_strtolower(trim($text), 'UTF-8');
    $ascii = strtr($lower, $map);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'bo-suu-tap-' . substr(uuid4(), 0, 6);
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['_csrf_token'];
}

function verify_csrf(?string $token): bool
{
    $expected = $_SESSION['_csrf_token'] ?? '';
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

/** @return list<array{type:string,message:string}> */
function consume_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function is_admin(): bool
{
    $u = current_user();
    return $u !== null && ($u['role'] ?? '') === 'admin';
}

function base_url(): string
{
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $xfp = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $xfp === 'https') ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'];
    }
    return AppConfig::appUrl();
}

function absolute_url(string $path): string
{
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function json_response(array $payload, int $status = 200, bool $cors = false): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if ($cors) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Danh mục giấy phép phổ biến theo chuẩn ghi công Wikimedia Commons (TASL).
 * @return array<string, array{label:string, url:string, summary:string}>
 */
function license_catalog(): array
{
    return [
        'CC0-1.0' => [
            'label' => 'CC0 1.0 (Phạm vi công cộng)',
            'url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.vi',
            'summary' => 'Được tự do sao chép, chỉnh sửa và tái sử dụng không cần xin phép (vẫn khuyến khích ghi nguồn).',
        ],
        'CC-BY-4.0' => [
            'label' => 'CC BY 4.0 (Ghi công tác giả)',
            'url' => 'https://creativecommons.org/licenses/by/4.0/deed.vi',
            'summary' => 'Được chia sẻ và chỉnh sửa cho mọi mục đích nếu ghi rõ tên tác giả, nguồn và liên kết giấy phép.',
        ],
        'CC-BY-SA-4.0' => [
            'label' => 'CC BY-SA 4.0 (Ghi công - Chia sẻ tương tự)',
            'url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.vi',
            'summary' => 'Phải ghi công tác giả, nguồn và phát hành bản phái sinh theo cùng giấy phép CC BY-SA 4.0.',
        ],
        'CC-BY-NC-4.0' => [
            'label' => 'CC BY-NC 4.0 (Ghi công - Phi thương mại)',
            'url' => 'https://creativecommons.org/licenses/by-nc/4.0/deed.vi',
            'summary' => 'Được chia sẻ và chỉnh sửa cho mục đích phi thương mại, kèm ghi công tác giả và giấy phép.',
        ],
        'EDU-INTERNAL' => [
            'label' => 'Sử dụng học thuật có phép',
            'url' => 'https://commons.wikimedia.org/wiki/Commons:Reusing_content_outside_Wikimedia',
            'summary' => 'Tài liệu/ảnh tự chụp phục vụ giảng dạy và nghiên cứu học phần, cần ghi công đầy đủ khi dùng lại.',
        ],
    ];
}

function license_info(string $code, string $customUrl = ''): array
{
    $catalog = license_catalog();
    $entry = $catalog[$code] ?? [
        'label' => $code,
        'url' => 'https://creativecommons.org/licenses/',
        'summary' => 'Kiểm tra điều kiện ghi công và quyền sử dụng theo nguồn gốc của tệp.',
    ];
    if ($customUrl !== '') {
        $entry['url'] = $customUrl;
    }
    $entry['code'] = $code;
    return $entry;
}

/**
 * Chuẩn hóa tham số khổ ảnh hợp lệ ('landscape' | 'portrait' | 'square' | '').
 */
function normalize_orientation(?string $value): string
{
    $v = strtolower(trim((string) ($value ?? '')));
    return in_array($v, ['landscape', 'portrait', 'square'], true) ? $v : '';
}

/**
 * Phân loại khổ ảnh theo tỷ lệ rộng/cao (ngưỡng lệch > 12% cho ngang/dọc, còn lại là vuông).
 */
function classify_orientation(int $width, int $height): string
{
    if ($width <= 0 || $height <= 0) {
        return '';
    }
    $ratio = $width / $height;
    if ($ratio > 1.12) {
        return 'landscape';
    }
    if (($height / $width) > 1.12) {
        return 'portrait';
    }
    return 'square';
}

function orientation_label(string $orientation): string
{
    return match (normalize_orientation($orientation)) {
        'landscape' => 'Ảnh ngang',
        'portrait' => 'Ảnh dọc',
        'square' => 'Ảnh vuông',
        default => '',
    };
}

/**
 * Đọc kích thước thực (width, height) và khổ ảnh (orientation) cho bản ghi ảnh,
 * tự fallback từ tệp ảnh cục bộ + bộ đệm nhẹ trong thư mục tạm cho các bản ghi cũ chưa lưu trường này.
 *
 * @return array{width:int,height:int,orientation:string}
 */
function image_dimensions_and_orientation(array $img): array
{
    $w = (int) ($img['width'] ?? 0);
    $h = (int) ($img['height'] ?? 0);
    $ori = normalize_orientation(isset($img['orientation']) ? (string) $img['orientation'] : '');

    if ($w > 0 && $h > 0) {
        if ($ori === '') {
            $ori = classify_orientation($w, $h);
        }
        return ['width' => $w, 'height' => $h, 'orientation' => $ori];
    }

    if ($ori !== '' && $w <= 0 && $h <= 0) {
        // Trường hợp chỉ có orientation sẵn (vd mock/test chưa có file trên đĩa)
        $relPath = (string) ($img['file_path'] ?? '');
        if ($relPath === '' || !defined('PUBLIC_ROOT')) {
            return ['width' => 0, 'height' => 0, 'orientation' => $ori];
        }
    }

    static $memCache = null;
    static $cacheFile = null;
    static $dirty = false;
    static $shutdownRegistered = false;

    if ($memCache === null) {
        $memCache = [];
        $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'iv_image_dims_cache_v1.json';
        if (is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $memCache = $decoded;
                }
            }
        }
        if (!$shutdownRegistered) {
            $shutdownRegistered = true;
            register_shutdown_function(static function () use (&$memCache, &$cacheFile, &$dirty): void {
                if ($dirty && is_string($cacheFile) && is_array($memCache)) {
                    @file_put_contents($cacheFile, json_encode($memCache, JSON_UNESCAPED_SLASHES), LOCK_EX);
                }
            });
        }
    }

    $candidates = [];
    if (!empty($img['file_path'])) {
        $candidates[] = (string) $img['file_path'];
    }
    if (!empty($img['thumb_path']) && ($img['thumb_path'] !== ($img['file_path'] ?? ''))) {
        $candidates[] = (string) $img['thumb_path'];
    }

    foreach ($candidates as $rel) {
        if (!defined('PUBLIC_ROOT')) {
            break;
        }
        $abs = PUBLIC_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($rel, '/'));
        if (!is_file($abs)) {
            continue;
        }
        $mtime = (int) (@filemtime($abs) ?: 0);
        $cacheKey = $rel . '|' . $mtime;
        if (isset($memCache[$cacheKey]) && is_array($memCache[$cacheKey])) {
            $cw = (int) ($memCache[$cacheKey]['w'] ?? 0);
            $ch = (int) ($memCache[$cacheKey]['h'] ?? 0);
            $co = normalize_orientation((string) ($memCache[$cacheKey]['o'] ?? ''));
            if ($cw > 0 && $ch > 0 && $co !== '') {
                return ['width' => $cw, 'height' => $ch, 'orientation' => $co];
            }
        }

        $info = @getimagesize($abs);
        if (is_array($info) && isset($info[0], $info[1]) && (int) $info[0] > 0 && (int) $info[1] > 0) {
            $cw = (int) $info[0];
            $ch = (int) $info[1];
            $co = classify_orientation($cw, $ch);
            $memCache[$cacheKey] = ['w' => $cw, 'h' => $ch, 'o' => $co];
            $dirty = true;
            return ['width' => $cw, 'height' => $ch, 'orientation' => $co];
        }
    }

    return ['width' => $w, 'height' => $h, 'orientation' => $ori];
}

function enrich_image_orientation(array $img): array
{
    $meta = image_dimensions_and_orientation($img);
    $img['width'] = $meta['width'];
    $img['height'] = $meta['height'];
    $img['orientation'] = $meta['orientation'];
    return $img;
}

function render_view(string $viewName, array $data = [], string $layout = 'main'): void
{
    extract($data, EXTR_SKIP);
    $viewFile = PHP_APP_ROOT . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Views'
        . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $viewName) . '.php';
    if (!is_file($viewFile)) {
        http_response_code(500);
        echo 'Không tìm thấy giao diện: ' . e($viewName);
        return;
    }

    ob_start();
    require $viewFile;
    $content = (string) ob_get_clean();

    if ($layout === 'none') {
        echo $content;
        return;
    }

    $layoutFile = PHP_APP_ROOT . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Views'
        . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . $layout . '.php';
    if (is_file($layoutFile)) {
        require $layoutFile;
    } else {
        echo $content;
    }
}
