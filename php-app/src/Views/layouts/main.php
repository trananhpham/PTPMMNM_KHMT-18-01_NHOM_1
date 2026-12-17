<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$flashes = consume_flashes();
$user = current_user();
$isAdmin = is_admin();
$username = (string) ($user['username'] ?? '');
$avatarInitial = strtoupper(mb_substr($username !== '' ? $username : 'K', 0, 1, 'UTF-8'));

$isHome = ($currentPath === '/' && empty($_GET));
$isGallery = ($currentPath === '/gallery') || ($currentPath === '/' && !empty($_GET)) || str_starts_with($currentPath, '/image/');
$isEmbed = str_starts_with($currentPath, '/embed');
$isLogin = ($currentPath === '/login');

$isImagesList = ($currentPath === '/admin') || ($currentPath === '/admin/images') || (str_starts_with($currentPath, '/admin/images/') && str_ends_with($currentPath, '/edit'));
$isUpload = ($currentPath === '/admin/images/upload');
$isBulk = ($currentPath === '/admin/images/bulk-import');
$isCollections = str_starts_with($currentPath, '/admin/collections');
$isEval = str_starts_with($currentPath, '/admin/eval');
$isAnalytics = str_starts_with($currentPath, '/admin/analytics');
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="only light">
  <title><?= e(($pageTitle ?? 'Kho ảnh') . ' — ' . \App\Config\AppConfig::appName()) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/style.css?v=6">
</head>
<body class="app-body admin-body">
  <!-- Persistent SVG Fractal Noise Overlay (0.04 opacity) -->
  <svg class="fs-noise-overlay" aria-hidden="true" focusable="false">
    <filter id="app-fractal-noise">
      <feTurbulence type="fractalNoise" baseFrequency="0.82" numOctaves="3" stitchTiles="stitch" />
    </filter>
    <rect width="100%" height="100%" filter="url(#app-fractal-noise)" />
  </svg>
  <a class="skip-link" href="#main-content">Chuyển tới nội dung chính</a>

  <div class="admin-shell" id="admin-shell">
    <div class="admin-backdrop" id="admin-backdrop" hidden></div>

    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Thanh công cụ điều hướng">
      <a class="sidebar-brand" href="/">
        <span class="sidebar-logo" aria-hidden="true">
          <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="14" rx="3"></rect>
            <circle cx="9.5" cy="10.5" r="1.8"></circle>
            <path d="M21 15l-4.5-4.5L9 18"></path>
          </svg>
        </span>
        <span class="sidebar-brand-text">
          <strong>KHO ẢNH AI</strong>
          <small>Đề tài 21 · FIT4111</small>
        </span>
      </a>

      <nav class="sidebar-nav" aria-label="Điều hướng chính">
        <div class="sidebar-section-label">Khám phá</div>

        <a href="/" class="sidebar-link <?= $isHome ? 'active' : '' ?>" title="Trang chủ">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            <polyline points="9 22 9 12 15 12 15 22"></polyline>
          </svg>
          <span>Trang chủ</span>
        </a>

        <a href="/gallery" class="sidebar-link <?= $isGallery ? 'active' : '' ?>" title="Kho ảnh & Tra cứu">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
          </svg>
          <span>Kho ảnh &amp; Tra cứu</span>
        </a>

        <a href="/embed/code" class="sidebar-link <?= $isEmbed ? 'active' : '' ?>" title="Nhúng thư viện">
          <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="16 18 22 12 16 6"></polyline>
            <polyline points="8 6 2 12 8 18"></polyline>
          </svg>
          <span>Nhúng thư viện</span>
        </a>

        <div class="sidebar-divider" role="separator"></div>
        <div class="sidebar-section-label">Quản trị hệ thống</div>

        <?php if ($isAdmin): ?>
          <a href="/admin/images" class="sidebar-link <?= $isImagesList ? 'active' : '' ?>" title="Quản lý kho ảnh">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="3" y="3" width="18" height="18" rx="2"></rect>
              <circle cx="8.5" cy="8.5" r="1.5"></circle>
              <polyline points="21 15 16 10 5 21"></polyline>
            </svg>
            <span>Quản lý kho ảnh</span>
          </a>

          <a href="/admin/collections" class="sidebar-link <?= $isCollections ? 'active' : '' ?>" title="Bộ sưu tập">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>
            </svg>
            <span>Bộ sưu tập</span>
          </a>

          <a href="/admin/images/upload" class="sidebar-link <?= $isUpload ? 'active' : '' ?>" title="Tải ảnh mới">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
              <polyline points="17 8 12 3 7 8"></polyline>
              <line x1="12" y1="3" x2="12" y2="15"></line>
            </svg>
            <span>Tải ảnh mới</span>
          </a>

          <a href="/admin/images/bulk-import" class="sidebar-link <?= $isBulk ? 'active' : '' ?>" title="Nhập hàng loạt ZIP/CSV">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path>
              <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
              <line x1="12" y1="22.08" x2="12" y2="12"></line>
            </svg>
            <span>Nhập hàng loạt ZIP/CSV</span>
          </a>

          <a href="/admin/eval" class="sidebar-link <?= $isEval ? 'active' : '' ?>" title="Rà soát kết quả (Eval)">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M9 11l3 3L22 4"></path>
              <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
            </svg>
            <span>Rà soát kết quả (Eval)</span>
          </a>

          <a href="/admin/analytics" class="sidebar-link <?= $isAnalytics ? 'active' : '' ?>" title="Thống kê & Truy vấn">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <line x1="18" y1="20" x2="18" y2="10"></line>
              <line x1="12" y1="20" x2="12" y2="4"></line>
              <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
            <span>Thống kê &amp; Truy vấn</span>
          </a>
        <?php else: ?>
          <a href="/login" class="sidebar-link <?= $isLogin ? 'active' : '' ?>" title="Đăng nhập quản trị">
            <svg class="sidebar-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
              <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <span>Đăng nhập quản trị</span>
          </a>
        <?php endif; ?>
      </nav>

      <div class="sidebar-footer-note">
        <div class="sidebar-footer-badge">
          <strong>SigLIP Multilingual</strong>
          <span>Nhóm 1 · KHMT 18-01 · v1.2.0</span>
        </div>
      </div>
    </aside>

    <div class="admin-main-col">
      <header class="admin-topbar site-header">
        <div class="admin-topbar-left">
          <button type="button" class="sidebar-toggle-btn" id="sidebar-toggle-btn" aria-label="Thu gọn hoặc mở thanh công cụ" aria-expanded="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <line x1="3" y1="6" x2="21" y2="6"></line>
              <line x1="3" y1="12" x2="15" y2="12"></line>
              <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
          </button>
          <div class="topbar-title-group">
            <span class="admin-topbar-title"><?= e((string) ($pageTitle ?? \App\Config\AppConfig::appName())) ?></span>
            <span class="topbar-subtitle">Kho ảnh tra cứu bằng mô tả tiếng Việt</span>
          </div>
        </div>

        <div class="admin-topbar-right">
          <button type="button" class="btn btn-secondary btn-sm tasl-tray-trigger" id="btn-open-tasl-drawer" aria-controls="tasl-drawer" aria-expanded="false">
            <span>Đã lưu ghi công</span>
            <span class="tasl-tray-badge" id="tasl-tray-count">0</span>
          </button>

          <?php if (!$isGallery): ?>
            <a href="/gallery" class="btn btn-primary btn-sm topbar-quick-cta">Tra cứu ảnh</a>
          <?php endif; ?>

          <?php if ($isAdmin): ?>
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
          <?php else: ?>
            <a href="/login" class="btn btn-secondary btn-sm">Đăng nhập quản trị</a>
          <?php endif; ?>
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
        <strong>Kho ảnh tra cứu bằng mô tả tiếng Việt</strong> · Học phần FIT4111 (Đề tài 21 — Nhóm 1) ·
        Mô hình AI: <code>google/siglip-base-patch16-256-multilingual</code> (Apache-2.0) ·
        Mọi ảnh hiển thị đều kèm tác giả, nguồn và giấy phép tái sử dụng chuẩn TASL.
      </footer>
    </div>
  </div>

  <!-- Phase B: Slide-Over Saved TASL Attribution Drawer -->
  <div id="tasl-drawer-backdrop" class="tasl-drawer-backdrop" hidden></div>
  <aside id="tasl-drawer" class="tasl-drawer" aria-label="Danh sách ảnh đã lưu để xuất ghi công TASL" hidden>
    <div class="tasl-drawer-head">
      <div>
        <h2>Ảnh đã lưu ghi công (<span id="tasl-drawer-total">0</span>)</h2>
        <p>Xuất nhanh danh sách tác giả, nguồn và giấy phép chuẩn Wikimedia TASL cho báo cáo hoặc slide.</p>
      </div>
      <button type="button" id="btn-close-tasl-drawer" class="sidebar-toggle-btn" aria-label="Đóng ngăn kéo">&times;</button>
    </div>

    <div id="tasl-drawer-list" class="tasl-drawer-list"></div>

    <div class="tasl-drawer-foot">
      <div class="inline-actions" style="margin-bottom:0.55rem;">
        <button type="button" id="btn-export-tasl-plain" class="btn btn-primary btn-sm">Sao chép Plain Text</button>
        <button type="button" id="btn-export-tasl-md" class="btn btn-accent btn-sm">Tải Markdown (.md)</button>
        <button type="button" id="btn-export-tasl-html" class="btn btn-secondary btn-sm">Tải HTML (.html)</button>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:0.5rem;">
        <span id="tasl-export-status" style="font-size:0.8rem;color:var(--iv-muted);"></span>
        <button type="button" id="btn-clear-tasl" class="btn btn-danger btn-sm">Xóa tất cả</button>
      </div>
    </div>
  </aside>

  <!-- Phase B: Fullscreen Image Lightbox Modal -->
  <div id="iv-lightbox" class="iv-lightbox" role="dialog" aria-modal="true" aria-label="Xem ảnh phóng to" hidden>
    <div class="iv-lightbox-backdrop" data-lightbox-close="1"></div>
    <div class="iv-lightbox-dialog">
      <button type="button" class="iv-lb-close" data-lightbox-close="1" aria-label="Đóng cửa sổ phóng to (Esc)">&times;</button>
      <button type="button" class="iv-lb-nav iv-lb-prev" id="iv-lb-prev" aria-label="Ảnh trước (&larr;)">&lsaquo;</button>
      <button type="button" class="iv-lb-nav iv-lb-next" id="iv-lb-next" aria-label="Ảnh kế tiếp (&rarr;)">&rsaquo;</button>

      <div class="iv-lb-stage">
        <img id="iv-lb-img" src="" alt="">
      </div>

      <div class="iv-lb-bar">
        <div class="iv-lb-meta">
          <strong id="iv-lb-title"></strong>
          <div id="iv-lb-sub" style="font-size:0.82rem;opacity:0.86;"></div>
        </div>
        <div class="inline-actions">
          <button type="button" id="iv-lb-save" class="btn btn-secondary btn-sm">+ Lưu ghi công</button>
          <button type="button" id="iv-lb-copy" class="btn btn-secondary btn-sm">Sao chép TASL</button>
          <a id="iv-lb-detail" class="btn btn-secondary btn-sm" href="#">Chi tiết</a>
          <a id="iv-lb-orig" class="btn btn-primary btn-sm" href="#" target="_blank" rel="noopener noreferrer">Ảnh gốc &nearr;</a>
        </div>
      </div>
    </div>
  </div>

  <script src="/assets/app.js?v=7"></script>
</body>
</html>
