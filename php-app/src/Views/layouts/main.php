<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$flashes = consume_flashes();
$user = current_user();
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($pageTitle ?? 'Kho ảnh') . ' — ' . \App\Config\AppConfig::appName()) ?></title>
  <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
  <a class="skip-link" href="#main-content">Chuyển tới nội dung chính</a>

  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/">
        <span><?= e(\App\Config\AppConfig::appName()) ?></span>
        <span class="brand-badge">Đề tài 21</span>
      </a>
      <nav class="nav-links" aria-label="Điều hướng chính">
        <a href="/" class="<?= $currentPath === '/' ? 'active' : '' ?>">Tra cứu &amp; Duyệt ảnh</a>
        <a href="/embed/code" class="<?= str_starts_with($currentPath, '/embed') ? 'active' : '' ?>">Nhúng thư viện</a>
        <?php if (is_admin()): ?>
          <a href="/admin/images" class="<?= str_starts_with($currentPath, '/admin/images') ? 'active' : '' ?>">Quản lý kho ảnh</a>
          <a href="/admin/collections" class="<?= str_starts_with($currentPath, '/admin/collections') ? 'active' : '' ?>">Bộ sưu tập</a>
          <a href="/admin/eval" class="<?= str_starts_with($currentPath, '/admin/eval') ? 'active' : '' ?>">Rà soát kết quả</a>
          <form method="post" action="/logout" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="link-btn">Đăng xuất (<?= e((string) ($user['username'] ?? '')) ?>)</button>
          </form>
        <?php else: ?>
          <a href="/login" class="<?= $currentPath === '/login' ? 'active' : '' ?>">Quản trị</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main id="main-content" class="container">
    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" role="status" aria-live="polite">
        <?= e($f['message']) ?>
      </div>
    <?php endforeach; ?>

    <?= $content ?>
  </main>

  <footer class="site-footer">
    <div class="container">
      <strong>Kho ảnh tra cứu bằng mô tả tiếng Việt</strong> · Học phần FIT4111 (Đề tài 21) ·
      Mô hình AI: <code>google/siglip-base-patch16-256-multilingual</code> (Apache-2.0) ·
      Mọi ảnh hiển thị đều kèm tác giả, nguồn và giấy phép tái sử dụng.
    </div>
  </footer>

  <script src="/assets/app.js"></script>
</body>
</html>
