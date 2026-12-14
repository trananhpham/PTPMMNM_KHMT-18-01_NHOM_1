<?php
$heroList = $heroImages ?? [];
$featuredList = $featuredImages ?? [];
?>
<section class="landing-hero" aria-labelledby="landing-hero-title">
  <div class="landing-hero-grid">
    <div class="landing-hero-copy">
      <div class="hero-kicker">
        <span class="hero-dot" aria-hidden="true"></span>
        FIT4111 · Đề tài 21 · SigLIP Multilingual (Apache-2.0)
      </div>
      <h1 id="landing-hero-title" class="hero-title">
        Kho ảnh tra cứu thông minh bằng mô tả tiếng Việt
      </h1>
      <p class="hero-lead">
        Tìm chính xác hình ảnh từ mô tả tiếng Việt tự nhiên (hỗ trợ <strong>1 &amp; 2 thuộc tính</strong>, <strong>không dấu</strong> và <strong>mệnh đề phủ định</strong>), xem ảnh gốc độ phân giải đầy đủ và luôn minh bạch tác giả, nguồn, giấy phép tái sử dụng chuẩn <strong>Wikimedia TASL</strong>.
      </p>

      <form method="get" action="/gallery" class="hero-search-bar" role="search">
        <label for="hero-q" class="skip-link">Nhập mô tả tiếng Việt để tìm ảnh</label>
        <div class="search-suggest-wrap search-suggest-hero">
          <input id="hero-q" type="text" name="q" placeholder="Thử nhập: nhà, phòng máy có bảng trắng, phố cổ hội an..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="hero-suggest-list" data-suggest-list="hero-suggest-list" data-suggest-submit="1">
          <div id="hero-suggest-list" class="search-suggest-list" role="listbox" hidden></div>
        </div>
        <button type="submit" class="btn hero-search-btn">Tìm ảnh ngay</button>
      </form>

      <div class="hero-cta-row">
        <a href="/gallery" class="btn hero-cta-primary">
          Khám phá kho ảnh (<?= (int) $totalPublished ?> ảnh) &rarr;
        </a>
        <a href="/embed/code" class="btn hero-cta-ghost">
          Nhúng thư viện &amp; API
        </a>
        <?php if (is_admin()): ?>
          <a href="/admin/images" class="btn hero-cta-ghost">Bảng quản trị</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="hero-mosaic" aria-label="Ảnh tiêu biểu trong kho">
      <?php foreach ($heroList as $idx => $img): ?>
        <?php
          $hThumb = absolute_url((string) $img['thumb_path']);
          $hDetail = '/image/' . urlencode((string) $img['id']);
          $hLic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
        ?>
        <a href="<?= e($hDetail) ?>" class="mosaic-tile <?= $idx === 0 ? 'mosaic-tile-lead' : '' ?>">
          <img src="<?= e($hThumb) ?>" alt="<?= e((string) $img['title']) ?>" loading="eager">
          <div class="mosaic-caption">
            <span class="mosaic-badge"><?= e($hLic['code']) ?></span>
            <strong><?= e((string) $img['title']) ?></strong>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="landing-stats" aria-label="Thống kê kho ảnh">
  <div class="landing-stat-card">
    <div class="landing-stat-num"><?= (int) $totalPublished ?>+</div>
    <div class="landing-stat-label">Ảnh thật chất lượng cao đã lập chỉ mục SigLIP 768 chiều</div>
  </div>
  <div class="landing-stat-card">
    <div class="landing-stat-num"><?= (int) $totalCollections ?></div>
    <div class="landing-stat-label">Bộ sưu tập chủ đề học thuật, kiến trúc &amp; đời sống</div>
  </div>
  <div class="landing-stat-card">
    <div class="landing-stat-num">100%</div>
    <div class="landing-stat-label">Đầy đủ thông tin ghi công chuẩn Wikimedia TASL</div>
  </div>
  <div class="landing-stat-card">
    <div class="landing-stat-num">1.000</div>
    <div class="landing-stat-label">Điểm MRR &amp; Top-1 10/10 trên bộ benchmark Hybrid 1 &amp; 2 thuộc tính</div>
  </div>
</section>

<section class="landing-section" aria-labelledby="features-heading">
  <div class="section-head">
    <div>
      <span class="section-eyebrow">Tính năng cốt lõi</span>
      <h2 id="features-heading">Thiết kế đồng bộ từ lõi AI tới trải nghiệm tái sử dụng</h2>
    </div>
    <a href="/gallery" class="btn btn-secondary btn-sm">Mở trang tra cứu &rarr;</a>
  </div>

  <div class="feature-grid">
    <article class="feature-card">
      <div class="feature-icon feature-icon-blue" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="11" cy="11" r="8"></circle>
          <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
      </div>
      <h3>Tìm theo mô tả tiếng Việt tự nhiên</h3>
      <p>Kết hợp thị giác <strong>SigLIP Multilingual</strong> và metadata bằng phép hội mờ Gödel t-norm + chuẩn hóa z-score, hỗ trợ cả truy vấn <strong>không dấu</strong> và <strong>phủ định</strong> (<em>"không có ..."</em>).</p>
    </article>

    <article class="feature-card">
      <div class="feature-icon feature-icon-teal" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
          <polyline points="9 12 11 14 15 10"></polyline>
        </svg>
      </div>
      <h3>Minh bạch bản quyền chuẩn TASL</h3>
      <p>Mọi bức ảnh đều gắn đủ Tác giả, Nguồn gốc, Giấy phép mở (CC0, CC BY, CC BY-SA) kèm nút <strong>Sao chép ghi công 1 chạm</strong> ở 3 định dạng Plain Text, HTML và Markdown.</p>
    </article>

    <article class="feature-card">
      <div class="feature-icon feature-icon-indigo" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3" y="3" width="7" height="7" rx="1"></rect>
          <rect x="14" y="3" width="7" height="7" rx="1"></rect>
          <rect x="14" y="14" width="7" height="7" rx="1"></rect>
          <rect x="3" y="14" width="7" height="7" rx="1"></rect>
        </svg>
      </div>
      <h3>Ảnh tương tự thị giác (Image-to-Image)</h3>
      <p>Khi mở trang chi tiết bất kỳ ảnh nào, hệ thống tự động gợi ý các bức ảnh tương đồng nhất dựa trên vector thị giác SigLIP 768 chiều.</p>
    </article>

    <article class="feature-card">
      <div class="feature-icon feature-icon-amber" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="16 18 22 12 16 6"></polyline>
          <polyline points="8 6 2 12 8 18"></polyline>
        </svg>
      </div>
      <h3>Nhúng thư viện &amp; Public CORS API</h3>
      <p>Tích hợp dễ dàng vào mọi trang web khác bằng khung <code>&lt;iframe&gt;</code> tại <code>/embed</code> hoặc gọi trực tiếp JSON API mà vẫn giữ trọn vẹn thông tin ghi công.</p>
    </article>
  </div>
</section>

<?php if (!empty($collections)): ?>
<section class="landing-section" aria-labelledby="collections-heading">
  <div class="section-head">
    <div>
      <span class="section-eyebrow">Chủ đề nổi bật</span>
      <h2 id="collections-heading">Khám phá theo Bộ sưu tập</h2>
    </div>
    <a href="/gallery" class="btn btn-secondary btn-sm">Duyệt tất cả bộ sưu tập &rarr;</a>
  </div>

  <div class="collection-grid">
    <?php foreach ($collections as $c): ?>
      <?php
        $cid = (string) $c['id'];
        $cnt = (int) ($countByCol[$cid] ?? 0);
        $cover = $coverByCol[$cid] ?? null;
        $coverUrl = $cover !== null ? absolute_url((string) $cover['thumb_path']) : '';
        $colUrl = '/gallery?collection=' . urlencode((string) $c['slug']);
      ?>
      <a href="<?= e($colUrl) ?>" class="collection-card">
        <div class="collection-cover">
          <?php if ($coverUrl !== ''): ?>
            <img src="<?= e($coverUrl) ?>" alt="<?= e((string) $c['name']) ?>" loading="lazy">
          <?php endif; ?>
          <span class="collection-count-pill"><?= $cnt ?> ảnh</span>
        </div>
        <div class="collection-card-body">
          <h3><?= e((string) $c['name']) ?></h3>
          <?php if (!empty($c['description'])): ?>
            <p><?= e((string) $c['description']) ?></p>
          <?php endif; ?>
          <span class="collection-cta">Xem bộ sưu tập &rarr;</span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($featuredList)): ?>
<section class="landing-section" aria-labelledby="featured-heading">
  <div class="section-head">
    <div>
      <span class="section-eyebrow">Giới thiệu kho ảnh</span>
      <h2 id="featured-heading">Một số hình ảnh tiêu biểu</h2>
    </div>
    <a href="/gallery" class="btn btn-primary btn-sm">Xem toàn bộ <?= (int) $totalPublished ?> ảnh &rarr;</a>
  </div>

  <div class="image-grid">
    <?php foreach ($featuredList as $img): ?>
      <?php
        $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
        $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
        $origUrl = absolute_url((string) $img['file_path']);
        $thumbUrl = absolute_url((string) $img['thumb_path']);
        $detailUrl = '/image/' . urlencode((string) $img['id']);
      ?>
      <article class="image-card">
        <a class="card-thumb-link" href="<?= e($detailUrl) ?>">
          <img src="<?= e($thumbUrl) ?>" alt="<?= e((string) $img['title']) ?>" loading="lazy">
        </a>
        <div class="card-body">
          <h3 class="card-title"><a href="<?= e($detailUrl) ?>"><?= e((string) $img['title']) ?></a></h3>
          <div class="inline-actions">
            <span class="badge badge-license"><?= e($lic['code']) ?></span>
            <?php if ($col !== null): ?>
              <span class="badge"><?= e((string) $col['name']) ?></span>
            <?php endif; ?>
          </div>
          <div class="card-attribution">
            <div><strong>Tác giả:</strong> <?= e((string) $img['author_name']) ?></div>
            <div><strong>Giấy phép:</strong> <a href="<?= e($lic['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($lic['label']) ?></a></div>
          </div>
          <div class="card-actions">
            <a class="btn btn-primary btn-sm" href="<?= e($origUrl) ?>" target="_blank" rel="noopener noreferrer">Mở ảnh gốc</a>
            <a class="btn btn-secondary btn-sm" href="<?= e($detailUrl) ?>">Chi tiết &amp; ghi công</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="landing-cta-banner" aria-label="Bắt đầu sử dụng">
  <div>
    <h2>Sẵn sàng tra cứu hoặc quản trị kho ảnh?</h2>
    <p>Chuyển sang giao diện Kho ảnh &amp; Tra cứu để tìm kiếm bằng mô tả tiếng Việt, hoặc đăng nhập Bảng quản trị để tải ảnh, nhập hàng loạt ZIP/CSV và rà soát kết quả AI.</p>
  </div>
  <div class="inline-actions">
    <a href="/gallery" class="btn hero-cta-primary">Vào trang Kho ảnh &rarr;</a>
    <a href="<?= is_admin() ? '/admin/images' : '/login' ?>" class="btn hero-cta-ghost">
      <?= is_admin() ? 'Mở Bảng quản trị' : 'Đăng nhập quản trị' ?>
    </a>
  </div>
</section>
