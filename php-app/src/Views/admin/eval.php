<section class="panel">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
    <div>
      <h1 style="margin:0;font-size:1.35rem;">Rà soát kết quả tìm kiếm (Truy vấn 1 &amp; 2 thuộc tính)</h1>
      <p style="margin:0.25rem 0 0;color:var(--iv-muted);font-size:0.92rem;">
        Đưa các mô tả tiếng Việt thử nghiệm vào hệ thống, kiểm tra vị trí ảnh đúng tham chiếu và đối chiếu ảnh chỉ khớp một thuộc tính.
      </p>
    </div>

    <div class="inline-actions">
      <a class="btn btn-primary" href="/admin/eval?run=1&mode=<?= urlencode($mode) ?>">Chạy tất cả mô tả thử</a>
      <form method="post" action="/admin/reindex-all" class="inline-form" data-loading-text="Đang dựng lại toàn bộ chỉ mục SigLIP..." data-status-target="eval-live-status">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="return_to" value="/admin/eval?run=1&mode=<?= e($mode) ?>">
        <button type="submit" class="btn btn-accent">Dựng lại chỉ mục (Re-index)</button>
      </form>
    </div>
  </div>

  <div id="eval-live-status" class="sr-status" role="status" aria-live="polite" hidden></div>

  <form method="get" action="/admin/eval" style="display:flex;gap:0.75rem;align-items:end;margin-top:0.9rem;flex-wrap:wrap;">
    <input type="hidden" name="run" value="1">
    <div class="form-group">
      <label for="eval-mode">Chế độ xếp hạng SigLIP</label>
      <select id="eval-mode" name="mode">
        <option value="hybrid" <?= $mode === 'hybrid' ? 'selected' : '' ?>>Hybrid (Thị giác SigLIP + Metadata cân bằng)</option>
        <option value="vision_only" <?= $mode === 'vision_only' ? 'selected' : '' ?>>Thuần thị giác (Vision-only 100%)</option>
        <option value="meta_only" <?= $mode === 'meta_only' ? 'selected' : '' ?>>Thuần metadata (Meta-only)</option>
      </select>
    </div>
    <button type="submit" class="btn btn-secondary">Chạy theo chế độ này</button>
  </form>
</section>

<?php if ($evalError !== null): ?>
  <div class="alert alert-error" role="alert"><strong>Lỗi đánh giá:</strong> <?= e($evalError) ?></div>
<?php endif; ?>

<?php if (!empty($evalResults)): ?>
  <section class="stat-grid" aria-label="Tổng hợp chỉ số 1 thuộc tính và 2 thuộc tính">
    <?php foreach (['1_attr' => 'Truy vấn 1 thuộc tính', '2_attr' => 'Truy vấn 2 thuộc tính'] as $k => $title): ?>
      <?php
        $b = $summary[$k];
        $n = (int) $b['count'];
        $top1Pct = $n > 0 ? round(($b['top1'] / $n) * 100, 1) : 0;
        $top3Pct = $n > 0 ? round(($b['top3'] / $n) * 100, 1) : 0;
        $mrr = $n > 0 ? round($b['mrr_sum'] / $n, 3) : 0;
      ?>
      <div class="stat-box">
        <div class="stat-label"><?= e($title) ?> (<?= $n ?> câu)</div>
        <div class="stat-value">Top-1: <?= $b['top1'] ?>/<?= $n ?> (<?= $top1Pct ?>%)</div>
        <div style="font-size:0.86rem;color:var(--iv-muted);margin-top:0.3rem;">
          Top-3: <?= $b['top3'] ?>/<?= $n ?> (<?= $top3Pct ?>%) · MRR: <strong><?= number_format($mrr, 3) ?></strong>
          <?php if ($b['has_partial'] > 0): ?>
            <br>Đứng trước ảnh chỉ khớp 1 phần: <strong><?= $b['beat_partial'] ?>/<?= $b['has_partial'] ?></strong>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php foreach ($evalResults as $res): ?>
  <?php $q = $res['query']; ?>
  <section class="panel">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:0.5rem;">
      <div>
        <h2 style="margin:0;font-size:1.08rem;">
          "<?= e((string) $q['query_text']) ?>"
          <span class="badge"><?= (int) $q['attribute_count'] ?> thuộc tính</span>
        </h2>
        <div style="font-size:0.85rem;color:var(--iv-muted);margin-top:0.2rem;">
          Người viết mô tả: <strong><?= e((string) ($q['author_group'] ?? '')) ?></strong> · Thời gian xử lý: <?= (int) $res['latency_ms'] ?> ms
          <?php if (!empty($q['notes'])): ?> · <?= e((string) $q['notes']) ?><?php endif; ?>
        </div>
      </div>
      <div class="inline-actions">
        <span class="badge <?= ($res['best_exact_rank'] === 1) ? 'badge-exact' : 'badge-partial' ?>">
          Ảnh đúng ở vị trí: <?= $res['best_exact_rank'] !== null ? '#' . (int) $res['best_exact_rank'] : 'Không tìm thấy' ?>
        </span>
        <?php if ($res['beats_partial'] !== null): ?>
          <span class="badge <?= $res['beats_partial'] ? 'badge-exact' : 'badge-failed' ?>">
            <?= $res['beats_partial'] ? 'Đạt: Đứng trước ảnh khớp 1 thuộc tính' : 'Chưa đạt: Đứng sau ảnh khớp 1 thuộc tính' ?>
          </span>
        <?php endif; ?>
      </div>
    </div>

    <div class="table-wrap" style="margin-top:0.8rem;">
      <table class="data-table">
        <thead>
          <tr>
            <th>Hạng</th>
            <th>Ảnh</th>
            <th>Tên ảnh &amp; Ghi công</th>
            <th>Phân loại đối chiếu</th>
            <th>Điểm tổng</th>
            <th>Thị giác / Metadata</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($res['rows'] as $row): ?>
            <?php $img = $row['image']; ?>
            <tr>
              <td><strong>#<?= (int) $row['rank'] ?></strong></td>
              <td><img class="mini-thumb" src="<?= e(absolute_url((string) $img['thumb_path'])) ?>" alt="<?= e((string) $img['title']) ?>"></td>
              <td>
                <a href="/image/<?= urlencode((string) $img['id']) ?>"><strong><?= e((string) $img['title']) ?></strong></a>
                <div style="font-size:0.8rem;color:var(--iv-muted);"><?= e((string) $img['author_name']) ?> · <?= e((string) $img['license_code']) ?></div>
              </td>
              <td>
                <?php if ($row['label'] === 'exact'): ?>
                  <span class="badge badge-exact">Ảnh đúng (khớp đủ)</span>
                <?php elseif ($row['label'] === 'partial'): ?>
                  <span class="badge badge-partial">Chỉ khớp 1 thuộc tính</span>
                <?php else: ?>
                  <span class="badge">Ảnh khác</span>
                <?php endif; ?>
              </td>
              <td><strong><?= number_format((float) $row['score'], 4) ?></strong></td>
              <td style="font-size:0.83rem;color:var(--iv-muted);">
                Vision: <?= number_format((float) $row['vision_score'], 4) ?>
                <?php if ($row['meta_score'] !== null): ?>
                  <br>Meta: <?= number_format((float) $row['meta_score'], 4) ?>
                <?php endif; ?>
              </td>
              <td>
                <a class="btn btn-secondary btn-sm" href="/admin/images/<?= urlencode((string) $img['id']) ?>/edit?return_to=<?= urlencode('/admin/eval?query_id=' . $q['id'] . '&mode=' . $mode) ?>">Sửa metadata</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endforeach; ?>

<section class="panel">
  <h2 style="font-size:1.08rem;">Danh sách mô tả thử đã lưu (<?= count($queries) ?>)</h2>
  <?php if (empty($queries)): ?>
    <p style="color:var(--iv-muted);">Chưa có mô tả kiểm thử nào.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Câu mô tả tiếng Việt</th>
            <th>Số thuộc tính</th>
            <th>Nhóm viết mô tả</th>
            <th>Ảnh đúng / Khớp 1 phần</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($queries as $q): ?>
            <tr>
              <td><strong><?= e((string) $q['query_text']) ?></strong></td>
              <td><span class="badge"><?= (int) $q['attribute_count'] ?> thuộc tính</span></td>
              <td><?= e((string) ($q['author_group'] ?? '')) ?></td>
              <td><?= count($q['exact_image_ids'] ?? []) ?> ảnh đúng · <?= count($q['partial_image_ids'] ?? []) ?> ảnh khớp 1 phần</td>
              <td class="inline-actions">
                <a class="btn btn-primary btn-sm" href="/admin/eval?query_id=<?= urlencode((string) $q['id']) ?>&mode=<?= urlencode($mode) ?>">Kiểm tra ngay</a>
                <form method="post" action="/admin/eval/queries/<?= urlencode((string) $q['id']) ?>/delete" class="inline-form" onsubmit="return confirm('Xóa mô tả thử này?');">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="panel">
  <h2 style="font-size:1.08rem;">Thêm mô tả thử nghiệm mới</h2>
  <form method="post" action="/admin/eval/queries" style="display:flex;flex-direction:column;gap:0.85rem;">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:0.75rem;">
      <div class="form-group">
        <label for="eq-text">Câu mô tả tiếng Việt *</label>
        <input id="eq-text" type="text" name="query_text" required placeholder="Ví dụ: phòng máy có bảng trắng">
      </div>
      <div class="form-group">
        <label for="eq-attr">Phân loại thuộc tính *</label>
        <select id="eq-attr" name="attribute_count">
          <option value="1">1 thuộc tính</option>
          <option value="2" selected>2 thuộc tính</option>
        </select>
      </div>
      <div class="form-group">
        <label for="eq-author">Nhóm viết mô tả *</label>
        <input id="eq-author" type="text" name="author_group" required value="Nhóm bạn đối chiếu">
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.85rem;">
      <div class="form-group">
        <label for="eq-exact">Chọn ảnh ĐÚNG tham chiếu (giữ Ctrl/Cmd chọn nhiều) *</label>
        <select id="eq-exact" name="exact_image_ids[]" multiple size="5" required>
          <?php foreach ($allImages as $img): ?>
            <option value="<?= e((string) $img['id']) ?>"><?= e((string) $img['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="eq-partial">Chọn ảnh chỉ khớp 1 thuộc tính để đối chiếu (tùy chọn)</label>
        <select id="eq-partial" name="partial_image_ids[]" multiple size="5">
          <?php foreach ($allImages as $img): ?>
            <option value="<?= e((string) $img['id']) ?>"><?= e((string) $img['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label for="eq-notes">Ghi chú kiểm thử</label>
      <input id="eq-notes" type="text" name="notes" placeholder="Ví dụ: Ảnh đúng phải đứng trước phòng máy không bảng và phòng học không máy tính">
    </div>

    <div>
      <button type="submit" class="btn btn-primary">Lưu mô tả thử</button>
    </div>
  </form>
</section>
