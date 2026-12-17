<section class="panel">
  <h1>Nhúng thư viện ảnh sang trang web khác</h1>
  <p style="color:var(--iv-muted);">
    Chọn bộ sưu tập hoặc câu mô tả mẫu để tạo mã nhúng. Trên trang nhúng, người xem vẫn nhập được mô tả tiếng Việt, mở được tệp ảnh gốc và thấy đầy đủ <strong>tác giả, nguồn, giấy phép</strong> của từng tệp.
  </p>

  <form method="get" action="/embed/code" style="display:grid;grid-template-columns:1fr 1fr 1.35fr 100px auto;gap:0.75rem;align-items:end;">
    <div class="form-group">
      <label for="gen-col">Bộ sưu tập</label>
      <select id="gen-col" name="collection">
        <option value="">Tất cả bộ sưu tập</option>
        <?php foreach ($collections as $c): ?>
          <option value="<?= e((string) $c['slug']) ?>" <?= $selectedSlug === $c['slug'] ? 'selected' : '' ?>>
            <?= e((string) $c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="gen-orientation">Khổ ảnh mặc định</label>
      <select id="gen-orientation" name="orientation">
        <option value="">Tất cả khổ ảnh</option>
        <option value="landscape" <?= ($selectedOrientation ?? '') === 'landscape' ? 'selected' : '' ?>>Ảnh ngang</option>
        <option value="portrait" <?= ($selectedOrientation ?? '') === 'portrait' ? 'selected' : '' ?>>Ảnh dọc</option>
        <option value="square" <?= ($selectedOrientation ?? '') === 'square' ? 'selected' : '' ?>>Ảnh vuông</option>
      </select>
    </div>
    <div class="form-group">
      <label for="gen-q">Câu mô tả khởi tạo (tùy chọn)</label>
      <input id="gen-q" type="text" name="q" value="<?= e($sampleQuery) ?>" placeholder="phòng máy có bảng trắng">
    </div>
    <div class="form-group">
      <label for="gen-limit">Số kết quả</label>
      <input id="gen-limit" type="number" name="limit" min="1" max="30" value="<?= (int) $limit ?>">
    </div>
    <button type="submit" class="btn btn-primary">Cập nhật mã nhúng</button>
  </form>
</section>

<section class="panel">
  <h2 style="font-size:1.05rem;">1. Mã nhúng Iframe (dán vào trang HTML bất kỳ)</h2>
  <?php $iframeCode = '<iframe src="' . $embedUrl . '" title="Thư viện ảnh tra cứu tiếng Việt" style="width:100%;min-height:620px;border:1px solid #d8e1ea;border-radius:10px;" loading="lazy"></iframe>'; ?>
  <textarea id="iframe-snippet" readonly style="font-family:ui-monospace,Consolas,monospace;font-size:0.85rem;"><?= e($iframeCode) ?></textarea>
  <div style="margin-top:0.5rem;" class="inline-actions">
    <button type="button" class="btn btn-secondary btn-sm" data-copy-target="#iframe-snippet">Sao chép mã nhúng</button>
    <a class="btn btn-secondary btn-sm" href="<?= e($embedUrl) ?>" target="_blank" rel="noopener noreferrer">Mở trực tiếp trang nhúng</a>
  </div>

  <h2 style="font-size:1.05rem;margin-top:1.25rem;">2. Đường dẫn Public API JSON (đã bật CORS)</h2>
  <pre class="code-block">GET <?= e($apiUrl) ?></pre>
</section>

<section class="panel">
  <h2 style="font-size:1.05rem;">Xem trước trực tiếp khung nhúng</h2>
  <iframe src="<?= e($embedUrl) ?>" title="Xem trước thư viện ảnh nhúng" style="width:100%;min-height:560px;border:1px solid var(--iv-border);border-radius:10px;"></iframe>
</section>
