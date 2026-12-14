<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$flashes = consume_flashes();
$user = current_user();
$isAdminShell = is_admin() && str_starts_with($currentPath, '/admin');
$username = (string) ($user['username'] ?? 'admin');
$avatarInitial = strtoupper(mb_substr($username !== '' ? $username : 'A', 0, 1, 'UTF-8'));

$isImagesList = $currentPath === '/admin' || $currentPath === '/admin/images' || (str_starts_with($currentPath, '/admin/images/') && str_ends_with($currentPath, '/edit'));
$isUpload = $currentPath === '/admin/images/upload';
$isBulk = $currentPath === '/admin/images/bulk-import';
$isCollections = str_starts_with($currentPath, '/admin/collections');
$isEval = str_starts_with($currentPath, '/admin/eval');
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($pageTitle ?? 'Kho ảnh') . ' — ' . \App\Config\AppConfig::appName()) ?></title>
  <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="<?= $isAdminShell ? 'admin-body' : 'public-body' ?>">
  <a class="skip-link" href="#main-content">Chuyển tới nội dung chính</a>

<?php if ($isAdminShell): ?>
  <div class="admin-shell" id="admin-shell">
    <div class="admin-backdrop" id="admin-backdrop" hidden></div>

    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Thanh công cụ quản trị">
      <a class="sidebar-brand" href="/admin/images">
        <span class="sidebar-logo" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="14" rx="3"></rect>
            <circle cx="9.5" cy="10.5" r="1.8"></circle>
            <path d="M21 15l-4.5-4.5L9 18"></path>
          </svg>
        </span>
        <span class="sidebar-brand-text">
          <strong>KHO ẢNH AI</strong>
          <small>Quản trị FIT4111 · Nhóm 1</small>
        </span>
      </a>

      <nav class="sidebar-nav" aria-label="Điều hướng quản trị">
        <a href="/admin/images" class="sidebar-link <?= $isImagesList ? 'active' : '' ?>">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
            <circle cx="8.5" cy="8.5" r="1.5"></circle>
            <polyline points="21 15 16 10 5 21"></polyline>
          </svg>
          <span>Quản lý kho ảnh</span>
        </a>

        <a href="/admin/collections" class="sidebar-link <?= $isCollections ? 'active' : '' ?>">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>
          </svg>
          <span>Bộ sưu tập</span>
        </a>

        <a href="/admin/images/upload" class="sidebar-link <?= $isUpload ? 'active' : '' ?>">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
            <polyline points="17 8 12 3 7 8"></polyline>
            <line x1="12" y1="3" x2="12" y2="15"></line>
          </svg>
          <span>Tải ảnh mới</span>
        </a>

        <a href="/admin/images/bulk-import" class="sidebar-link <?= $isBulk ? 'active' : '' ?>">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path>
            <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
            <line x1="12" y1="22.08" x2="12" y2="12"></line>
          </svg>
          <span>Nhập hàng loạt ZIP/CSV</span>
        </a>

        <a href="/admin/eval" class="sidebar-link <?= $isEval ? 'active' : '' ?>">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            <polyline points="8 11 10 13 14 9"></polyline>
          </svg>
          <span>Rà soát kết quả (Eval)</span>
        </a>

        <div class="sidebar-divider" role="separator"></div>

        <a href="/embed/code" class="sidebar-link">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="16 18 22 12 16 6"></polyline>
            <polyline points="8 6 2 12 8 18"></polyline>
          </svg>
          <span>Nhúng thư viện</span>
        </a>

        <a href="/" class="sidebar-link">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            <polyline points="9 22 9 12 15 12 15 22"></polyline>
          </svg>
          <span>Trang chủ giới thiệu</span>
        </a>

        <a href="/gallery" class="sidebar-link">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="2" y1="12" x2="22" y2="12"></line>
            <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
          </svg>
          <span>Kho ảnh &amp; Tra cứu</span>
        </a>
      </nav>

      <div class="sidebar-footer-note">
        <span>SigLIP Multilingual · v1.2.0</span>
      </div>
    </aside>

    <div class="admin-main-col">
      <header class="admin-topbar">
        <div class="admin-topbar-left">
          <button type="button" class="sidebar-toggle-btn" id="sidebar-toggle-btn" aria-label="Thu gọn hoặc mở thanh công cụ" aria-expanded="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <line x1="3" y1="6" x2="21" y2="6"></line>
              <line x1="3" y1="12" x2="15" y2="12"></line>
              <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
          </button>
          <span class="admin-topbar-title"><?= e((string) ($pageTitle ?? 'Quản trị kho ảnh')) ?></span>
        </div>

        <div class="admin-topbar-right">
          <div class="user-profile-pill">
            <span class="user-avatar" aria-hidden="true"><?= e($avatarInitial) ?></span>
            <span class="user-meta">
              <strong><?= e($username) ?></strong>
              <small>Quản trị viên</small>
            </span>
          </div>
          <form method="post" action="/logout" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn btn-secondary btn-sm">Đăng xuất</button>
          </form>
        </div>
      </header>

      <main id="main-content" class="admin-content">
        <?php foreach ($flashes as $f): ?>
          <div class="alert alert-<?= e($f['type']) ?>" role="status" aria-live="polite">
            <?= e($f['message']) ?>
          </div>
        <?php endforeach; ?>

        <?= $content ?>
      </main>

      <footer class="admin-footer">
        © 2026 Kho ảnh tra cứu tiếng Việt · Học phần FIT4111 (Đề tài 21) · Nhóm 1 — KHMT 18-01 · SigLIP Multilingual (Apache-2.0)
      </footer>
    </div>
  </div>
<?php else: ?>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/">
        <span class="brand-emblem" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="14" rx="3"></rect>
            <circle cx="9.5" cy="10.5" r="1.8"></circle>
            <path d="M21 15l-4.5-4.5L9 18"></path>
          </svg>
        </span>
        <span><?= e(\App\Config\AppConfig::appName()) ?></span>
        <span class="brand-badge">Đề tài 21</span>
      </a>
      <nav class="nav-links" aria-label="Điều hướng chính">
        <a href="/" class="<?= ($currentPath === '/' && empty($_GET)) ? 'active' : '' ?>">Trang chủ</a>
        <a href="/gallery" class="<?= ($currentPath === '/gallery' || ($currentPath === '/' && !empty($_GET)) || str_starts_with($currentPath, '/image/')) ? 'active' : '' ?>">Kho ảnh &amp; Tra cứu</a>
        <a href="/embed/code" class="<?= str_starts_with($currentPath, '/embed') ? 'active' : '' ?>">Nhúng thư viện</a>
        <?php if (is_admin()): ?>
          <a href="/admin/images" class="nav-admin-pill">Bảng quản trị</a>
          <form method="post" action="/logout" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="link-btn">Đăng xuất (<?= e($username) ?>)</button>
          </form>
        <?php else: ?>
          <a href="/login" class="<?= $currentPath === '/login' ? 'active' : 'nav-admin-pill' ?>">Quản trị</a>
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
      <strong>Kho ảnh tra cứu bằng mô tả tiếng Việt</strong> · Học phần FIT4111 (Đề tài 21 — Nhóm 1) ·
      Mô hình AI: <code>google/siglip-base-patch16-256-multilingual</code> (Apache-2.0) ·
      Mọi ảnh hiển thị đều kèm tác giả, nguồn và giấy phép tái sử dụng chuẩn TASL.
    </div>
  </footer>
<?php endif; ?>

  <script src="/assets/app.js"></script>
</body>
</html>
