<?php
$origUrl = absolute_url((string) $image['file_path']);
$sourceUrl = (string) $image['source_url'];
$isHttpSource = str_starts_with($sourceUrl, 'http://') || str_starts_with($sourceUrl, 'https://');
?>
<div style="margin-bottom:1rem;" class="inline-actions">
  <a href="javascript:history.back()" class="btn btn-secondary btn-sm">&larr; Quay lại</a>
  <a href="/gallery" class="btn btn-secondary btn-sm">Kho ảnh &amp; Tra cứu</a>
  <a href="/" class="btn btn-secondary btn-sm">Trang chủ</a>
  <?php if (is_admin()): ?>
    <a href="/admin/images/<?= urlencode((string) $image['id']) ?>/edit" class="btn btn-accent btn-sm">Chỉnh sửa metadata / ghi công</a>
  <?php endif; ?>
</div>

<div class="panel detail-layout">
  <div>
    <div class="detail-image-box">
      <img src="<?= e($origUrl) ?>" alt="<?= e((string) $image['title']) ?>">
    </div>
    <div style="margin-top:0.85rem;" class="inline-actions">
      <a class="btn btn-primary" href="<?= e($origUrl) ?>" target="_blank" rel="noopener noreferrer">Mở tệp ảnh gốc (độ phân giải đầy đủ)</a>
      <a class="btn btn-secondary" href="<?= e($origUrl) ?>" download>Tải tệp gốc</a>
    </div>
  </div>

  <div>
    <h1 style="margin-top:0;font-size:1.35rem;"><?= e((string) $image['title']) ?></h1>
    <?php if (($image['status'] ?? '') !== 'published'): ?>
      <div class="alert alert-warning">Ảnh này đang ở trạng thái <strong><?= e((string) $image['status']) ?></strong> (chỉ quản trị viên nhìn thấy).</div>
    <?php endif; ?>

    <?php if (!empty($image['description_tags'])): ?>
      <p style="color:var(--iv-muted);"><?= e((string) $image['description_tags']) ?></p>
    <?php endif; ?>

    <h2 style="font-size:1.05rem;margin-top:1.1rem;">Thông tin ghi công &amp; Quyền tái sử dụng</h2>
    <table class="meta-table">
      <tr>
        <th>Tác giả</th>
        <td><strong><?= e((string) $image['author_name']) ?></strong></td>
      </tr>
      <tr>
        <th>Giấy phép / Quyền sử dụng</th>
        <td>
          <span class="badge badge-license"><?= e((string) $license['code']) ?></span>
          <div style="margin-top:0.3rem;">
            <a href="<?= e((string) $license['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $license['label']) ?></a>
          </div>
          <div style="margin-top:0.25rem;font-size:0.86rem;color:var(--iv-muted);"><?= e((string) $license['summary']) ?></div>
        </td>
      </tr>
      <tr>
        <th>Đường dẫn nguồn</th>
        <td>
          <?php if ($isHttpSource): ?>
            <a href="<?= e($sourceUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($sourceUrl) ?></a>
          <?php else: ?>
            <?= e($sourceUrl) ?>
          <?php endif; ?>
        </td>
      </tr>
      <?php if (!empty($image['attribution_note'])): ?>
      <tr>
        <th>Hướng dẫn ghi công</th>
        <td><?= e((string) $image['attribution_note']) ?></td>
      </tr>
      <?php endif; ?>
      <tr>
        <th>Bộ sưu tập</th>
        <td>
          <?php if ($collection !== null): ?>
            <a href="/gallery?collection=<?= urlencode((string) $collection['slug']) ?>"><?= e((string) $collection['name']) ?></a>
          <?php else: ?>
            Không xác định
          <?php endif; ?>
        </td>
      </tr>
      <tr>
        <th>Định dạng / Dung lượng</th>
        <td><?= e((string) $image['mime_type']) ?> · <?= number_format(((int) $image['file_size_bytes']) / 1024, 1) ?> KB</td>
      </tr>
      <tr>
        <th>Mã định danh ảnh</th>
        <td><code><?= e((string) $image['id']) ?></code></td>
      </tr>
    </table>

    <?php
      $taslPlain = sprintf(
          '"%s" — Tác giả: %s · Nguồn: %s · Giấy phép: %s (%s).',
          (string) $image['title'],
          (string) $image['author_name'],
          $sourceUrl,
          (string) $license['code'],
          (string) $license['url']
      );
      $taslHtml = sprintf(
          '<a href="%s">%s</a> — Tác giả: %s · Giấy phép: <a href="%s">%s</a>',
          htmlspecialchars($sourceUrl, ENT_QUOTES, 'UTF-8'),
          htmlspecialchars((string) $image['title'], ENT_QUOTES, 'UTF-8'),
          htmlspecialchars((string) $image['author_name'], ENT_QUOTES, 'UTF-8'),
          htmlspecialchars((string) $license['url'], ENT_QUOTES, 'UTF-8'),
          htmlspecialchars((string) $license['code'], ENT_QUOTES, 'UTF-8')
      );
      $taslMarkdown = sprintf(
          '[%s](%s) — Tác giả: **%s** · Giấy phép: [%s](%s)',
          (string) $image['title'],
          $sourceUrl,
          (string) $image['author_name'],
          (string) $license['code'],
          (string) $license['url']
      );
    ?>
    <div style="margin-top:1rem;background:#f8fafc;border:1px solid var(--iv-border);border-radius:8px;padding:0.75rem;font-size:0.86rem;">
      <strong>Mẫu ghi công gợi ý (chuẩn Wikimedia TASL):</strong><br>
      <div style="margin:0.35rem 0 0.65rem;word-break:break-word;"><?= e($taslPlain) ?></div>
      <div class="inline-actions">
        <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($taslPlain) ?>">Sao chép Plain Text</button>
        <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($taslHtml) ?>">Sao chép HTML</button>
        <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($taslMarkdown) ?>">Sao chép Markdown</button>
      </div>
    </div>
  </div>
</div>

<?php if (!empty($similarImages)): ?>
<section class="panel" style="margin-top:1.25rem;" aria-labelledby="similar-heading">
  <h2 id="similar-heading" style="margin-top:0;font-size:1.1rem;">Ảnh tương tự về mặt thị giác (SigLIP Image-to-Image)</h2>
  <div class="image-grid">
    <?php foreach ($similarImages as $sim): ?>
      <?php
        $sLic = license_info((string) ($sim['license_code'] ?? ''), (string) ($sim['license_url'] ?? ''));
        $sDetailUrl = '/image/' . urlencode((string) $sim['id']);
        $sOrigUrl = absolute_url((string) $sim['file_path']);
        $sThumbUrl = absolute_url((string) $sim['thumb_path']);
      ?>
      <article class="image-card">
        <a class="card-thumb-link" href="<?= e($sDetailUrl) ?>">
          <img src="<?= e($sThumbUrl) ?>" alt="<?= e((string) $sim['title']) ?>" loading="lazy">
        </a>
        <div class="card-body">
          <h3 class="card-title"><a href="<?= e($sDetailUrl) ?>"><?= e((string) $sim['title']) ?></a></h3>
          <div class="inline-actions">
            <span class="badge badge-license"><?= e($sLic['code']) ?></span>
            <?php if (!empty($sim['_score'])): ?>
              <span class="badge badge-score">Tương đồng: <?= number_format((float) $sim['_score']['score'], 3) ?></span>
            <?php endif; ?>
          </div>
          <div class="card-attribution">
            <div><strong>Tác giả:</strong> <?= e((string) $sim['author_name']) ?></div>
          </div>
          <div class="card-actions">
            <a class="btn btn-primary btn-sm" href="<?= e($sOrigUrl) ?>" target="_blank" rel="noopener noreferrer">Mở ảnh gốc</a>
            <a class="btn btn-secondary btn-sm" href="<?= e($sDetailUrl) ?>">Chi tiết</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
