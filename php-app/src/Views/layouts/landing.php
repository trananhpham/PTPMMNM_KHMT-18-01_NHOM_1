<?php
$flashes = consume_flashes();
$isAdmin = is_admin();
$totalCount = (int) ($totalPublished ?? 0);
$navCollections = $collections ?? [];
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="only light">
  <title><?= e(($pageTitle ?? 'Kho ảnh AI') . ' — ' . \App\Config\AppConfig::appName()) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/landing.css?v=2">
</head>
<body class="fs-body">
  <a class="fs-skip-link" href="#main-content">Chuyển tới nội dung chính</a>

  <!-- Persistent SVG Fractal Noise Overlay (0.04 opacity) -->
  <svg class="fs-noise-overlay" aria-hidden="true" focusable="false">
    <filter id="fs-fractal-noise">
      <feTurbulence type="fractalNoise" baseFrequency="0.82" numOctaves="3" stitchTiles="stitch" />
    </filter>
    <rect width="100%" height="100%" filter="url(#fs-fractal-noise)" />
  </svg>

  <!-- Fixed Editorial Top Navigation -->
  <header class="fs-header" id="fs-header">
    <div class="fs-header-inner">
      <a class="fs-brand" href="/">
        <span class="fs-brand-hyphen" aria-hidden="true">—</span>
        <span>KHO ẢNH AI</span>
      </a>

      <nav class="fs-pill-nav" aria-label="Điều hướng chính">
        <a href="#hero-top" class="fs-nav-link is-current">Trang chủ</a>
        <a href="#featured-gallery" class="fs-nav-link">Nổi bật</a>
        <a href="#collections-showcase" class="fs-nav-link">Bộ sưu tập</a>
        <a href="#capabilities" class="fs-nav-link">Công nghệ AI</a>
        <a href="/embed/code" class="fs-nav-link">Nhúng API</a>
        <a href="<?= $isAdmin ? '/admin/images' : '/login' ?>" class="fs-nav-link">
          <?= $isAdmin ? 'Quản trị' : 'Đăng nhập' ?>
        </a>
      </nav>

      <a class="fs-vault-pill" href="/gallery" aria-label="Mở Kho ảnh tra cứu với <?= $totalCount ?> hình ảnh">
        <span class="fs-vault-pill-label">KHO ẢNH</span>
        <span class="fs-vault-pill-count"><?= $totalCount ?></span>
      </a>
    </div>
  </header>

  <main id="main-content" class="fs-main">
    <?php if (!empty($flashes)): ?>
      <div class="fs-flash-stack">
        <?php foreach ($flashes as $f): ?>
          <div class="fs-flash fs-flash-<?= e($f['type']) ?>" role="status" aria-live="polite">
            <?= e($f['message']) ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?= $content ?>
  </main>

  <!-- Editorial Forest Footer (12-column grid, 5rem top radius) -->
  <footer class="fs-footer" id="site-footer">
    <div class="fs-container">
      <div class="fs-footer-grid">
        <div class="fs-footer-left fs-reveal">
          <div class="fs-eyebrow fs-eyebrow-sage">TRA CỨU NGAY · SIGLIP MULTILINGUAL</div>
          <h2 class="fs-footer-headline">
            TÌM ẢNH BẰNG MÔ TẢ TIẾNG VIỆT TỰ NHIÊN
          </h2>
          <p class="fs-footer-desc">
            Nhập mô tả có dấu, không dấu hoặc mệnh đề phủ định để tìm trực tiếp trong kho ảnh chuẩn bản quyền Wikimedia TASL.
          </p>

          <form method="get" action="/gallery" class="fs-footer-form" role="search">
            <label for="footer-quick-q" class="fs-sr-only">Nhập mô tả ảnh cần tìm</label>
            <input
              id="footer-quick-q"
              type="text"
              name="q"
              class="fs-underline-input"
              placeholder="PHÒNG MÁY CÓ BẢNG TRẮNG..."
              autocomplete="off"
              required
            >
            <button type="submit" class="fs-underline-submit" aria-label="Tìm kiếm trong kho ảnh">
              TÌM KIẾM &rarr;
            </button>
          </form>
        </div>

        <div class="fs-footer-right fs-reveal">
          <div class="fs-footer-col">
            <div class="fs-footer-col-title">ĐIỀU HƯỚNG</div>
            <ul class="fs-footer-links">
              <li><a href="/">TRANG CHỦ GIỚI THIỆU</a></li>
              <li><a href="/gallery">KHO ẢNH &amp; TRA CỨU</a></li>
              <li><a href="/embed/code">NHÚNG THƯ VIỆN IFRAME</a></li>
              <li><a href="/api/public/search?q=ph%C3%B2ng+m%C3%A1y&amp;limit=5" target="_blank" rel="noopener noreferrer">PUBLIC JSON API</a></li>
              <li><a href="/health" target="_blank" rel="noopener noreferrer">TRẠNG THÁI HỆ THỐNG</a></li>
            </ul>
          </div>

          <div class="fs-footer-col">
            <div class="fs-footer-col-title">QUẢN TRỊ &amp; CHỦ ĐỀ</div>
            <ul class="fs-footer-links">
              <li><a href="<?= $isAdmin ? '/admin/images' : '/login' ?>"><?= $isAdmin ? 'BẢNG QUẢN TRỊ ẢNH' : 'ĐĂNG NHẬP QUẢN TRỊ' ?></a></li>
              <?php if ($isAdmin): ?>
                <li><a href="/admin/images/upload">TẢI ẢNH MỚI</a></li>
                <li><a href="/admin/images/bulk-import">NHẬP HÀNG LOẠT ZIP/CSV</a></li>
                <li><a href="/admin/eval">RÀ SOÁT ĐÁNH GIÁ EVAL</a></li>
              <?php endif; ?>
              <?php foreach (array_slice($navCollections, 0, 4) as $fc): ?>
                <li>
                  <a href="/gallery?collection=<?= e(urlencode((string) $fc['slug'])) ?>">
                    <?= e(mb_strtoupper((string) $fc['name'], 'UTF-8')) ?>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>

      <div class="fs-footer-bottom">
        <div class="fs-footer-copy">
          &copy; 2026 NHÓM 1 · KHMT 18-01 · FIT4111 ĐỀ TÀI 21 — KHO ẢNH TRA CỨU BẰNG MÔ TẢ TIẾNG VIỆT
        </div>
        <div class="fs-footer-legal">
          <a href="https://creativecommons.org/licenses/" target="_blank" rel="noopener noreferrer">WIKIMEDIA TASL</a>
          <a href="https://huggingface.co/google/siglip-base-patch16-256-multilingual" target="_blank" rel="noopener noreferrer">SIGLIP APACHE-2.0</a>
          <a href="/embed/code">MIT OPEN SOURCE</a>
        </div>
      </div>
    </div>
  </footer>

  <script src="/assets/app.js?v=2"></script>
</body>
</html>
