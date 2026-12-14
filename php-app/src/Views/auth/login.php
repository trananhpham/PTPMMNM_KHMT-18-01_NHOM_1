<section class="panel" style="max-width:440px;margin:1.5rem auto;">
  <h1>Đăng nhập quản trị kho ảnh</h1>
  <p style="color:var(--iv-muted);font-size:0.92rem;">Dành cho người phụ trách tải ảnh, khai báo giấy phép, rà soát kết quả và dựng lại chỉ mục.</p>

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
    <button type="submit" class="btn btn-primary">Đăng nhập</button>
  </form>
</section>
