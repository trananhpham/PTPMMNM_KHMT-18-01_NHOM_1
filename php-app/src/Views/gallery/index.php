<section class="panel hero-search-panel" aria-labelledby="search-heading">
  <h1 id="search-heading" style="font-size:1.42rem;margin-bottom:0.35rem;color:var(--iv-navy);">Tra cứu kho ảnh bằng mô tả tiếng Việt</h1>
  <p style="margin-top:0;color:var(--iv-muted);font-size:0.94rem;">
    Nhập mô tả tự nhiên bằng tiếng Việt (hỗ trợ cả không dấu và phủ định <em>"không có ..."</em>) hoặc lọc theo bộ sưu tập và giấy phép tái sử dụng.
  </p>

  <form id="gallery-search-form" method="get" action="/gallery" class="search-form" data-live-search="1" data-loading-text="Đang gửi mô tả tiếng Việt tới dịch vụ AI SigLIP để xếp hạng ảnh..." data-status-target="search-live-status">
    <div class="form-group">
      <label for="search-query">Mô tả ảnh bằng tiếng Việt</label>
      <div class="search-suggest-wrap">
        <input id="search-query" type="text" name="q" value="<?= e($query) ?>" placeholder="Ví dụ: nhà, phòng máy có bảng trắng..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="search-suggest-list" data-suggest-list="search-suggest-list">
        <div id="search-suggest-list" class="search-suggest-list" role="listbox" hidden></div>
      </div>
    </div>

    <div class="form-group">
      <label for="filter-collection">Bộ sưu tập</label>
      <select id="filter-collection" name="collection">
        <option value="">Tất cả bộ sưu tập</option>
        <?php foreach ($collections as $c): ?>
          <option value="<?= e((string) $c['slug']) ?>" <?= ($activeCollection !== null && $activeCollection['id'] === $c['id']) ? 'selected' : '' ?>>
            <?= e((string) $c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="filter-license">Giấy phép</label>
      <select id="filter-license" name="license">
        <option value="">Tất cả giấy phép</option>
        <?php foreach ($licenses as $code => $meta): ?>
          <option value="<?= e($code) ?>" <?= $licenseCode === $code ? 'selected' : '' ?>><?= e($code) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="filter-sort">Sắp xếp (khi duyệt)</label>
      <select id="filter-sort" name="sort">
        <option value="newest" <?= ($sort ?? 'newest') === 'newest' ? 'selected' : '' ?>>Mới nhất</option>
        <option value="title_asc" <?= ($sort ?? '') === 'title_asc' ? 'selected' : '' ?>>Tên ảnh A → Z</option>
        <option value="license" <?= ($sort ?? '') === 'license' ? 'selected' : '' ?>>Theo giấy phép</option>
      </select>
    </div>

    <div class="form-group">
      <label for="filter-limit">Số kết quả</label>
      <input id="filter-limit" type="number" name="limit" min="1" max="60" value="<?= (int) $limit ?>">
    </div>

    <div class="inline-actions">
      <button type="submit" class="btn btn-primary">Tìm ảnh</button>
      <?php if ($query !== '' || $activeCollection !== null || $licenseCode !== ''): ?>
        <a href="/gallery" class="btn btn-secondary">Xóa lọc</a>
      <?php endif; ?>
    </div>
  </form>

  <div id="search-live-status" class="sr-status" role="status" aria-live="polite" hidden></div>

  <div id="gallery-quick-chips" class="quick-chips" <?= $query !== '' ? 'hidden' : '' ?>>
    <span>Gợi ý thử nhanh:</span>
    <a class="chip-link" href="/gallery?q=<?= urlencode('phòng máy có bảng trắng') ?>">phòng máy có bảng trắng</a>
    <a class="chip-link" href="/gallery?q=<?= urlencode('hồ hoàn kiếm hà nội') ?>">hồ hoàn kiếm hà nội</a>
    <a class="chip-link" href="/gallery?q=<?= urlencode('phố cổ hội an có đèn lồng') ?>">phố cổ hội an có đèn lồng</a>
    <a class="chip-link" href="/gallery?q=<?= urlencode('bát phở bò') ?>">bát phở bò</a>
    <a class="chip-link" href="/gallery?q=<?= urlencode('bàn gỗ có laptop và cốc cà phê') ?>">bàn gỗ có laptop và cốc cà phê</a>
    <a class="chip-link" href="/gallery?q=<?= urlencode('kính hiển vi phòng thí nghiệm') ?>">kính hiển vi phòng thí nghiệm</a>
  </div>
</section>

<?php if ($searchError !== null): ?>
  <div class="alert alert-error" role="alert">
    <strong>Không thể tìm kiếm bằng AI lúc này:</strong> <?= e($searchError) ?>
    <div style="margin-top:0.6rem;" class="inline-actions">
      <a class="btn btn-primary btn-sm" href="/gallery?<?= e(http_build_query(['q' => $query, 'collection' => $activeCollection['slug'] ?? '', 'license' => $licenseCode, 'limit' => $limit])) ?>">Thử tìm lại</a>
      <a class="btn btn-secondary btn-sm" href="/gallery?<?= e(http_build_query(['collection' => $activeCollection['slug'] ?? '', 'license' => $licenseCode])) ?>">Duyệt thủ công theo bộ sưu tập</a>
    </div>
  </div>
<?php endif; ?>

<section id="gallery-results-section" aria-labelledby="results-heading">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.85rem;">
    <h2 id="results-heading" style="margin:0;font-size:1.12rem;">
      <?php if ($query !== ''): ?>
        Kết quả cho "<?= e($query) ?>" (<?= count($items) ?> ảnh)
      <?php else: ?>
        Ảnh đang công bố (hiển thị <?= count($items) ?><?= isset($totalPublishedCount) ? ' / ' . (int) $totalPublishedCount : '' ?> ảnh)
        <?php if (isset($totalPublishedCount) && $totalPublishedCount > count($items)): ?>
          <a class="btn btn-secondary btn-sm" style="margin-left:0.5rem;" href="/gallery?<?= e(http_build_query(['collection' => $activeCollection['slug'] ?? '', 'license' => $licenseCode, 'limit' => 60])) ?>">Xem tất cả (<?= (int) $totalPublishedCount ?>)</a>
        <?php endif; ?>
      <?php endif; ?>
    </h2>
    <span id="gallery-search-meta" style="font-size:0.85rem;color:var(--iv-muted);" <?= $searchMeta === null ? 'hidden' : '' ?>>
      <?php if ($searchMeta !== null): ?>
        Đã lọc tự động trên <?= (int) $searchMeta['total_candidates'] ?> ảnh công bố · <?= (int) $searchMeta['latency_ms'] ?> ms
      <?php endif; ?>
    </span>
  </div>

  <div id="gallery-results-body">
  <?php if (empty($items) && $searchError === null): ?>
    <div class="panel" role="status" aria-live="polite">
      <p style="margin:0 0 0.6rem;"><strong>Không tìm thấy ảnh phù hợp</strong> với tiêu chí hiện tại.</p>
      <p style="margin:0;color:var(--iv-muted);font-size:0.92rem;">
        Bạn có thể thử diễn đạt lại câu mô tả bằng tiếng Việt rõ hơn, bỏ bộ lọc bộ sưu tập/giấy phép hoặc duyệt toàn bộ kho ảnh.
      </p>
    </div>
  <?php else: ?>
    <div class="image-grid">
      <?php foreach ($items as $img): ?>
        <?php
          $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
          $col = $colById[(string) ($img['collection_id'] ?? '')] ?? null;
          $origUrl = absolute_url((string) $img['file_path']);
          $thumbUrl = absolute_url((string) $img['thumb_path']);
          $detailUrl = '/image/' . urlencode((string) $img['id']);
        ?>
        <article class="image-card">
          <a class="card-thumb-link" href="<?= e($detailUrl) ?>" aria-label="Xem chi tiết ảnh <?= e((string) $img['title']) ?>">
            <img src="<?= e($thumbUrl) ?>" alt="<?= e((string) $img['title']) ?>" loading="lazy">
          </a>
          <div class="card-body">
            <h3 class="card-title">
              <a href="<?= e($detailUrl) ?>"><?= e((string) $img['title']) ?></a>
            </h3>

            <div class="inline-actions">
              <span class="badge badge-license" title="<?= e($lic['summary']) ?>"><?= e($lic['code']) ?></span>
              <?php if ($col !== null): ?>
                <span class="badge"><?= e((string) $col['name']) ?></span>
              <?php endif; ?>
            </div>

            <div class="card-attribution">
              <div><strong>Tác giả:</strong> <?= e((string) $img['author_name']) ?></div>
              <div>
                <strong>Giấy phép:</strong>
                <a href="<?= e($lic['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($lic['label']) ?></a>
              </div>
              <div><strong>Nguồn:</strong> <?= e((string) $img['source_url']) ?></div>
            </div>

            <div class="card-actions">
              <a class="btn btn-primary btn-sm" href="<?= e($origUrl) ?>" target="_blank" rel="noopener noreferrer">Mở ảnh gốc</a>
              <a class="btn btn-secondary btn-sm" href="<?= e($detailUrl) ?>">Chi tiết &amp; ghi công</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <?php if (is_array($pagination ?? null) && (int) $pagination['total_pages'] > 1): ?>
      <?php
        $curPage = (int) $pagination['page'];
        $totalPages = (int) $pagination['total_pages'];
        $baseQuery = [
            'collection' => $activeCollection['slug'] ?? '',
            'license' => $licenseCode,
            'sort' => $sort ?? 'newest',
            'limit' => $limit,
        ];
      ?>
      <nav aria-label="Phân trang kho ảnh" style="display:flex;justify-content:center;align-items:center;gap:0.5rem;flex-wrap:wrap;margin-top:1.25rem;">
        <?php if ($curPage > 1): ?>
          <a class="btn btn-secondary btn-sm" href="/gallery?<?= e(http_build_query($baseQuery + ['page' => $curPage - 1])) ?>">&larr; Trang trước</a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <a class="btn <?= $p === $curPage ? 'btn-primary' : 'btn-secondary' ?> btn-sm"
             href="/gallery?<?= e(http_build_query($baseQuery + ['page' => $p])) ?>"
             <?= $p === $curPage ? 'aria-current="page"' : '' ?>>
            <?= $p ?>
          </a>
        <?php endfor; ?>
        <?php if ($curPage < $totalPages): ?>
          <a class="btn btn-secondary btn-sm" href="/gallery?<?= e(http_build_query($baseQuery + ['page' => $curPage + 1])) ?>">Trang sau &rarr;</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>
