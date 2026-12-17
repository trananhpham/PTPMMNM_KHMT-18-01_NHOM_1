<?php
$heroList = $heroImages ?? [];
$featuredList = $featuredImages ?? [];
$colList = $collections ?? [];

/**
 * Helper tách từng ký tự UTF-8 để tạo hiệu ứng stagger 0.05s/ký tự cho chữ Anton khổng lồ.
 */
$renderStaggeredWord = static function (string $word, int $startIndex = 0): string {
    $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $html = '';
    foreach ($chars as $i => $ch) {
        $delay = number_format(($startIndex + $i) * 0.05, 2, '.', '');
        if ($ch === ' ') {
            $html .= '<span class="fs-letter fs-letter-space" aria-hidden="true">&nbsp;</span>';
        } else {
            $html .= '<span class="fs-letter" style="--letter-delay: ' . $delay . 's">' . e($ch) . '</span>';
        }
    }
    return $html;
};
?>

<!-- ======================================================================
     SECTION 1: HERO (100vh, Sage #ccd5ae + Living Organic Atmosphere)
     ====================================================================== -->
<section class="fs-hero" id="hero-top" aria-labelledby="fs-hero-heading">
  <!-- Living Organic Background Atmosphere (soft drifting botanical glows + flowing wave ribbons) -->
  <div class="fs-hero-ambient" aria-hidden="true">
    <span class="fs-ambient-orb fs-ambient-orb-1"></span>
    <span class="fs-ambient-orb fs-ambient-orb-2"></span>
    <span class="fs-ambient-orb fs-ambient-orb-3"></span>

    <div class="fs-hero-waves">
      <svg class="fs-wave-layer fs-wave-1" viewBox="0 0 2880 260" preserveAspectRatio="none" fill="none">
        <defs>
          <linearGradient id="fsWaveGrad1" x1="0%" y1="0%" x2="100%" y2="0%">
            <stop offset="0%" stop-color="#01472e" stop-opacity="0.18" />
            <stop offset="25%" stop-color="#01472e" stop-opacity="0.58" />
            <stop offset="50%" stop-color="#01472e" stop-opacity="0.18" />
            <stop offset="75%" stop-color="#01472e" stop-opacity="0.58" />
            <stop offset="100%" stop-color="#01472e" stop-opacity="0.18" />
          </linearGradient>
        </defs>
        <path d="M0,130 C240,46 480,214 720,130 C960,46 1200,214 1440,130 C1680,46 1920,214 2160,130 C2400,46 2640,214 2880,130" stroke="url(#fsWaveGrad1)" stroke-width="2.6" stroke-linecap="round" />
      </svg>

      <svg class="fs-wave-layer fs-wave-2" viewBox="0 0 2880 260" preserveAspectRatio="none" fill="none">
        <defs>
          <linearGradient id="fsWaveGrad2" x1="0%" y1="0%" x2="100%" y2="0%">
            <stop offset="0%" stop-color="#fefae0" stop-opacity="0.25" />
            <stop offset="25%" stop-color="#fefae0" stop-opacity="0.92" />
            <stop offset="50%" stop-color="#fefae0" stop-opacity="0.25" />
            <stop offset="75%" stop-color="#fefae0" stop-opacity="0.92" />
            <stop offset="100%" stop-color="#fefae0" stop-opacity="0.25" />
          </linearGradient>
        </defs>
        <path d="M0,145 C240,222 480,68 720,145 C960,222 1200,68 1440,145 C1680,222 1920,68 2160,145 C2400,222 2640,68 2880,145" stroke="url(#fsWaveGrad2)" stroke-width="3.2" stroke-linecap="round" />
      </svg>

      <svg class="fs-wave-layer fs-wave-3" viewBox="0 0 2880 260" preserveAspectRatio="none" fill="none">
        <path d="M0,115 C180,58 360,172 540,115 C720,58 900,172 1080,115 C1260,58 1440,172 1620,115 C1800,58 1980,172 2160,115 C2340,58 2520,172 2700,115 C2760,96 2820,96 2880,115" stroke="#01472e" stroke-opacity="0.26" stroke-width="1.6" stroke-dasharray="10 12" stroke-linecap="round" />
      </svg>

      <svg class="fs-wave-layer fs-wave-4" viewBox="0 0 2880 260" preserveAspectRatio="none" fill="none">
        <defs>
          <linearGradient id="fsWaveFill" x1="0%" y1="0%" x2="0%" y2="100%">
            <stop offset="0%" stop-color="#fefae0" stop-opacity="0.34" />
            <stop offset="100%" stop-color="#01472e" stop-opacity="0.0" />
          </linearGradient>
        </defs>
        <path d="M0,152 C360,72 720,218 1080,136 C1260,95 1350,152 1440,152 C1800,72 2160,218 2520,136 C2700,95 2790,152 2880,152 L2880,260 L0,260 Z" fill="url(#fsWaveFill)" />
        <path d="M0,152 C360,72 720,218 1080,136 C1260,95 1350,152 1440,152 C1800,72 2160,218 2520,136 C2700,95 2790,152 2880,152" stroke="#01472e" stroke-opacity="0.32" stroke-width="1.8" stroke-linecap="round" />
      </svg>
    </div>
  </div>

  <div class="fs-hero-stage">
    <!-- 4 Balanced Floating Organic Cards (2 left, 2 right) with 3rem corners, float + scroll & mouse parallax -->
    <?php
      $floatConfigs = [
        ['slot' => 'slot-1', 'speed' => '0.05',  'dir' => '-1', 'depth' => '18',  'delay' => '0s'],
        ['slot' => 'slot-2', 'speed' => '0.06',  'dir' => '1',  'depth' => '-22', 'delay' => '-2.1s'],
        ['slot' => 'slot-3', 'speed' => '0.045', 'dir' => '1',  'depth' => '14',  'delay' => '-3.8s'],
        ['slot' => 'slot-4', 'speed' => '0.055', 'dir' => '-1', 'depth' => '-16', 'delay' => '-5.2s'],
      ];
    ?>
    <div class="fs-hero-floats" aria-label="Ảnh tiêu biểu trong kho">
      <?php foreach (array_slice($heroList, 0, 4) as $idx => $img): ?>
        <?php
          $cfg = $floatConfigs[$idx] ?? $floatConfigs[0];
          $hThumb = absolute_url((string) $img['thumb_path']);
          $hDetail = '/image/' . urlencode((string) $img['id']);
          $hLic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
        ?>
        <div
          class="fs-float-parallax fs-float-<?= e($cfg['slot']) ?>"
          data-parallax-speed="<?= e($cfg['speed']) ?>"
          data-parallax-dir="<?= e($cfg['dir']) ?>"
          data-mouse-depth="<?= e($cfg['depth']) ?>"
        >
          <a
            href="<?= e($hDetail) ?>"
            class="fs-float-card"
            style="--float-delay: <?= e($cfg['delay']) ?>"
            title="<?= e((string) $img['title']) ?> — Xem chi tiết &amp; ghi công"
          >
            <img src="<?= e($hThumb) ?>" alt="<?= e((string) $img['title']) ?>" loading="eager">
            <span class="fs-float-tag"><?= e($hLic['code']) ?></span>
            <span class="fs-float-caption"><?= e((string) $img['title']) ?></span>
          </a>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Centerpiece: Massive Anton Staggered Display Typography -->
    <div class="fs-hero-center">
      <h1 id="fs-hero-heading" class="fs-hero-display" aria-label="Kho Ảnh AI">
        <span class="fs-display-line"><?= $renderStaggeredWord('KHO ẢNH', 0) ?></span>
      </h1>

      <div class="fs-hero-subtitle">
        TRA CỨU HÌNH ẢNH THÔNG MINH BẰNG MÔ TẢ TIẾNG VIỆT &amp; CHUẨN BẢN QUYỀN TASL
      </div>

      <!-- Functional Vietnamese Search Bar (preserves live visual preview + autocomplete) -->
      <form method="get" action="/gallery" class="fs-hero-search" role="search">
        <label for="hero-q" class="fs-sr-only">Nhập mô tả tiếng Việt để tìm ảnh</label>
        <div class="search-suggest-wrap fs-suggest-wrap">
          <input
            id="hero-q"
            type="text"
            name="q"
            class="fs-hero-input"
            placeholder="Thử nhập: xe, phở, phòng máy có bảng trắng, vịnh hạ long..."
            autocomplete="off"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="false"
            aria-controls="hero-suggest-list"
            data-suggest-list="hero-suggest-list"
            data-suggest-submit="1"
          >
          <div id="hero-suggest-list" class="search-suggest-list fs-suggest-list" role="listbox" hidden></div>
        </div>
        <button type="submit" class="fs-hero-submit">TÌM ẢNH</button>
      </form>

      <div class="fs-hero-chips" aria-label="Truy vấn mẫu">
        <span class="fs-chip-caption">GỢI Ý NHANH:</span>
        <a href="/gallery?q=ph%C3%B2ng+m%C3%A1y+c%C3%B3+b%E1%BA%A3ng+tr%E1%BA%AFng" class="fs-quick-chip">PHÒNG MÁY CÓ BẢNG TRẮNG</a>
        <a href="/gallery?q=xe" class="fs-quick-chip">XE CỘ &amp; GIAO THÔNG</a>
        <a href="/gallery?q=ph%E1%BB%9F" class="fs-quick-chip">PHỞ VIỆT NAM</a>
        <a href="/gallery?q=v%E1%BB%8Bnh+h%E1%BA%A1+long" class="fs-quick-chip">VỊNH HẠ LONG</a>
      </div>

      <a href="#featured-gallery" class="fs-scroll-cue" aria-label="Cuộn xuống xem ảnh nổi bật">
        <span>KHÁM PHÁ ẢNH NỔI BẬT</span>
        <span class="fs-scroll-arrow" aria-hidden="true">&darr;</span>
      </a>
    </div>

    <!-- Bottom Dual-Column Editorial Metadata & Origin Labels -->
    <div class="fs-hero-bottom">
      <div class="fs-hero-col">
        <div class="fs-meta-label">TỔNG QUAN HỆ THỐNG</div>
        <p class="fs-hero-copy">
          Kho lưu trữ ảnh mở tích hợp mô hình thị giác đa ngôn ngữ <strong>SigLIP 768 chiều</strong> và thuật toán hội mờ <strong>Gödel t-norm</strong>. Hỗ trợ truy vấn 1 &amp; 2 thuộc tính, tiếng Việt không dấu, mệnh đề phủ định và tự động tìm ảnh tương đồng thị giác.
        </p>
      </div>
      <div class="fs-hero-col fs-hero-col-right">
        <div class="fs-meta-label">NGUỒN GỐC &amp; CHUẨN MỞ</div>
        <div class="fs-origin-grid">
          <div>
            <span class="fs-origin-k">ĐƠN VỊ</span>
            <span class="fs-origin-v">NHÓM 1 · KHMT 18-01</span>
          </div>
          <div>
            <span class="fs-origin-k">BẢN QUYỀN</span>
            <span class="fs-origin-v">100% WIKIMEDIA TASL</span>
          </div>
          <div>
            <span class="fs-origin-k">CHỈ MỤC</span>
            <span class="fs-origin-v"><?= (int) $totalPublished ?> ẢNH · <?= (int) $totalCollections ?> CHỦ ĐỀ</span>
          </div>
          <div>
            <span class="fs-origin-k">ĐỘ CHÍNH XÁC</span>
            <span class="fs-origin-v">MRR 1.000 · TOP-1 10/10</span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Live Editorial Kinetic Ticker Strip at Hero Base -->
  <div class="fs-hero-ticker" aria-hidden="true">
    <div class="fs-hero-ticker-track">
      <div class="fs-hero-ticker-group">
        <span>&#10022; <?= (int) $totalPublished ?>+ ẢNH THẬT WIKIMEDIA COMMONS</span>
        <span>&#10022; <?= (int) $totalCollections ?> BỘ SƯU TẬP ĐA CHỦ ĐỀ</span>
        <span>&#10022; SIGLIP MULTILINGUAL 768 CHIỀU</span>
        <span>&#10022; HỖ TRỢ TIẾNG VIỆT KHÔNG DẤU &amp; PHỦ ĐỊNH</span>
        <span>&#10022; GHI CÔNG CHUẨN TASL 1 CHẠM</span>
        <span>&#10022; TÌM ẢNH TƯƠNG TỰ THỊ GIÁC</span>
      </div>
      <div class="fs-hero-ticker-group">
        <span>&#10022; <?= (int) $totalPublished ?>+ ẢNH THẬT WIKIMEDIA COMMONS</span>
        <span>&#10022; <?= (int) $totalCollections ?> BỘ SƯU TẬP ĐA CHỦ ĐỀ</span>
        <span>&#10022; SIGLIP MULTILINGUAL 768 CHIỀU</span>
        <span>&#10022; HỖ TRỢ TIẾNG VIỆT KHÔNG DẤU &amp; PHỦ ĐỊNH</span>
        <span>&#10022; GHI CÔNG CHUẨN TASL 1 CHẠM</span>
        <span>&#10022; TÌM ẢNH TƯƠNG TỰ THỊ GIÁC</span>
      </div>
    </div>
  </div>
</section>

<!-- ======================================================================
     SECTION 2: FEATURED GALLERY MARQUEE (Olive #e9edc9, 5rem rounded top)
     ====================================================================== -->
<section class="fs-section fs-section-olive" id="featured-gallery" aria-labelledby="featured-heading">
  <div class="fs-container">
    <div class="fs-section-header fs-section-header-compact fs-reveal">
      <div class="fs-section-title-wrap">
        <div class="fs-eyebrow">TUYỂN CHỌN TỪ KHO ẢNH THẬT</div>
        <h2 id="featured-heading" class="fs-section-display fs-section-display-featured">ẢNH NỔI BẬT</h2>
      </div>
      <div class="fs-featured-controls">
        <button
          type="button"
          class="fs-marquee-toggle"
          id="fs-marquee-toggle"
          aria-pressed="false"
          aria-label="Tạm dừng hoặc tiếp tục dải ảnh chạy ngang"
        >
          TẠM DỪNG
        </button>
        <a href="/gallery" class="fs-circle-cta fs-circle-cta-sm" aria-label="Khám phá toàn bộ <?= (int) $totalPublished ?> ảnh trong kho">
          <span class="fs-circle-cta-num"><?= (int) $totalPublished ?>+</span>
          <span class="fs-circle-cta-text">XEM KHO ẢNH &rarr;</span>
        </a>
      </div>
    </div>
  </div>

  <?php
    $renderFeaturedCard = static function (array $img, array $colById, bool $isClone = false): string {
        $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
        $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
        $origUrl = absolute_url((string) $img['file_path']);
        $thumbUrl = absolute_url((string) $img['thumb_path']);
        $detailUrl = '/image/' . urlencode((string) $img['id']);
        $tabAttr = $isClone ? ' tabindex="-1"' : '';
        $colBadge = $col !== null
            ? '<span class="fs-pill-badge fs-pill-badge-cream">' . e((string) $col['name']) . '</span>'
            : '';

        return
            '<article class="fs-product-card fs-marquee-card"' . ($isClone ? ' aria-hidden="true"' : '') . '>' .
              '<div class="fs-card-media">' .
                '<img src="' . e($thumbUrl) . '" alt="' . ($isClone ? '' : e((string) $img['title'])) . '" loading="eager">' .
                '<div class="fs-card-top-badges">' .
                  '<span class="fs-pill-badge">' . e($lic['code']) . '</span>' .
                  $colBadge .
                '</div>' .
                '<div class="fs-blur-overlay">' .
                  '<a href="' . e($detailUrl) . '" class="fs-blur-btn"' . $tabAttr . '>XEM CHI TIẾT</a>' .
                '</div>' .
              '</div>' .
              '<div class="fs-card-info">' .
                '<h3 class="fs-card-title"><a href="' . e($detailUrl) . '"' . $tabAttr . '>' . e((string) $img['title']) . '</a></h3>' .
                '<div class="fs-card-tasl">' .
                  '<span class="fs-card-author"><strong>TÁC GIẢ:</strong> ' . e((string) $img['author_name']) . '</span>' .
                  '<a href="' . e($origUrl) . '" target="_blank" rel="noopener noreferrer" class="fs-card-orig-link"' . $tabAttr . '>ẢNH GỐC &nearr;</a>' .
                '</div>' .
              '</div>' .
            '</article>';
    };
  ?>

  <div class="fs-marquee-viewport fs-reveal" id="fs-featured-marquee" aria-label="Dải ảnh nổi bật chuyển động ngang">
    <div class="fs-marquee-track">
      <div class="fs-marquee-group">
        <?php foreach ($featuredList as $img): ?>
          <?= $renderFeaturedCard($img, $colById, false) ?>
        <?php endforeach; ?>
      </div>
      <div class="fs-marquee-group" aria-hidden="true">
        <?php foreach ($featuredList as $img): ?>
          <?= $renderFeaturedCard($img, $colById, true) ?>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- ======================================================================
     SECTION 3: COLLECTIONS & AI CAPABILITIES (Cream #fefae0, 5rem rounded top)
     ====================================================================== -->
<section class="fs-section fs-section-cream" id="collections-showcase" aria-labelledby="collections-heading">
  <div class="fs-container">
    <!-- Live Metrics Band -->
    <div class="fs-stats-strip fs-reveal" aria-label="Thống kê kho ảnh">
      <div class="fs-stat-pill">
        <span class="fs-stat-num"><?= (int) $totalPublished ?>+</span>
        <span class="fs-stat-label">ẢNH THẬT LẬP CHỈ MỤC SIGLIP 768D</span>
      </div>
      <div class="fs-stat-pill">
        <span class="fs-stat-num"><?= (int) $totalCollections ?></span>
        <span class="fs-stat-label">BỘ SƯU TẬP CHỦ ĐỀ HỌC THUẬT</span>
      </div>
      <div class="fs-stat-pill">
        <span class="fs-stat-num">100%</span>
        <span class="fs-stat-label">MINH BẠCH GHI CÔNG CHUẨN TASL</span>
      </div>
      <div class="fs-stat-pill">
        <span class="fs-stat-num">1.000</span>
        <span class="fs-stat-label">MRR BENCHMARK 1 &amp; 2 THUỘC TÍNH</span>
      </div>
    </div>

    <!-- Collections Heading -->
    <?php if (!empty($colList)): ?>
      <div class="fs-section-header fs-reveal">
        <div class="fs-section-title-wrap">
          <div class="fs-eyebrow">DUYỆT THEO CHỦ ĐỀ</div>
          <h2 id="collections-heading" class="fs-section-display">BỘ SƯU TẬP</h2>
        </div>
        <a href="/gallery" class="fs-outline-pill-cta">MỞ BỘ LỌC ĐẦY ĐỦ &rarr;</a>
      </div>

      <div class="fs-collection-grid">
        <?php foreach ($colList as $c): ?>
          <?php
            $cid = (string) $c['id'];
            $cnt = (int) ($countByCol[$cid] ?? 0);
            $cover = $coverByCol[$cid] ?? null;
            $coverUrl = $cover !== null ? absolute_url((string) $cover['thumb_path']) : '';
            $colUrl = '/gallery?collection=' . urlencode((string) $c['slug']);
          ?>
          <a href="<?= e($colUrl) ?>" class="fs-collection-card fs-reveal">
            <div class="fs-collection-media">
              <?php if ($coverUrl !== ''): ?>
                <img src="<?= e($coverUrl) ?>" alt="<?= e((string) $c['name']) ?>" loading="lazy">
              <?php endif; ?>
              <span class="fs-collection-badge"><?= $cnt ?> ẢNH</span>
              <div class="fs-blur-overlay">
                <span class="fs-blur-btn">KHÁM PHÁ</span>
              </div>
            </div>
            <div class="fs-collection-body">
              <h3><?= e((string) $c['name']) ?></h3>
              <?php if (!empty($c['description'])): ?>
                <p><?= e((string) $c['description']) ?></p>
              <?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <!-- AI Capabilities Block -->
    <div class="fs-capabilities-block" id="capabilities" aria-labelledby="capabilities-heading">
      <div class="fs-section-header fs-reveal">
        <div class="fs-section-title-wrap">
          <div class="fs-eyebrow">KIẾN TRÚC LÕI MÃ NGUỒN MỞ</div>
          <h2 id="capabilities-heading" class="fs-section-display fs-section-display-md">CÔNG NGHỆ AI</h2>
        </div>
        <a href="<?= is_admin() ? '/admin/images' : '/login' ?>" class="fs-outline-pill-cta">
          <?= is_admin() ? 'MỞ BẢNG QUẢN TRỊ →' : 'ĐĂNG NHẬP QUẢN TRỊ →' ?>
        </a>
      </div>

      <div class="fs-feature-grid">
        <article class="fs-feature-card fs-reveal">
          <div class="fs-feature-num">01</div>
          <h3>TÌM KIẾM TIẾNG VIỆT TỰ NHIÊN</h3>
          <p>
            Kết hợp vector thị giác <strong>SigLIP Multilingual</strong> với chuẩn hóa z-score và phép hội mờ Gödel t-norm. Hiểu chính xác cả câu <strong>không dấu</strong> và <strong>mệnh đề phủ định</strong> (<em>"không có ..."</em>).
          </p>
        </article>

        <article class="fs-feature-card fs-reveal">
          <div class="fs-feature-num">02</div>
          <h3>MINH BẠCH BẢN QUYỀN TASL</h3>
          <p>
            Mọi bức ảnh đều hiển thị đầy đủ Tác giả, Nguồn Wikimedia Commons và Giấy phép mở (CC0, CC BY, CC BY-SA) kèm nút <strong>Sao chép 1 chạm</strong> cho Plain Text, HTML và Markdown.
          </p>
        </article>

        <article class="fs-feature-card fs-reveal">
          <div class="fs-feature-num">03</div>
          <h3>ẢNH TƯƠNG TỰ THỊ GIÁC</h3>
          <p>
            Trang chi tiết từng bức ảnh tự động truy xuất các hình ảnh đồng điệu về bố cục, ánh sáng và chủ thể dựa trên độ tương đồng cosine trong không gian 768 chiều.
          </p>
        </article>

        <article class="fs-feature-card fs-reveal">
          <div class="fs-feature-num">04</div>
          <h3>NHÚNG IFRAME &amp; PUBLIC API</h3>
          <p>
            Tích hợp nhanh vào bất kỳ website học thuật nào qua <code>/embed</code> hoặc gọi trực tiếp JSON API có CORS mà vẫn giữ nguyên vẹn thông tin tác giả và giấy phép.
          </p>
        </article>
      </div>
    </div>
  </div>
</section>
