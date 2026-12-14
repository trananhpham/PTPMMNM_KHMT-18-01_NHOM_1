<section class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
    <div>
      <h1 style="margin:0;font-size:1.35rem;">Quản lý kho ảnh &amp; Giấy phép</h1>
      <p style="margin:0.25rem 0 0;color:var(--iv-muted);font-size:0.9rem;">
        CSDL hiện tại: <code><?= e($dbDriver) ?></code> ·
        Dịch vụ AI Python:
        <?php if ($aiHealth['ok']): ?>
          <span class="badge badge-indexed">Sẵn sàng (<?= (int) ($aiHealth['data']['indexed_count'] ?? 0) ?> vector · <?= e((string) ($aiHealth['data']['device'] ?? 'cpu')) ?>)</span>
        <?php else: ?>
          <span class="badge badge-failed">Lỗi kết nối (<?= e((string) ($aiHealth['error'] ?? '')) ?>)</span>
        <?php endif; ?>
      </p>
    </div>

    <div class="inline-actions">
      <a href="/admin/images/upload" class="btn btn-primary">+ Tải ảnh mới</a>
      <a href="/admin/images/bulk-import" class="btn btn-secondary">+ Nhập hàng loạt (ZIP/CSV)</a>
      <form method="post" action="/admin/reindex-all" class="inline-form" data-loading-text="Đang dựng lại toàn bộ chỉ mục SigLIP..." data-status-target="admin-live-status">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="return_to" value="/admin/images">
        <button type="submit" class="btn btn-accent">Dựng lại toàn bộ chỉ mục</button>
      </form>
    </div>
  </div>
  <div id="admin-live-status" class="sr-status" role="status" aria-live="polite" hidden></div>

  <form method="get" action="/admin/images" style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:end;margin-top:1rem;">
    <div class="form-group" style="min-width:220px;flex:1 1 220px;">
      <label for="adm-q">Tìm nhanh (mã, tên, tác giả, giấy phép)</label>
      <input id="adm-q" type="text" name="q" value="<?= e((string) ($filters['q'] ?? '')) ?>" placeholder="Ví dụ: img-01, Hội An, CC0...">
    </div>
    <div class="form-group" style="min-width:190px;">
      <label for="adm-col">Lọc bộ sưu tập</label>
      <select id="adm-col" name="collection_id">
        <option value="">Tất cả</option>
        <?php foreach ($collections as $c): ?>
          <option value="<?= e((string) $c['id']) ?>" <?= $filters['collection_id'] === $c['id'] ? 'selected' : '' ?>>
            <?= e((string) $c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="min-width:140px;">
      <label for="adm-status">Trạng thái công bố</label>
      <select id="adm-status" name="status">
        <option value="">Tất cả</option>
        <option value="published" <?= $filters['status'] === 'published' ? 'selected' : '' ?>>Đang công bố</option>
        <option value="hidden" <?= $filters['status'] === 'hidden' ? 'selected' : '' ?>>Đã ẩn</option>
      </select>
    </div>
    <div class="form-group" style="min-width:150px;">
      <label for="adm-idx">Trạng thái chỉ mục AI</label>
      <select id="adm-idx" name="index_status">
        <option value="">Tất cả</option>
        <option value="indexed" <?= $filters['index_status'] === 'indexed' ? 'selected' : '' ?>>Đã lập chỉ mục</option>
        <option value="pending" <?= $filters['index_status'] === 'pending' ? 'selected' : '' ?>>Đang chờ</option>
        <option value="failed" <?= $filters['index_status'] === 'failed' ? 'selected' : '' ?>>Lỗi chỉ mục</option>
      </select>
    </div>
    <button type="submit" class="btn btn-secondary">Lọc</button>
    <a href="/admin/images" class="btn btn-secondary">Đặt lại</a>
  </form>
</section>

<section class="panel">
  <?php
    $totalCount = (int) ($totalFiltered ?? count($images));
    $curPage = (int) ($page ?? 1);
    $maxPages = (int) ($totalPages ?? 1);
    $curPerPage = (int) ($perPage ?? 25);
    $admPageUrl = static function (int $targetPage) use ($filters, $curPerPage): string {
        $params = array_filter([
            'q' => (string) ($filters['q'] ?? ''),
            'collection_id' => (string) ($filters['collection_id'] ?? ''),
            'status' => (string) ($filters['status'] ?? ''),
            'index_status' => (string) ($filters['index_status'] ?? ''),
            'per_page' => $curPerPage !== 25 ? (string) $curPerPage : '',
            'page' => $targetPage > 1 ? (string) $targetPage : '',
        ], static fn ($v) => $v !== '');
        return '/admin/images' . (empty($params) ? '' : '?' . http_build_query($params));
    };
  ?>
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.65rem;margin-bottom:0.85rem;">
    <h2 style="font-size:1.05rem;margin:0;">
      Danh sách ảnh (hiển thị <?= count($images) ?> / <?= $totalCount ?> ảnh · Trang <?= $curPage ?>/<?= $maxPages ?>)
    </h2>
    <?php if ($maxPages > 1): ?>
      <div class="inline-actions">
        <?php if ($curPage > 1): ?>
          <a class="btn btn-secondary btn-sm" href="<?= e($admPageUrl($curPage - 1)) ?>">&larr; Trang trước</a>
        <?php endif; ?>
        <?php if ($curPage < $maxPages): ?>
          <a class="btn btn-secondary btn-sm" href="<?= e($admPageUrl($curPage + 1)) ?>">Trang sau &rarr;</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php if (empty($images)): ?>
    <p style="color:var(--iv-muted);">Chưa có ảnh nào khớp bộ lọc.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Ảnh</th>
            <th>Tên &amp; Metadata</th>
            <th>Tác giả, Nguồn &amp; Giấy phép</th>
            <th>Công bố</th>
            <th>Chỉ mục AI</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($images as $img): ?>
            <?php $col = $colMap[(string) ($img['collection_id'] ?? '')] ?? null; ?>
            <tr>
              <td>
                <a href="/image/<?= urlencode((string) $img['id']) ?>">
                  <img class="mini-thumb" src="<?= e(absolute_url((string) $img['thumb_path'])) ?>" alt="<?= e((string) $img['title']) ?>">
                </a>
              </td>
              <td>
                <strong><?= e((string) $img['title']) ?></strong><br>
                <span style="font-size:0.82rem;color:var(--iv-muted);">
                  <?= $col !== null ? e((string) $col['name']) : '—' ?>
                </span>
                <?php if (!empty($img['description_tags'])): ?>
                  <div style="font-size:0.82rem;color:var(--iv-muted);margin-top:0.2rem;"><?= e((string) $img['description_tags']) ?></div>
                <?php endif; ?>
              </td>
              <td style="font-size:0.85rem;">
                <div><strong><?= e((string) $img['author_name']) ?></strong></div>
                <div><span class="badge badge-license"><?= e((string) $img['license_code']) ?></span></div>
                <div style="color:var(--iv-muted);word-break:break-word;"><?= e((string) $img['source_url']) ?></div>
              </td>
              <td>
                <span class="badge <?= ($img['status'] ?? '') === 'published' ? 'badge-published' : 'badge-hidden' ?>">
                  <?= ($img['status'] ?? '') === 'published' ? 'Công bố' : 'Đang ẩn' ?>
                </span>
              </td>
              <td>
                <?php $idxSt = (string) ($img['index_status'] ?? 'pending'); ?>
                <span class="badge badge-<?= e($idxSt) ?>"><?= e($idxSt) ?></span>
                <?php if (!empty($img['index_error'])): ?>
                  <div style="font-size:0.78rem;color:var(--iv-error-text);max-width:200px;margin-top:0.2rem;"><?= e((string) $img['index_error']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div class="inline-actions">
                  <a class="btn btn-secondary btn-sm" href="/admin/images/<?= urlencode((string) $img['id']) ?>/edit">Sửa</a>
                  <form method="post" action="/admin/images/<?= urlencode((string) $img['id']) ?>/toggle" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">
                      <?= ($img['status'] ?? '') === 'published' ? 'Ẩn' : 'Công bố' ?>
                    </button>
                  </form>
                  <?php if ($idxSt !== 'indexed' && ($img['status'] ?? '') === 'published'): ?>
                    <form method="post" action="/admin/images/<?= urlencode((string) $img['id']) ?>/retry-index" class="inline-form">
                      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                      <button type="submit" class="btn btn-accent btn-sm">Thử lập chỉ mục lại</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="/admin/images/<?= urlencode((string) $img['id']) ?>/delete" class="inline-form" onsubmit="return confirm('Gỡ vĩnh viễn ảnh này khỏi kho và chỉ mục?');">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Gỡ</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($maxPages > 1): ?>
      <nav aria-label="Phân trang quản trị ảnh" style="display:flex;justify-content:center;align-items:center;gap:0.5rem;flex-wrap:wrap;margin-top:1.1rem;">
        <?php if ($curPage > 1): ?>
          <a class="btn btn-secondary btn-sm" href="<?= e($admPageUrl(1)) ?>">&laquo; Đầu</a>
          <a class="btn btn-secondary btn-sm" href="<?= e($admPageUrl($curPage - 1)) ?>">&larr; Trang trước</a>
        <?php endif; ?>
        <span class="badge">Trang <?= $curPage ?> / <?= $maxPages ?></span>
        <?php if ($curPage < $maxPages): ?>
          <a class="btn btn-secondary btn-sm" href="<?= e($admPageUrl($curPage + 1)) ?>">Trang sau &rarr;</a>
          <a class="btn btn-secondary btn-sm" href="<?= e($admPageUrl($maxPages)) ?>">Cuối &raquo;</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
