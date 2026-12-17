<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Thư viện ảnh nhúng') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(absolute_url('/assets/style.css?v=7')) ?>">
  <style>
    body { background: #F5F5F7; padding: 1rem; }
    .embed-bar {
      display: flex;
      flex-wrap: wrap;
      gap: 0.65rem;
      align-items: end;
      margin-bottom: 1rem;
      padding: 0.95rem 1.05rem;
      background: #FFFFFF;
      border: 1px solid var(--iv-border);
      border-radius: 18px;
      box-shadow: var(--iv-shadow);
    }
    .embed-bar .form-group { flex: 1 1 200px; }
  </style>
</head>
<body>
  <form method="get" action="<?= e(absolute_url('/embed')) ?>" class="embed-bar" data-loading-text="Đang tra cứu ảnh trong thư viện nhúng..." data-status-target="embed-status">
    <div class="form-group">
      <label for="embed-q">Tìm ảnh bằng mô tả tiếng Việt</label>
      <input id="embed-q" type="text" name="q" value="<?= e($query) ?>" placeholder="Ví dụ: phòng máy có bảng trắng">
    </div>
    <div class="form-group" style="max-width:210px;">
      <label for="embed-col">Bộ sưu tập</label>
      <select id="embed-col" name="collection">
        <option value="">Tất cả bộ sưu tập</option>
        <?php foreach ($collections as $c): ?>
          <option value="<?= e((string) $c['slug']) ?>" <?= ($activeCollection !== null && $activeCollection['id'] === $c['id']) ? 'selected' : '' ?>>
            <?= e((string) $c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="max-width:155px;">
      <label for="embed-orientation">Khổ ảnh</label>
      <select id="embed-orientation" name="orientation">
        <option value="">Tất cả khổ</option>
        <option value="landscape" <?= ($orientation ?? '') === 'landscape' ? 'selected' : '' ?>>Ảnh ngang</option>
        <option value="portrait" <?= ($orientation ?? '') === 'portrait' ? 'selected' : '' ?>>Ảnh dọc</option>
        <option value="square" <?= ($orientation ?? '') === 'square' ? 'selected' : '' ?>>Ảnh vuông</option>
      </select>
    </div>
    <input type="hidden" name="limit" value="<?= (int) $limit ?>">
    <button type="submit" class="btn btn-primary">Tìm</button>
    <?php if ($query !== '' || ($orientation ?? '') !== ''): ?>
      <a class="btn btn-secondary" href="<?= e(absolute_url('/embed' . ($activeCollection ? '?collection=' . urlencode((string) $activeCollection['slug']) : ''))) ?>">Xóa</a>
    <?php endif; ?>
  </form>

  <div id="embed-status" class="sr-status" role="status" aria-live="polite" hidden></div>

  <?php if ($searchError !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($searchError) ?></div>
  <?php elseif (empty($items)): ?>
    <div class="alert alert-info" role="status">Không tìm thấy ảnh phù hợp trong thư viện nhúng.</div>
  <?php else: ?>
    <div class="image-grid">
      <?php foreach ($items as $img): ?>
        <?php
          $lic = license_info((string) ($img['license_code'] ?? ''), (string) ($img['license_url'] ?? ''));
          $origUrl = absolute_url((string) $img['file_path']);
          $thumbUrl = absolute_url((string) $img['thumb_path']);
          $detailUrl = absolute_url('/image/' . urlencode((string) $img['id']));
        ?>
        <article class="image-card">
          <a class="card-thumb-link" href="<?= e($origUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Mở ảnh gốc: <?= e((string) $img['title']) ?>">
            <img src="<?= e($thumbUrl) ?>" alt="<?= e((string) $img['title']) ?>" loading="lazy">
          </a>
          <div class="card-body">
            <h3 class="card-title">
              <a href="<?= e($detailUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $img['title']) ?></a>
            </h3>
            <div class="card-attribution">
              <div><strong>Tác giả:</strong> <?= e((string) $img['author_name']) ?></div>
              <div>
                <strong>Giấy phép:</strong>
                <a href="<?= e($lic['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($lic['code']) ?></a>
              </div>
              <div><strong>Nguồn:</strong> <?= e((string) $img['source_url']) ?></div>
            </div>
            <?php
              $embedCite = sprintf(
                  '"%s" — Tác giả: %s · Nguồn: %s · Giấy phép: %s (%s).',
                  (string) $img['title'],
                  (string) $img['author_name'],
                  (string) $img['source_url'],
                  $lic['code'],
                  $lic['url']
              );
            ?>
            <div class="card-actions">
              <a class="btn btn-primary btn-sm" href="<?= e($origUrl) ?>" target="_blank" rel="noopener noreferrer">Mở ảnh gốc</a>
              <a class="btn btn-secondary btn-sm" href="<?= e($detailUrl) ?>" target="_blank" rel="noopener noreferrer">Xem ghi công</a>
              <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($embedCite) ?>">Sao chép ghi công</button>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <script src="<?= e(absolute_url('/assets/app.js')) ?>"></script>
</body>
</html>
