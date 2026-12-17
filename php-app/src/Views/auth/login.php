<section class="panel" style="max-width:440px;margin:2rem auto;border-top:4px solid var(--iv-primary);">
  <div style="display:flex;align-items:center;gap:0.7rem;margin-bottom:0.75rem;">
    <span class="brand-emblem" aria-hidden="true">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
      </svg>
    </span>
    <div>
      <h1 style="margin:0;font-size:1.25rem;color:var(--iv-navy);">Đăng nhập quản trị kho ảnh</h1>
      <div style="font-size:0.82rem;color:var(--iv-muted);">Khu vực điều hành FIT4111 · Đề tài 21</div>
    </div>
  </div>
  <p style="color:var(--iv-muted);font-size:0.9rem;margin-top:0;">Dành cho người phụ trách tải ảnh, khai báo giấy phép, nhập hàng loạt, rà soát kết quả và dựng lại chỉ mục.</p>

  <form method="post" action="/login" style="display:flex;flex-direction:column;gap:0.9rem;">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <div class="form-group">
      <label for="username">Tên đăng nhập</label>
      <input id="username" type="text" name="username" required autofocus autocomplete="username" placeholder="admin">
    </div>
    <div class="form-group">
      <label for="password">Mật khẩu</label>
      <input id="password" type="password" name="password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary">Đăng nhập quản trị</button>
  </form>
</section>
