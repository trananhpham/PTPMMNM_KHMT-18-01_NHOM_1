(function () {
  // Hiển thị thông báo bằng chữ khi gửi biểu mẫu tìm kiếm hoặc lập chỉ mục
  document.querySelectorAll('form[data-loading-text]').forEach(function (form) {
    form.addEventListener('submit', function () {
      var msg = form.getAttribute('data-loading-text') || 'Đang xử lý...';
      var targetId = form.getAttribute('data-status-target');
      var statusEl = targetId ? document.getElementById(targetId) : null;
      if (statusEl) {
        statusEl.textContent = msg;
        statusEl.hidden = false;
      }
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn && !submitBtn.disabled) {
        submitBtn.dataset.origText = submitBtn.textContent;
        submitBtn.textContent = 'Đang xử lý...';
      }
    });
  });

  // Phím tắt '/' đưa con trỏ vào ô tìm kiếm mô tả tiếng Việt
  document.addEventListener('keydown', function (ev) {
    if (ev.key === '/' && document.activeElement) {
      var tag = document.activeElement.tagName.toLowerCase();
      if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
        var searchInput = document.getElementById('search-query');
        if (searchInput) {
          ev.preventDefault();
          searchInput.focus();
        }
      }
    }
  });

  function copyTextWithFeedback(btn, text) {
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Đã sao chép!';
      setTimeout(function () { btn.textContent = old; }, 1600);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {
        fallbackCopy(text, done);
      });
    } else {
      fallbackCopy(text, done);
    }
  }

  function fallbackCopy(text, cb) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    cb();
  }

  // Nút sao chép nhanh mã nhúng / URL
  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sel = btn.getAttribute('data-copy-target');
      var el = sel ? document.querySelector(sel) : null;
      if (!el) return;
      var text = el.value !== undefined ? el.value : el.textContent;
      copyTextWithFeedback(btn, text);
    });
  });

  // Nút sao chép ghi công TASL 1 chạm (Plain / HTML / Markdown)
  document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy-text') || '';
      if (!text) return;
      copyTextWithFeedback(btn, text);
    });
  });

  // Thanh công cụ Sidebar cho khu vực Quản trị (thu gọn desktop + ngăn kéo mobile)
  var toggleBtn = document.getElementById('sidebar-toggle-btn');
  var backdrop = document.getElementById('admin-backdrop');
  if (toggleBtn && document.body.classList.contains('admin-body')) {
    var storageKey = 'iv_admin_sidebar_collapsed';
    if (window.innerWidth > 960 && localStorage.getItem(storageKey) === '1') {
      document.body.classList.add('sidebar-collapsed');
      toggleBtn.setAttribute('aria-expanded', 'false');
    }

    function closeMobileSidebar() {
      document.body.classList.remove('sidebar-mobile-open');
      if (backdrop) backdrop.hidden = true;
      toggleBtn.setAttribute('aria-expanded', 'false');
    }

    toggleBtn.addEventListener('click', function () {
      if (window.innerWidth <= 960) {
        var open = !document.body.classList.contains('sidebar-mobile-open');
        document.body.classList.toggle('sidebar-mobile-open', open);
        if (backdrop) backdrop.hidden = !open;
        toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      } else {
        var collapsed = !document.body.classList.contains('sidebar-collapsed');
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        localStorage.setItem(storageKey, collapsed ? '1' : '0');
        toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      }
    });

    if (backdrop) {
      backdrop.addEventListener('click', closeMobileSidebar);
    }
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && document.body.classList.contains('sidebar-mobile-open')) {
        closeMobileSidebar();
      }
    });
  }
})();
