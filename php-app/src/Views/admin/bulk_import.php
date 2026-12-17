<section class="panel" style="max-width:860px;margin:0 auto;">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
    <div>
      <h1 style="margin:0;font-size:1.35rem;">Nhập ảnh hàng loạt (ZIP + CSV)</h1>
      <p style="margin:0.25rem 0 0;color:var(--iv-muted);font-size:0.9rem;">
        Tải lên một tệp <code>.zip</code> chứa tệp <code>metadata.csv</code> cùng các tệp ảnh (JPEG/PNG/WebP). Hệ thống tự kiểm tra MIME thực, chống trùng SHA-256, bắt buộc đủ ghi công TASL và lập chỉ mục SigLIP tự động.
      </p>
    </div>
    <a href="/admin/images" class="btn btn-secondary btn-sm">&larr; Danh sách ảnh</a>
  </div>

  <?php if (is_array($report)): ?>
    <div class="alert <?= $report['failed'] > 0 ? 'alert-warning' : 'alert-success' ?>" style="margin-top:1rem;">
      <strong>Hoàn tất nhập hàng loạt:</strong>
      Thêm mới <strong><?= (int) $report['imported'] ?></strong> ảnh
      (đã lập chỉ mục AI: <strong><?= (int) $report['indexed'] ?></strong>),
      bỏ qua trùng lặp: <strong><?= (int) $report['skipped'] ?></strong>,
      lỗi: <strong><?= (int) $report['failed'] ?></strong>.
      <?php if (!empty($report['messages'])): ?>
        <ul style="margin:0.5rem 0 0 1.2rem;font-size:0.86rem;">
          <?php foreach (array_slice($report['messages'], 0, 20) as $msg): ?>
            <li><?= e((string) $msg) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/images/bulk-import" enctype="multipart/form-data" style="margin-top:1rem;display:flex;flex-direction:column;gap:0.9rem;" data-loading-text="Đang giải nén, kiểm tra ghi công TASL và lập chỉ mục SigLIP..." data-status-target="bulk-live-status">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

    <div class="form-group">
      <label for="bulk-col">Bộ sưu tập mặc định (dùng khi dòng CSV không ghi <code>collection_slug</code>)</label>
      <select id="bulk-col" name="default_collection_id">
        <option value="">— Tự lấy theo cột collection_slug trong CSV —</option>
        <?php foreach ($collections as $c): ?>
          <option value="<?= e((string) $c['id']) ?>"><?= e((string) $c['name']) ?> (<?= e((string) $c['slug']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="bulk-zip">Tệp nén <code>.zip</code> chứa <code>metadata.csv</code> và các tệp ảnh *</label>
      <input id="bulk-zip" type="file" name="bundle_zip" accept=".zip,application/zip" required>
    </div>

    <div class="inline-actions">
      <button type="submit" class="btn btn-primary">Bắt đầu nhập hàng loạt</button>
      <a href="/admin/images" class="btn btn-secondary">Hủy</a>
    </div>
  </form>

  <div id="bulk-live-status" class="sr-status" role="status" aria-live="polite" hidden></div>

  <div style="margin-top:1.25rem;padding:0.95rem 1rem;background:var(--iv-bg);border:1px solid var(--iv-border);border-radius:14px;font-size:0.86rem;">
    <strong>Cấu trúc cột chuẩn của <code>metadata.csv</code> (giống <code>data/metadata.csv</code>):</strong>
    <pre style="overflow:auto;margin:0.55rem 0 0;padding:0.75rem 0.9rem;background:#FFFFFF;border:1px solid var(--iv-border);border-radius:10px;font-family:var(--iv-font-mono);font-size:0.8rem;">filename,collection_slug,collection_name,title,description_tags,author_name,source_url,license_code,license_url,attribution_note,status
sample1.jpg,phong-may-va-lop-hoc,Phòng máy tính và Lớp học,Phòng máy A1,"phòng máy, bảng trắng",Nguyễn Văn A,https://commons.wikimedia.org/wiki/File:Sample.jpg,CC-BY-4.0,https://creativecommons.org/licenses/by/4.0/,Ghi công tác giả,published</pre>
  </div>
</section>
