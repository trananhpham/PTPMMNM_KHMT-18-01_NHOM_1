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
      <label for="filter-orientation">Khổ ảnh</label>
      <select id="filter-orientation" name="orientation">
        <option value="">Tất cả khổ ảnh</option>
        <option value="landscape" <?= ($orientation ?? '') === 'landscape' ? 'selected' : '' ?>>Ảnh ngang</option>
        <option value="portrait" <?= ($orientation ?? '') === 'portrait' ? 'selected' : '' ?>>Ảnh dọc</option>
        <option value="square" <?= ($orientation ?? '') === 'square' ? 'selected' : '' ?>>Ảnh vuông</option>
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
      <button type="button" id="reverse-search-toggle" class="btn btn-accent" aria-expanded="false" aria-controls="reverse-search-panel">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
          <circle cx="12" cy="13" r="4"></circle>
        </svg>
        Tìm bằng ảnh
      </button>
      <?php if ($query !== '' || $activeCollection !== null || $licenseCode !== '' || ($orientation ?? '') !== ''): ?>
        <a href="/gallery" class="btn btn-secondary">Xóa lọc</a>
      <?php endif; ?>
    </div>
  </form>

  <!-- Phase A: Reverse Image Search Dropzone -->
  <div id="reverse-search-panel" class="reverse-search-panel" hidden>
    <div id="reverse-dropzone" class="reverse-dropzone" tabindex="0" role="button" aria-label="Kéo thả ảnh vào đây hoặc bấm để chọn tệp ảnh tìm kiếm">
      <input id="reverse-image-input" type="file" accept="image/jpeg,image/png,image/webp" hidden>
      <div class="reverse-dropzone-copy">
        <div class="reverse-drop-icon" aria-hidden="true">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="3" width="18" height="18" rx="3"></rect>
            <circle cx="8.5" cy="8.5" r="1.5"></circle>
            <polyline points="21 15 16 10 5 21"></polyline>
          </svg>
        </div>
        <div>
          <strong>Tìm kiếm ngược bằng hình ảnh (SigLIP Visual Search)</strong>
          <div style="font-size:0.84rem;color:var(--iv-muted);margin-top:0.15rem;">
            Kéo thả tệp ảnh vào đây hoặc bấm để chọn ảnh (JPEG, PNG, WebP · tối đa 5 MB) — hệ thống sẽ tìm các ảnh tương đồng thị giác nhất trong kho.
          </div>
        </div>
      </div>
      <div id="reverse-preview-row" class="reverse-preview-row" hidden>
        <img id="reverse-preview-img" src="" alt="Ảnh vừa tải lên để tìm kiếm">
        <div class="reverse-preview-meta">
          <strong id="reverse-preview-name"></strong>
          <div id="reverse-preview-status" style="font-size:0.83rem;color:var(--iv-muted);"></div>
        </div>
        <button type="button" id="reverse-reset-btn" class="btn btn-secondary btn-sm">Quay lại kho ảnh</button>
      </div>
    </div>
  </div>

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
      <a class="btn btn-primary btn-sm" href="/gallery?<?= e(http_build_query(['q' => $query, 'collection' => $activeCollection['slug'] ?? '', 'license' => $licenseCode, 'orientation' => $orientation ?? '', 'limit' => $limit])) ?>">Thử tìm lại</a>
      <a class="btn btn-secondary btn-sm" href="/gallery?<?= e(http_build_query(['collection' => $activeCollection['slug'] ?? '', 'license' => $licenseCode, 'orientation' => $orientation ?? ''])) ?>">Duyệt thủ công theo bộ sưu tập</a>
    </div>
  </div>
<?php endif; ?>

<section id="gallery-results-section" aria-labelledby="results-heading">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.85rem;">
    <h2 id="results-heading" style="margin:0;font-size:1.12rem;">
      <?php if ($query !== ''): ?>
        <?php
          $matchedTotal = is_array($pagination ?? null) ? (int) ($pagination['total'] ?? count($items)) : count($items);
          $matchedPages = is_array($pagination ?? null) ? (int) ($pagination['total_pages'] ?? 1) : 1;
          $matchedCurPage = is_array($pagination ?? null) ? (int) ($pagination['page'] ?? 1) : 1;
        ?>
        Kết quả cho "<?= e($query) ?>" (<?= $matchedTotal ?> ảnh<?= $matchedPages > 1 ? ' · trang ' . $matchedCurPage . '/' . $matchedPages : '' ?>)
      <?php else: ?>
        Ảnh đang công bố (hiển thị <?= count($items) ?><?= isset($totalPublishedCount) ? ' / ' . (int) $totalPublishedCount : '' ?> ảnh)
        <?php if (isset($totalPublishedCount) && $totalPublishedCount > count($items)): ?>
          <a class="btn btn-secondary btn-sm" style="margin-left:0.5rem;" href="/gallery?<?= e(http_build_query(['collection' => $activeCollection['slug'] ?? '', 'license' => $licenseCode, 'orientation' => $orientation ?? '', 'limit' => 60])) ?>">Xem tất cả (<?= (int) $totalPublishedCount ?>)</a>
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
          $cardPayload = json_encode([
              'id' => (string) $img['id'],
              'title' => (string) $img['title'],
              'author_name' => (string) $img['author_name'],
              'source_url' => (string) $img['source_url'],
              'license_code' => $lic['code'],
              'license_label' => $lic['label'],
              'license_url' => $lic['url'],
              'thumb_url' => $thumbUrl,
              'original_url' => $origUrl,
              'detail_url' => $detailUrl,
          ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        ?>
        <article class="image-card">
          <div class="card-thumb-wrap">
            <a class="card-thumb-link" href="<?= e($detailUrl) ?>" aria-label="Xem chi tiết ảnh <?= e((string) $img['title']) ?>">
              <img src="<?= e($thumbUrl) ?>" alt="<?= e((string) $img['title']) ?>" loading="lazy">
            </a>
            <button
              type="button"
              class="card-zoom-btn"
              data-lightbox-item="<?= e($cardPayload) ?>"
              title="Phóng to xem toàn màn hình"
              aria-label="Phóng to ảnh <?= e((string) $img['title']) ?>"
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="15 3 21 3 21 9"></polyline>
                <polyline points="9 21 3 21 3 15"></polyline>
                <line x1="21" y1="3" x2="14" y2="10"></line>
                <line x1="3" y1="21" x2="10" y2="14"></line>
              </svg>
            </button>
          </div>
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
              <button type="button" class="btn btn-secondary btn-sm btn-save-tasl" data-save-tasl="<?= e($cardPayload) ?>" data-image-id="<?= e((string) $img['id']) ?>">+ Lưu ghi công</button>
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
            'q' => $query,
            'collection' => $activeCollection['slug'] ?? '',
            'license' => $licenseCode,
            'orientation' => $orientation ?? '',
            'sort' => $sort ?? 'newest',
            'limit' => $limit,
        ];
        if ($query === '') {
            unset($baseQuery['q']);
        }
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
