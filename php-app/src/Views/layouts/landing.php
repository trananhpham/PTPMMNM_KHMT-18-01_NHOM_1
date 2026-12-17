<?php
$flashes = consume_flashes();
$isAdmin = is_admin();
$totalCount = (int) ($totalPublished ?? 0);
$navCollections = $collections ?? [];
?>
<!doctype html>
<html lang="vi" class="scroll-smooth">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="only light">
  <title><?= e(($pageTitle ?? 'Kho ảnh AI') . ' — ' . \App\Config\AppConfig::appName()) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      corePlugins: {
        preflight: false
      },
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Inter"', '-apple-system', 'BlinkMacSystemFont', '"SF Pro Text"', '"Plus Jakarta Sans"', '"Helvetica Neue"', 'Arial', 'sans-serif'],
            display: ['"Plus Jakarta Sans"', '-apple-system', 'BlinkMacSystemFont', '"SF Pro Display"', '"Inter"', '"Helvetica Neue"', 'Arial', 'sans-serif'],
            mono: ['"JetBrains Mono"', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'Consolas', 'monospace']
          },
          colors: {
            appleBg: '#F5F5F7',
            appleInk: '#1D1D1F',
            appleMuted: '#5F6368',
            appleSubtle: '#86868B',
            appleBlue: '#0071E3',
            appleBlueHover: '#0077ED',
            appleGreen: '#34C759'
          }
        }
      }
    };
  </script>
  <link rel="stylesheet" href="/assets/landing.css?v=15">
  <link rel="stylesheet" href="/assets/arch-showcase.css?v=3">
  <link rel="stylesheet" href="/assets/folder-albums.css?v=7">
  <link rel="stylesheet" href="/assets/editorial-footer.css?v=2">
</head>
<body class="fs-body bg-[#F5F5F7] text-[#1D1D1F] font-sans antialiased selection:bg-[#0071E3]/15 selection:text-[#1D1D1F]">
  <a class="fs-skip-link" href="#main-content">Chuyển tới nội dung chính</a>

  <!-- Big Tech Production Floating Glassmorphism Navbar (Centered Frosted Capsule, Zero Brand/CTA Clutter) -->
  <header class="pointer-events-none fixed inset-x-0 top-4 z-50 flex flex-col items-center px-4 sm:top-5" id="yohaku-header">
    <!-- Desktop & Tablet Centered Liquid Glass Capsule -->
    <nav
      id="glass-nav-bar"
      class="glass-nav-pill pointer-events-auto relative hidden sm:inline-flex items-center p-1.5 rounded-full"
      aria-label="Điều hướng chính"
    >
      <span id="glass-nav-indicator" class="glass-nav-indicator" aria-hidden="true"></span>
      <a href="/gallery" class="glass-nav-link">Kho ảnh</a>
      <a href="#featured-gallery" class="glass-nav-link">Nổi bật</a>
      <a href="#collections-showcase" class="glass-nav-link">Bộ sưu tập</a>
      <a href="/embed/code" class="glass-nav-link">Nhúng API</a>
      <a href="<?= $isAdmin ? '/admin/images' : '/login' ?>" class="glass-nav-link">
        <?= $isAdmin ? 'Quản trị' : 'Đăng nhập' ?>
      </a>
    </nav>

    <!-- Mobile (< 640px) Compact Centered Liquid Glass Capsule + Toggle -->
    <div class="glass-nav-pill pointer-events-auto inline-flex items-center gap-1 p-1.5 rounded-full sm:hidden">
      <a href="/gallery" class="glass-nav-link px-3 py-1.5 text-[12.5px]">Kho ảnh</a>
      <a href="#featured-gallery" class="glass-nav-link px-3 py-1.5 text-[12.5px]">Nổi bật</a>
      <a href="/embed/code" class="glass-nav-link px-3 py-1.5 text-[12.5px]">API</a>
      <button
        type="button"
        id="yohaku-mobile-btn"
        class="inline-flex h-8 w-8 appearance-none cursor-pointer items-center justify-center rounded-full border-0 bg-black/[0.06] text-[#1D1D1F] transition-colors hover:bg-black/[0.10]"
        aria-expanded="false"
        aria-controls="yohaku-mobile-nav"
        aria-label="Mở menu điều hướng"
      >
        <svg width="15" height="15" viewBox="0 0 20 20" fill="none" aria-hidden="true">
          <path d="M3.5 6.5h13M3.5 10h13M3.5 13.5h13" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
        </svg>
      </button>
    </div>

    <!-- Mobile Frosted Glass Dropdown Sheet (< 640px) -->
    <nav
      id="yohaku-mobile-nav"
      hidden
      class="glass-nav-sheet pointer-events-auto mt-2.5 w-full max-w-[300px] rounded-3xl px-4 py-3 sm:hidden"
      aria-label="Điều hướng di động"
    >
      <div class="flex flex-col gap-1 text-[14px] font-medium tracking-[-0.01em] text-[#1D1D1F]">
        <a href="/gallery" class="rounded-2xl px-3.5 py-2.5 no-underline transition-colors hover:bg-black/[0.05]">Kho ảnh &amp; Tra cứu</a>
        <a href="#featured-gallery" class="rounded-2xl px-3.5 py-2.5 no-underline transition-colors hover:bg-black/[0.05]">Ảnh nổi bật</a>
        <a href="#collections-showcase" class="rounded-2xl px-3.5 py-2.5 no-underline transition-colors hover:bg-black/[0.05]">Bộ sưu tập (<?= count($navCollections) ?>)</a>
        <a href="/embed/code" class="rounded-2xl px-3.5 py-2.5 no-underline transition-colors hover:bg-black/[0.05]">Nhúng thư viện &amp; API</a>
        <a href="<?= $isAdmin ? '/admin/images' : '/login' ?>" class="rounded-2xl px-3.5 py-2.5 no-underline transition-colors hover:bg-black/[0.05]">
          <?= $isAdmin ? 'Bảng quản trị' : 'Đăng nhập quản trị' ?>
        </a>
      </div>
    </nav>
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

  <!-- Swiss Editorial Collage Footer (Faithful to Reference Art Direction + Full Real Project Content) -->
  <footer class="ed-footer" id="site-footer">
    <!-- Upper Collage Stage: Muted Label + 5 Floating Photos Overlapping Monumental Wordmark -->
    <div class="ed-collage-stage">
      <div class="ed-top-label">
        KHO ẢNH<br>MÃ NGUỒN MỞ
      </div>

      <!-- 5 Curated Real Photos Overlapping the Giant Black Wordmark -->
      <a href="/gallery?q=c%C3%A0+ph%C3%AA" class="ed-photo-card ed-p1" aria-label="Khám phá ảnh góc học tập & cà phê">
        <img src="/assets/hero-art/card-06.jpg?v=2" alt="Góc học tập quán cà phê" loading="lazy" decoding="async">
      </a>

      <a href="/gallery?q=v%E1%BB%8Bnh+h%E1%BA%A1+long" class="ed-photo-card ed-p2" aria-label="Khám phá ảnh Vịnh Hạ Long">
        <img src="/assets/hero-art/card-02.jpg?v=2" alt="Vịnh Hạ Long núi đá và thuyền" loading="lazy" decoding="async">
      </a>

      <a href="/gallery?q=phong+nha+hang+%C4%91%E1%BB%99ng" class="ed-photo-card ed-p3" aria-label="Khám phá ảnh hang động thiên nhiên">
        <img src="/assets/hero-art/card-04.jpg?v=2" alt="Hang động Phong Nha ánh nắng" loading="lazy" decoding="async">
      </a>

      <div class="ed-micro-spec" aria-hidden="true">
        SIGLIP<br>
        MULTILINGUAL<br>
        MYSQL 8<br>
        TASL OPEN
      </div>

      <a href="/gallery?q=c%E1%BB%ADa+s%E1%BB%95+%C3%A1nh+n%E1%BA%AFng" class="ed-photo-card ed-p4" aria-label="Khám phá ảnh đời sống Việt Nam">
        <img src="/assets/hero-art/card-08.jpg?v=2" alt="Cửa sổ ánh nắng chiều" loading="lazy" decoding="async">
      </a>

      <a href="/gallery?q=c%C3%B4ng+vi%C3%AAn+c%C3%A2y+xanh" class="ed-photo-card ed-p5" aria-label="Khám phá ảnh công viên cây xanh">
        <img src="/assets/hero-art/card-10.jpg?v=2" alt="Lối đi công viên nắng chiều" loading="lazy" decoding="async">
      </a>

      <!-- Monumental Full-Width Jet-Black Wordmark Behind the Photos -->
      <div class="ed-giant-wordmark" aria-hidden="true">khoanh(vi)</div>
    </div>

    <!-- Lower Swiss Editorial Body: Description + Quick Search + Real Project Navigation -->
    <div class="ed-footer-body">
      <div class="ed-brand-col">
        <p class="ed-brand-copy">
          Tra cứu <?= number_format($totalCount) ?>+ ảnh thực tế bằng mô tả tiếng Việt tự nhiên (có dấu, không dấu hoặc mệnh đề phủ định), luôn bảo toàn đầy đủ tác giả, nguồn gốc và giấy phép mở chuẩn Wikimedia TASL.
        </p>

        <form method="get" action="/gallery" class="ed-quick-form" role="search">
          <label for="footer-quick-q" class="fs-sr-only">Nhập mô tả ảnh cần tìm</label>
          <input
            id="footer-quick-q"
            type="text"
            name="q"
            class="ed-quick-input"
            placeholder="Thử tìm: phòng máy có bảng trắng..."
            autocomplete="off"
            required
          >
          <button type="submit" class="ed-quick-submit" aria-label="Tìm kiếm trong kho ảnh">
            Tìm kiếm &rarr;
          </button>
        </form>
      </div>

      <div>
        <div class="ed-nav-col-title">Điều hướng</div>
        <ul class="ed-nav-links">
          <li><a href="/">Trang chủ giới thiệu</a></li>
          <li><a href="/gallery">Kho ảnh &amp; Tra cứu</a></li>
          <li><a href="/embed/code">Nhúng thư viện Iframe</a></li>
          <li><a href="/api/public/search?q=ph%C3%B2ng+m%C3%A1y&amp;limit=5" target="_blank" rel="noopener noreferrer">Public JSON API</a></li>
          <li><a href="/health" target="_blank" rel="noopener noreferrer">Trạng thái hệ thống</a></li>
        </ul>
      </div>

      <div>
        <div class="ed-nav-col-title">Quản trị &amp; Chủ đề</div>
        <ul class="ed-nav-links">
          <li><a href="<?= $isAdmin ? '/admin/images' : '/login' ?>"><?= $isAdmin ? 'Bảng quản trị ảnh' : 'Đăng nhập quản trị' ?></a></li>
          <?php if ($isAdmin): ?>
            <li><a href="/admin/images/upload">Tải ảnh mới</a></li>
            <li><a href="/admin/images/bulk-import">Nhập hàng loạt ZIP/CSV</a></li>
            <li><a href="/admin/eval">Rà soát đánh giá Eval</a></li>
          <?php endif; ?>
          <?php foreach (array_slice($navCollections, 0, 4) as $fc): ?>
            <li>
              <a href="/gallery?collection=<?= e(urlencode((string) $fc['slug'])) ?>">
                <?= e((string) $fc['name']) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>

    <!-- Clean Hairline Copyright & Open-Source Attribution Bar -->
    <div class="ed-footer-bottom">
      <div class="ed-footer-copy">
        &copy; 2026 NHÓM 1 · KHMT 18-01 · FIT4111 ĐỀ TÀI 21 — KHO ẢNH TRA CỨU BẰNG MÔ TẢ TIẾNG VIỆT
      </div>
      <div class="ed-footer-legal">
        <a href="https://creativecommons.org/licenses/" target="_blank" rel="noopener noreferrer">Wikimedia TASL</a>
        <a href="https://huggingface.co/google/siglip-base-patch16-256-multilingual" target="_blank" rel="noopener noreferrer">SigLIP Apache-2.0</a>
        <a href="/embed/code">MIT Open Source</a>
      </div>
    </div>
  </footer>

  <script src="/assets/landing-ui.js?v=1" defer></script>
  <script src="/assets/hero-carousel.js?v=14" defer></script>
  <script src="/assets/neural-vault.js?v=11" defer></script>
  <script src="/assets/folder-albums.js?v=7" defer></script>
</body>
</html>
