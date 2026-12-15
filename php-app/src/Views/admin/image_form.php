<?php
$isEdit = ($mode === 'edit' && is_array($image));
$action = $isEdit ? '/admin/images/' . urlencode((string) $image['id']) . '/edit' : '/admin/images/upload';
$returnTo = (string) ($_GET['return_to'] ?? '');
?>
<section class="panel" style="max-width:780px;margin:0 auto;">
  <h1><?= $isEdit ? 'Chỉnh sửa ảnh &amp; thông tin ghi công' : 'Tải ảnh mới vào kho' ?></h1>
  <p style="color:var(--iv-muted);font-size:0.92rem;">
    Mọi ảnh trong kho bắt buộc có đủ <strong>tên ảnh, tác giả, nguồn và giấy phép</strong> theo chuẩn ghi công.
  </p>

  <?php if ($isEdit): ?>
    <div style="margin-bottom:1rem;display:flex;gap:1rem;align-items:center;flex-wrap:wrap;">
      <img src="<?= e(absolute_url((string) $image['thumb_path'])) ?>" alt="<?= e((string) $image['title']) ?>" style="width:160px;height:120px;object-fit:cover;border-radius:8px;border:1px solid var(--iv-border);">
      <div>
        <div><strong>Mã ảnh:</strong> <code><?= e((string) $image['id']) ?></code></div>
        <div><strong>Trạng thái chỉ mục:</strong> <span class="badge badge-<?= e((string) $image['index_status']) ?>"><?= e((string) $image['index_status']) ?></span></div>
        <div style="margin-top:0.35rem;"><a href="<?= e(absolute_url((string) $image['file_path'])) ?>" target="_blank" rel="noopener noreferrer">Mở tệp ảnh gốc</a></div>
      </div>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:0.9rem;" data-loading-text="Đang lưu ảnh và đồng bộ chỉ mục SigLIP..." data-status-target="form-live-status">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <?php if ($returnTo !== ''): ?>
      <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
    <?php endif; ?>

    <?php if (!$isEdit): ?>
      <div class="form-group">
        <label for="image_file">Tệp ảnh (JPEG, PNG, WebP — tối đa <?= e((string) $maxMb) ?> MB) *</label>
        <input id="image_file" type="file" name="image_file" accept="image/jpeg,image/png,image/webp" required>
      </div>

      <!-- Phase A: AI Zero-Shot Auto-Tagging & Collection Suggestion -->
      <div id="ai-autotag-box" class="ai-autotag-box" hidden>
        <img id="ai-autotag-preview" src="" alt="Xem trước ảnh tải lên">
        <div class="ai-autotag-body">
          <div class="inline-actions">
            <button type="button" id="btn-ai-suggest-tags" class="btn btn-accent btn-sm" data-csrf="<?= e(csrf_token()) ?>">
              AI gợi ý Bộ sưu tập &amp; Từ khóa (SigLIP)
            </button>
            <span id="ai-autotag-status" style="font-size:0.83rem;color:var(--iv-muted);"></span>
          </div>
          <div id="ai-tag-chips" class="quick-chips" style="margin-top:0.55rem;" hidden></div>
        </div>
      </div>
    <?php endif; ?>

    <div class="form-group">
      <label for="title">Tên ảnh *</label>
      <input id="title" type="text" name="title" required value="<?= e((string) ($image['title'] ?? '')) ?>" placeholder="Ví dụ: Phòng thực hành máy tính A3 có bảng trắng">
    </div>

    <div class="form-group">
      <label for="collection_id">Bộ sưu tập *</label>
      <select id="collection_id" name="collection_id" required>
        <option value="">-- Chọn bộ sưu tập --</option>
        <?php foreach ($collections as $c): ?>
          <option value="<?= e((string) $c['id']) ?>" <?= (($image['collection_id'] ?? '') === $c['id']) ? 'selected' : '' ?>>
            <?= e((string) $c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="description_tags">Mô tả bổ sung / Metadata (tùy chọn — dùng hỗ trợ rà soát &amp; lập chỉ mục Hybrid)</label>
      <textarea id="description_tags" name="description_tags" placeholder="Ví dụ: dãy máy tính để bàn, bảng trắng treo tường, phòng học tin học"><?= e((string) ($image['description_tags'] ?? '')) ?></textarea>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem;">
      <div class="form-group">
        <label for="author_name">Tác giả *</label>
        <input id="author_name" type="text" name="author_name" required value="<?= e((string) ($image['author_name'] ?? '')) ?>" placeholder="Ví dụ: Nguyễn Văn A (Nhóm 21)">
      </div>
      <div class="form-group">
        <label for="license_code">Giấy phép / Quyền sử dụng *</label>
        <select id="license_code" name="license_code" required>
          <?php $selLic = (string) ($image['license_code'] ?? 'CC-BY-4.0'); ?>
          <?php foreach ($licenses as $code => $meta): ?>
            <option value="<?= e($code) ?>" <?= $selLic === $code ? 'selected' : '' ?>>
              <?= e($code . ' — ' . $meta['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label for="source_url">Nguồn ảnh (URL Wikimedia hoặc mô tả địa điểm tự chụp) *</label>
      <input id="source_url" type="text" name="source_url" required value="<?= e((string) ($image['source_url'] ?? '')) ?>" placeholder="Ví dụ: Tự chụp tại phòng máy tầng 3 hoặc https://commons.wikimedia.org/wiki/File:...">
    </div>

    <div class="form-group">
      <label for="license_url">Đường dẫn chi tiết giấy phép (để trống sẽ tự điền theo mã giấy phép)</label>
      <input id="license_url" type="url" name="license_url" value="<?= e((string) ($image['license_url'] ?? '')) ?>" placeholder="https://creativecommons.org/licenses/by/4.0/">
    </div>

    <div class="form-group">
      <label for="attribution_note">Ghi chú tái sử dụng / ghi công</label>
      <input id="attribution_note" type="text" name="attribution_note" value="<?= e((string) ($image['attribution_note'] ?? '')) ?>" placeholder="Ghi tên tác giả và đường dẫn nguồn khi sử dụng lại">
    </div>

    <div class="form-group">
      <label for="status">Trạng thái hiển thị</label>
      <?php $selStatus = (string) ($image['status'] ?? 'published'); ?>
      <select id="status" name="status">
        <option value="published" <?= $selStatus === 'published' ? 'selected' : '' ?>>Công bố (xuất hiện khi tìm kiếm và nhúng)</option>
        <option value="hidden" <?= $selStatus === 'hidden' ? 'selected' : '' ?>>Ẩn (không xuất hiện trong kết quả tìm kiếm)</option>
      </select>
    </div>

    <div id="form-live-status" class="sr-status" role="status" aria-live="polite" hidden></div>

    <div class="inline-actions" style="margin-top:0.5rem;">
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Lưu thay đổi &amp; đồng bộ chỉ mục' : 'Tải lên &amp; lập chỉ mục' ?></button>
      <a href="<?= e($returnTo !== '' ? $returnTo : '/admin/images') ?>" class="btn btn-secondary">Hủy</a>
    </div>
  </form>
</section>
