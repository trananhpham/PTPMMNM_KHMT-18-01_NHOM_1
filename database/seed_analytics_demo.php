<?php

declare(strict_types=1);

/**
 * Nạp dữ liệu nhật ký tìm kiếm mẫu phân bổ theo 3 mốc thời gian (7 ngày / 30 ngày / 60 ngày)
 * để màn hình /admin/analytics hiển thị số liệu riêng biệt cho từng bộ lọc 7 ngày, 30 ngày và Tất cả.
 *
 * Chạy an toàn nhiều lần (idempotent theo ID cố định):
 *   php database/seed_analytics_demo.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'php-app' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Repositories\RepositoryFactory;

$repos = new RepositoryFactory();

// Kiểm tra các ID demo đã tồn tại để tránh nạp trùng
$existing = [];
try {
    foreach ($repos->searchLogs->recent(2000, 0) as $row) {
        if (!empty($row['id'])) {
            $existing[(string) $row['id']] = true;
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Không đọc được bảng/collection search_logs: {$e->getMessage()}\n");
    exit(1);
}

/**
 * Mỗi mẫu: [days_ago, hour, search_type, query_text, collection_slug, orientation, result_count, top_score, latency_ms]
 */
$entries = [
    // === 1) TRONG 7 NGÀY GẦN NHẤT (ngoài ngày hôm nay) ===
    [1, 9,  'text',  'phòng máy có bảng trắng',         'phong-may-tinh-va-lop-hoc', 'landscape', 6, 0.968, 42],
    [1, 10, 'text',  'giá sách thư viện',               'thu-vien-va-goc-hoc-tap',   '',          8, 0.961, 46],
    [1, 14, 'text',  'bàn gỗ có laptop và cốc cà phê',  'thu-vien-va-goc-hoc-tap',   'landscape', 5, 0.999, 54],
    [1, 16, 'image', '[Tìm bằng ảnh]',                  '',                          '',          6, 0.992, 78],
    [1, 19, 'text',  'xe hơi chạy trên đường phố',      '',                          'landscape', 9, 0.966, 45],
    [2, 8,  'text',  'bát phở bò',                      'am-thuc-viet-nam-va-do-uong', '',        5, 0.955, 49],
    [2, 11, 'text',  'phố cổ hội an có đèn lồng',       'thien-nhien-va-kien-truc-viet-nam', '',  6, 0.962, 52],
    [2, 15, 'text',  'chú cún dễ thương',               'dong-vat-va-thien-nhien-hoang-da', '',   7, 0.985, 44],
    [2, 20, 'text',  'máy bay trực thăng cứu hộ',       '',                          '',          0, 0.000, 38],
    [3, 9,  'text',  'hồ hoàn kiếm hà nội',             'thien-nhien-va-kien-truc-viet-nam', 'landscape', 5, 0.971, 47],
    [3, 13, 'text',  'phòng máy không có bảng trắng',   'phong-may-tinh-va-lop-hoc', '',          4, 0.912, 63],
    [3, 17, 'image', '[Tìm bằng ảnh]',                  'thu-vien-va-goc-hoc-tap',   '',          6, 0.981, 82],
    [4, 10, 'text',  'máy tính xách tay trên bàn gỗ',   '',                          'landscape', 7, 0.998, 51],
    [4, 15, 'text',  'kính hiển vi phòng thí nghiệm',   '',                          '',          4, 0.943, 55],
    [4, 21, 'text',  'xe tăng cổ bảo tàng',             '',                          '',          0, 0.000, 41],
    [5, 8,  'text',  'bánh mì việt nam',                'am-thuc-viet-nam-va-do-uong', '',        6, 0.958, 48],
    [5, 14, 'text',  'mèo ngủ trên ghế',                'dong-vat-va-thien-nhien-hoang-da', 'portrait', 5, 0.949, 43],
    [5, 18, 'text',  'phòng máy có bảng trắng',         '',                          '',          6, 0.968, 12],
    [6, 11, 'text',  'xe đạp trên đường phố',           '',                          'landscape', 8, 0.951, 46],
    [6, 16, 'image', '[Tìm bằng ảnh]',                  '',                          'portrait',  4, 0.974, 86],

    // === 2) TỪ NGÀY 8 ĐẾN NGÀY 29 TRƯỚC (nằm trong 30 ngày, NGOÀI 7 ngày) ===
    [8,  9,  'text',  'thư viện đại học nhiều giá sách', 'thu-vien-va-goc-hoc-tap',   'landscape', 9, 0.974, 58],
    [8,  15, 'text',  'cốc cà phê đen buổi sáng',        'am-thuc-viet-nam-va-do-uong', 'portrait', 6, 0.963, 52],
    [9,  10, 'text',  'cầu vàng đà nẵng bàn tay',        '',                          '',          0, 0.000, 44],
    [9,  14, 'text',  'chùa một cột hà nội',             'thien-nhien-va-kien-truc-viet-nam', '',  4, 0.941, 61],
    [10, 9,  'text',  'giảng đường sinh viên',           'phong-may-tinh-va-lop-hoc', 'landscape', 7, 0.935, 57],
    [10, 18, 'image', '[Tìm bằng ảnh]',                  '',                          '',          6, 0.988, 92],
    [11, 11, 'text',  'bún chả hà nội',                  'am-thuc-viet-nam-va-do-uong', '',        5, 0.944, 55],
    [12, 13, 'text',  'phố cổ hội an về đêm',            'thien-nhien-va-kien-truc-viet-nam', '',  6, 0.967, 51],
    [13, 8,  'text',  'đèn lồng nhiều màu sắc',          '',                          '',          7, 0.952, 49],
    [13, 19, 'text',  'ruộng bậc thang sapa mùa lúa',    '',                          '',          0, 0.000, 46],
    [14, 10, 'text',  'bàn học gọn gàng có sách',        'thu-vien-va-goc-hoc-tap',   '',          8, 0.959, 53],
    [15, 16, 'text',  'xe máy trên phố hà nội',          '',                          'landscape', 9, 0.948, 56],
    [16, 9,  'text',  'chim đậu trên cành cây',          'dong-vat-va-thien-nhien-hoang-da', '',   6, 0.961, 50],
    [17, 14, 'text',  'phòng máy có bảng trắng',         'phong-may-tinh-va-lop-hoc', '',          6, 0.968, 45],
    [18, 11, 'text',  'cầu vàng đà nẵng bàn tay',        '',                          '',          0, 0.000, 42],
    [19, 15, 'image', '[Tìm bằng ảnh]',                  'dong-vat-va-thien-nhien-hoang-da', '',   5, 0.979, 95],
    [20, 10, 'text',  'hội trường đại học sân khấu',     '',                          'landscape', 6, 0.947, 59],
    [21, 17, 'text',  'hoa sen nở trong hồ',             '',                          'square',    5, 0.953, 52],
    [22, 9,  'text',  'bàn gỗ có laptop và cốc cà phê',  '',                          '',          5, 0.999, 48],
    [23, 13, 'text',  'chợ nổi cái răng cần thơ',        '',                          '',          0, 0.000, 45],
    [24, 16, 'text',  'giá sách thư viện',               'thu-vien-va-goc-hoc-tap',   '',          8, 0.961, 47],
    [25, 11, 'text',  'cốc trà nóng trên bàn gỗ',        'am-thuc-viet-nam-va-do-uong', '',        5, 0.938, 54],
    [26, 14, 'text',  'xe buýt đô thị',                  '',                          'landscape', 6, 0.942, 51],
    [27, 18, 'text',  'hoàng hôn trên biển',             '',                          'landscape', 7, 0.965, 53],
    [28, 10, 'text',  'con mèo ngồi bên cửa sổ',         'dong-vat-va-thien-nhien-hoang-da', '',   6, 0.957, 49],

    // === 3) TRÊN 30 NGÀY TRƯỚC (chỉ xuất hiện trong "Tất cả") ===
    [32, 9,  'text',  'khuôn viên trường đại học',       '',                          'landscape', 8, 0.951, 68],
    [33, 14, 'text',  'bánh mì thịt nướng',              'am-thuc-viet-nam-va-do-uong', '',        5, 0.946, 64],
    [35, 10, 'text',  'tàu điện trên cao cát linh',      '',                          '',          0, 0.000, 52],
    [36, 16, 'text',  'phòng máy tính sinh viên',        'phong-may-tinh-va-lop-hoc', 'landscape', 9, 0.964, 62],
    [38, 11, 'image', '[Tìm bằng ảnh]',                  '',                          '',          6, 0.985, 108],
    [40, 15, 'text',  'nhà thờ cổ kiến trúc phương tây', '',                          'portrait',  4, 0.932, 71],
    [41, 9,  'text',  'sông hương huế hoàng hôn',        '',                          '',          5, 0.939, 66],
    [43, 13, 'text',  'bàn làm việc có đồng hồ và sổ',   '',                          '',          6, 0.948, 63],
    [45, 17, 'text',  'tàu điện trên cao cát linh',      '',                          '',          0, 0.000, 55],
    [47, 10, 'text',  'bát phở bò',                      'am-thuc-viet-nam-va-do-uong', '',        5, 0.955, 61],
    [49, 14, 'text',  'thuyền gỗ trên mặt hồ',           '',                          'landscape', 6, 0.958, 65],
    [51, 8,  'text',  'chó chạy ngoài công viên',        'dong-vat-va-thien-nhien-hoang-da', '',   7, 0.962, 60],
    [53, 15, 'image', '[Tìm bằng ảnh]',                  '',                          'landscape', 5, 0.976, 112],
    [55, 11, 'text',  'động phong nha thạch nhũ',        '',                          '',          0, 0.000, 58],
    [57, 16, 'text',  'thư viện sàn gỗ hai hàng sách',   'thu-vien-va-goc-hoc-tap',   '',          7, 0.972, 64],
    [59, 10, 'text',  'phòng máy có bảng trắng',         'phong-may-tinh-va-lop-hoc', '',          6, 0.968, 59],
];

$inserted = 0;
foreach ($entries as $idx => $e) {
    $id = sprintf('demo-log-%03d', $idx + 1);
    if (isset($existing[$id])) {
        continue;
    }
    [$daysAgo, $hour, $type, $q, $col, $ori, $cnt, $score, $lat] = $e;
    $ts = strtotime("-{$daysAgo} days");
    $minute = ($idx * 13) % 60;
    $createdAt = date('Y-m-d', $ts !== false ? $ts : time()) . sprintf(' %02d:%02d:00', $hour, $minute);

    $repos->searchLogs->record([
        'id' => $id,
        'query_text' => $q,
        'search_type' => $type,
        'collection_slug' => $col,
        'license_code' => '',
        'orientation' => $ori,
        'result_count' => $cnt,
        'top_score' => $score,
        'latency_ms' => $lat,
        'created_at' => $createdAt,
    ]);
    $inserted++;
}

echo "[OK] Đã nạp {$inserted} bản ghi nhật ký mẫu phân bổ 7 / 30 / 60 ngày (bỏ qua " . (count($entries) - $inserted) . " bản ghi đã có).\n";
