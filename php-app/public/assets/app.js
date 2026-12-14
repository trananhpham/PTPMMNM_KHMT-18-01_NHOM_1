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

  // Nút sao chép nhanh mã nhúng / URL
  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sel = btn.getAttribute('data-copy-target');
      var el = sel ? document.querySelector(sel) : null;
      if (!el) return;
      var text = el.value !== undefined ? el.value : el.textContent;
      if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(function () {
          var old = btn.textContent;
          btn.textContent = 'Đã sao chép!';
          setTimeout(function () { btn.textContent = old; }, 1600);
        });
      }
    });
  });
})();
