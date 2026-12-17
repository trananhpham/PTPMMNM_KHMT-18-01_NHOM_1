<?php
$days = (int) ($days ?? 30);
$todayStr = date('d/m/Y');
$rangeLabel = match ($days) {
    7 => '7 ngày gần nhất (' . date('d/m', strtotime('-6 days')) . ' – ' . $todayStr . ')',
    0 => 'Toàn bộ lịch sử (tổng hợp theo tuần)',
    default => '30 ngày gần nhất (' . date('d/m', strtotime('-29 days')) . ' – ' . $todayStr . ')',
};
$trendTitle = match ($days) {
    7 => 'Xu hướng tìm kiếm 7 ngày gần nhất',
    0 => 'Xu hướng tìm kiếm toàn bộ lịch sử (theo tuần)',
    default => 'Xu hướng tìm kiếm 30 ngày gần nhất',
};
$trendCount = max(1, count($dailyTrend ?? []));
$maxTrend = 1;
foreach (($dailyTrend ?? []) as $dayRow) {
    if ((int) ($dayRow['total'] ?? 0) > $maxTrend) {
        $maxTrend = (int) $dayRow['total'];
    }
}
$totalPublished = max(0, (int) ($totalPublished ?? 0));
$oriMeta = [
    'landscape' => ['label' => 'Ảnh ngang (Landscape)', 'count' => (int) ($orientationCounts['landscape'] ?? 0)],
    'portrait' => ['label' => 'Ảnh dọc (Portrait)', 'count' => (int) ($orientationCounts['portrait'] ?? 0)],
    'square' => ['label' => 'Ảnh vuông (Square)', 'count' => (int) ($orientationCounts['square'] ?? 0)],
];
?>

<section class="panel analytics-header-panel">
  <div class="analytics-header-row">
    <div>
      <div class="analytics-eyebrow">PHÂN TÍCH TRUY VẤN &amp; KHO ẢNH</div>
      <h1 style="margin:0.2rem 0 0.35rem;font-size:1.55rem;color:var(--iv-forest);">Thống kê &amp; Phân tích Truy vấn</h1>
      <p style="margin:0;color:var(--iv-muted);font-size:0.92rem;">
        Theo dõi hiệu quả tra cứu ngữ nghĩa tiếng Việt, độ trễ AI SigLIP, các chủ đề thiếu dữ liệu (0 kết quả) và phân bố <strong><?= $totalPublished ?> ảnh công bố</strong> (không lưu IP hay dữ liệu cá nhân).
      </p>
    </div>
    <div class="analytics-controls">
      <div class="analytics-range-pills" role="group" aria-label="Khoảng thời gian thống kê">
        <a href="/admin/analytics?days=7" class="btn btn-sm <?= $days === 7 ? 'btn-primary' : 'btn-secondary' ?>">7 ngày</a>
        <a href="/admin/analytics?days=30" class="btn btn-sm <?= $days === 30 ? 'btn-primary' : 'btn-secondary' ?>">30 ngày</a>
        <a href="/admin/analytics?days=0" class="btn btn-sm <?= $days === 0 ? 'btn-primary' : 'btn-secondary' ?>">Tất cả</a>
      </div>
      <a href="/admin/analytics/export?days=<?= (int) $days ?>" class="btn btn-accent btn-sm">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
          <polyline points="7 10 12 15 17 10"></polyline>
          <line x1="12" y1="15" x2="12" y2="3"></line>
        </svg>
        Xuất báo cáo CSV
      </a>
    </div>
  </div>
</section>

<?php if (!empty($analyticsWarning)): ?>
  <div class="alert alert-warning" role="alert"><?= e((string) $analyticsWarning) ?></div>
<?php endif; ?>

<!-- 4 Thẻ KPI chính -->
<section class="analytics-kpi-grid" aria-label="Chỉ số tổng quan tìm kiếm">
  <article class="panel analytics-kpi-card">
    <div class="analytics-kpi-label">Tổng lượt tìm kiếm</div>
    <div class="analytics-kpi-value"><?= number_format((int) ($summary['total_searches'] ?? 0)) ?></div>
    <div class="analytics-kpi-sub">
      <?= e($rangeLabel) ?> · <?= (int) ($summary['text_searches'] ?? 0) ?> chữ / <?= (int) ($summary['image_searches'] ?? 0) ?> ảnh
    </div>
  </article>

  <article class="panel analytics-kpi-card">
    <div class="analytics-kpi-label">Tỷ lệ tìm thấy kết quả</div>
    <div class="analytics-kpi-value"><?= number_format((float) ($summary['hit_rate_pct'] ?? 0), 1) ?>%</div>
    <div class="analytics-kpi-sub">
      <?= number_format((int) ($summary['with_results_count'] ?? 0)) ?> lượt có ít nhất 1 ảnh khớp
    </div>
  </article>

  <article class="panel analytics-kpi-card">
    <div class="analytics-kpi-label">Tỷ lệ truy vấn 0 kết quả</div>
    <div class="analytics-kpi-value"><?= number_format((float) ($summary['zero_rate_pct'] ?? 0), 1) ?>%</div>
    <div class="analytics-kpi-sub">
      <?= number_format((int) ($summary['zero_results_count'] ?? 0)) ?> lượt chưa tìm thấy ảnh phù hợp
    </div>
  </article>

  <article class="panel analytics-kpi-card">
    <div class="analytics-kpi-label">Độ trễ AI trung bình</div>
    <div class="analytics-kpi-value"><?= number_format((float) ($summary['avg_latency_ms'] ?? 0), 0) ?> <span class="analytics-kpi-unit">ms</span></div>
    <div class="analytics-kpi-sub">SigLIP Multilingual + BM25 Hybrid &amp; LRU Cache</div>
  </article>
</section>

<!-- Biểu đồ xu hướng động theo khoảng thời gian chọn (7 ngày / 30 ngày / Toàn bộ theo tuần) -->
<section class="panel" aria-labelledby="trend-heading">
  <div class="analytics-section-head">
    <div>
      <h2 id="trend-heading" style="margin:0;font-size:1.08rem;"><?= e($trendTitle) ?></h2>
      <p style="margin:0.2rem 0 0;font-size:0.84rem;color:var(--iv-muted);">
        So sánh tổng lượt tìm kiếm (xanh đậm Forest) và lượt 0 kết quả (nâu cam cảnh báo) trong <strong><?= e($rangeLabel) ?></strong>.
      </p>
    </div>
    <div class="analytics-legend">
      <span class="analytics-legend-item"><i class="legend-dot legend-hit"></i>Có kết quả</span>
      <span class="analytics-legend-item"><i class="legend-dot legend-zero"></i>0 kết quả</span>
    </div>
  </div>

  <div class="analytics-trend-chart <?= $trendCount > 16 ? 'is-dense' : '' ?>" style="--trend-cols:<?= (int) $trendCount ?>;" role="img" aria-label="<?= e($trendTitle) ?>">
    <?php foreach (($dailyTrend ?? []) as $idx => $day): ?>
      <?php
        $tot = (int) ($day['total'] ?? 0);
        $zero = (int) ($day['zero_count'] ?? 0);
        $hit = max(0, $tot - $zero);
        $totalPct = $tot > 0 ? max(8, (int) round(($tot / $maxTrend) * 100)) : 3;
        $zeroRatio = $tot > 0 ? (int) round(($zero / $tot) * 100) : 0;
        $hitRatio = max(0, 100 - $zeroRatio);
        $tip = sprintf('%s: %d lượt (%d có kết quả, %d không có kết quả)', (string) $day['date'], $tot, $hit, $zero);
        $showLabel = ($trendCount <= 16) || ($idx % 3 === 0) || ($idx === $trendCount - 1);
      ?>
      <div class="trend-col" title="<?= e($tip) ?>">
        <span class="trend-val"><?= ($tot > 0 && ($trendCount <= 16 || $tot >= max(2, (int) floor($maxTrend * 0.4)))) ? $tot : '' ?></span>
        <div class="trend-bar-track">
          <div class="trend-bar-stack <?= $tot === 0 ? 'is-empty' : '' ?>" style="height:<?= $totalPct ?>%;">
            <?php if ($zero > 0): ?>
              <span class="trend-seg-zero" style="height:<?= $zeroRatio ?>%;"></span>
            <?php endif; ?>
            <?php if ($hit > 0): ?>
              <span class="trend-seg-hit" style="height:<?= $hitRatio ?>%;"></span>
            <?php endif; ?>
          </div>
        </div>
        <span class="trend-label"><?= $showLabel ? e((string) $day['label']) : '&nbsp;' ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- Phân bố kho ảnh: theo Bộ sưu tập & theo Khổ ảnh -->
<section class="analytics-two-col">
  <article class="panel" aria-labelledby="dist-col-heading">
    <h2 id="dist-col-heading" style="margin:0 0 0.85rem;font-size:1.05rem;">Phân bố theo Bộ sưu tập (<?= $totalPublished ?> ảnh)</h2>
    <div class="analytics-bars">
      <?php foreach (($collectionDist ?? []) as $col): ?>
        <?php
          $cnt = (int) ($col['count'] ?? 0);
          $pct = $totalPublished > 0 ? round(($cnt / $totalPublished) * 100, 1) : 0.0;
        ?>
        <div class="dist-row">
          <div class="dist-row-head">
            <a href="/gallery?collection=<?= urlencode((string) $col['slug']) ?>" class="dist-link"><?= e((string) $col['name']) ?></a>
            <span class="dist-meta"><strong><?= $cnt ?></strong> ảnh (<?= $pct ?>%)</span>
          </div>
          <div class="dist-track">
            <div class="dist-fill" style="width:<?= min(100, max($cnt > 0 ? 3 : 0, (int) round($pct))) ?>%;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </article>

  <article class="panel" aria-labelledby="dist-ori-heading">
    <h2 id="dist-ori-heading" style="margin:0 0 0.85rem;font-size:1.05rem;">Phân bố theo Khổ ảnh (Orientation)</h2>
    <div class="analytics-bars">
      <?php foreach ($oriMeta as $oriKey => $meta): ?>
        <?php
          $cnt = $meta['count'];
          $pct = $totalPublished > 0 ? round(($cnt / $totalPublished) * 100, 1) : 0.0;
        ?>
        <div class="dist-row">
          <div class="dist-row-head">
            <a href="/gallery?orientation=<?= urlencode($oriKey) ?>" class="dist-link"><?= e($meta['label']) ?></a>
            <span class="dist-meta"><strong><?= $cnt ?></strong> ảnh (<?= $pct ?>%)</span>
          </div>
          <div class="dist-track">
            <div class="dist-fill dist-fill-moss" style="width:<?= min(100, max($cnt > 0 ? 3 : 0, (int) round($pct))) ?>%;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p style="margin:0.95rem 0 0;font-size:0.83rem;color:var(--iv-muted);">
      Bấm vào từng khổ ảnh để mở ngay danh sách ảnh tương ứng trên trang <a href="/gallery">Kho ảnh &amp; Tra cứu</a>.
    </p>
  </article>
</section>

<!-- 2 Bảng truy vấn: Top tìm nhiều nhất & Truy vấn 0 kết quả -->
<section class="analytics-two-col">
  <article class="panel" aria-labelledby="top-q-heading">
    <h2 id="top-q-heading" style="margin:0 0 0.75rem;font-size:1.05rem;">Top từ khóa tìm nhiều nhất</h2>
    <?php if (empty($topQueries)): ?>
      <p style="margin:0;color:var(--iv-muted);font-size:0.9rem;">Chưa có dữ liệu truy vấn trong khoảng thời gian này. Hãy thử tìm kiếm trên trang <a href="/gallery">Kho ảnh</a>.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width:46%;">Từ khóa / Mô tả</th>
              <th style="width:16%;">Lượt tìm</th>
              <th style="width:18%;">KQ TB</th>
              <th style="width:20%;">Kiểm chứng</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topQueries as $row): ?>
              <tr>
                <td><strong><?= e((string) $row['query_text']) ?></strong></td>
                <td><span class="badge"><?= (int) $row['count'] ?></span></td>
                <td><?= number_format((float) $row['avg_results'], 1) ?> ảnh</td>
                <td>
                  <a class="btn btn-secondary btn-sm" href="/gallery?q=<?= urlencode((string) $row['query_text']) ?>">Thử tìm &rarr;</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </article>

  <article class="panel" aria-labelledby="zero-q-heading">
    <h2 id="zero-q-heading" style="margin:0 0 0.75rem;font-size:1.05rem;">Truy vấn 0 kết quả (Cần bổ sung ảnh)</h2>
    <?php if (empty($zeroQueries)): ?>
      <p style="margin:0;color:var(--iv-muted);font-size:0.9rem;">Tuyệt vời! Chưa ghi nhận truy vấn nào trả về 0 kết quả trong khoảng thời gian này.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width:46%;">Từ khóa thiếu ảnh</th>
              <th style="width:16%;">Số lần</th>
              <th style="width:18%;">Gần nhất</th>
              <th style="width:20%;">Hành động</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($zeroQueries as $row): ?>
              <tr>
                <td><strong><?= e((string) $row['query_text']) ?></strong></td>
                <td><span class="badge badge-failed"><?= (int) $row['count'] ?></span></td>
                <td style="font-size:0.82rem;color:var(--iv-muted);"><?= e(substr((string) $row['last_searched_at'], 0, 16)) ?></td>
                <td>
                  <a class="btn btn-accent btn-sm" href="/admin/images/upload">+ Bổ sung</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </article>
</section>
