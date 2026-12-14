<section class="panel">
  <h1>Quản lý bộ sưu tập ảnh</h1>
  <form method="post" action="/admin/collections/create" style="display:grid;grid-template-columns:1fr 1.5fr auto auto;gap:0.75rem;align-items:end;">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <div class="form-group">
      <label for="col-name">Tên bộ sưu tập *</label>
      <input id="col-name" type="text" name="name" required placeholder="Ví dụ: Cơ sở vật chất trường học">
    </div>
    <div class="form-group">
      <label for="col-desc">Mô tả ngắn</label>
      <input id="col-desc" type="text" name="description" placeholder="Ảnh phòng máy, giảng đường, thư viện...">
    </div>
    <div class="form-group">
      <label for="col-pub">Hiển thị công khai</label>
      <select id="col-pub" name="is_public">
        <option value="1" selected>Công khai</option>
        <option value="0">Nội bộ</option>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Thêm bộ sưu tập</button>
  </form>
</section>

<section class="panel">
  <h2>Danh sách bộ sưu tập (<?= count($collections) ?>)</h2>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Tên bộ sưu tập</th>
          <th>Slug</th>
          <th>Mô tả</th>
          <th>Số ảnh</th>
          <th>Trạng thái</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($collections as $c): ?>
          <tr>
            <td><strong><?= e((string) $c['name']) ?></strong></td>
            <td><code><?= e((string) $c['slug']) ?></code></td>
            <td><?= e((string) ($c['description'] ?? '')) ?></td>
            <td><?= (int) ($imageCounts[(string) $c['id']] ?? 0) ?></td>
            <td>
              <span class="badge <?= !empty($c['is_public']) ? 'badge-published' : 'badge-hidden' ?>">
                <?= !empty($c['is_public']) ? 'Công khai' : 'Nội bộ' ?>
              </span>
            </td>
            <td class="inline-actions">
              <a class="btn btn-secondary btn-sm" href="/?collection=<?= urlencode((string) $c['slug']) ?>">Xem ảnh</a>
              <a class="btn btn-secondary btn-sm" href="/embed/code?collection=<?= urlencode((string) $c['slug']) ?>">Lấy mã nhúng</a>
              <form method="post" action="/admin/collections/<?= urlencode((string) $c['id']) ?>/delete" class="inline-form" onsubmit="return confirm('Xóa bộ sưu tập này?');">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
