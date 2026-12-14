<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\IndexSyncService;
use App\Services\PythonClientService;

/**
 * Chức năng 4: Rà soát kết quả trên bộ mô tả thử (1 thuộc tính & 2 thuộc tính),
 * đối chiếu ảnh khớp đủ thuộc tính với ảnh chỉ khớp 1 thuộc tính, sửa metadata & re-index.
 */
final class EvalController
{
    public function __construct(
        private RepositoryFactory $repos,
        private PythonClientService $python,
        private IndexSyncService $sync
    ) {
    }

    private function requireAdmin(): void
    {
        if (!is_admin()) {
            flash('error', 'Vui lòng đăng nhập quản trị để sử dụng công cụ rà soát kết quả.');
            redirect('/login');
        }
    }

    public function index(): void
    {
        $this->requireAdmin();
        $mode = (string) ($_GET['mode'] ?? 'hybrid');
        if (!in_array($mode, ['hybrid', 'vision_only', 'meta_only'], true)) {
            $mode = 'hybrid';
        }
        $runAll = (($_GET['run'] ?? '') === '1');
        $singleQueryId = trim((string) ($_GET['query_id'] ?? ''));

        $queries = $this->repos->evalQueries->allWithTargets();
        $allImages = $this->repos->images->list(['status' => 'published'], true);
        $imgById = [];
        $candidateIds = [];
        foreach ($allImages as $img) {
            $id = (string) $img['id'];
            $imgById[$id] = $img;
            $candidateIds[] = $id;
        }

        $evalError = null;
        $evalResults = [];
        $summary = [
            '1_attr' => ['count' => 0, 'top1' => 0, 'top3' => 0, 'mrr_sum' => 0.0, 'beat_partial' => 0, 'has_partial' => 0],
            '2_attr' => ['count' => 0, 'top1' => 0, 'top3' => 0, 'mrr_sum' => 0.0, 'beat_partial' => 0, 'has_partial' => 0],
        ];

        if (($runAll || $singleQueryId !== '') && !empty($queries)) {
            $this->sync->ensurePythonVectorsLoaded();

            foreach ($queries as $q) {
                $qid = (string) $q['id'];
                if (!$runAll && $singleQueryId !== $qid) {
                    continue;
                }

                $res = $this->python->search(
                    (string) $q['query_text'],
                    $candidateIds,
                    min(200, max(20, count($candidateIds))),
                    $mode,
                    AppConfig::hybridAlpha(),
                    false
                );

                if (!$res['ok'] || !is_array($res['data'])) {
                    $evalError = (string) ($res['error'] ?? 'Dịch vụ Python không phản hồi khi đánh giá.');
                    break;
                }

                $ranked = $res['data']['results'] ?? [];
                $exactSet = array_flip($q['exact_image_ids'] ?? []);
                $partialSet = array_flip($q['partial_image_ids'] ?? []);

                $bestExactRank = null;
                $bestPartialRank = null;
                $detailedRows = [];

                foreach ($ranked as $idx => $item) {
                    $rank = $idx + 1;
                    $imgId = (string) ($item['image_id'] ?? '');
                    if (!isset($imgById[$imgId])) {
                        continue;
                    }
                    $label = 'other';
                    if (isset($exactSet[$imgId])) {
                        $label = 'exact';
                        if ($bestExactRank === null) {
                            $bestExactRank = $rank;
                        }
                    } elseif (isset($partialSet[$imgId])) {
                        $label = 'partial';
                        if ($bestPartialRank === null) {
                            $bestPartialRank = $rank;
                        }
                    }

                    $detailedRows[] = [
                        'rank' => $rank,
                        'image' => $imgById[$imgId],
                        'label' => $label,
                        'score' => (float) ($item['score'] ?? 0.0),
                        'vision_score' => (float) ($item['vision_score'] ?? 0.0),
                        'meta_score' => $item['meta_score'] ?? null,
                        'siglip_prob' => (float) ($item['siglip_prob'] ?? 0.0),
                    ];
                }

                $beatsPartial = null;
                if ($bestExactRank !== null && $bestPartialRank !== null) {
                    $beatsPartial = $bestExactRank < $bestPartialRank;
                } elseif ($bestExactRank !== null && !empty($partialSet)) {
                    $beatsPartial = true;
                }

                $bucketKey = ((int) ($q['attribute_count'] ?? 1)) === 2 ? '2_attr' : '1_attr';
                $summary[$bucketKey]['count']++;
                if ($bestExactRank !== null) {
                    if ($bestExactRank === 1) {
                        $summary[$bucketKey]['top1']++;
                    }
                    if ($bestExactRank <= 3) {
                        $summary[$bucketKey]['top3']++;
                    }
                    $summary[$bucketKey]['mrr_sum'] += (1.0 / $bestExactRank);
                }
                if (!empty($partialSet)) {
                    $summary[$bucketKey]['has_partial']++;
                    if ($beatsPartial === true) {
                        $summary[$bucketKey]['beat_partial']++;
                    }
                }

                $evalResults[$qid] = [
                    'query' => $q,
                    'best_exact_rank' => $bestExactRank,
                    'best_partial_rank' => $bestPartialRank,
                    'beats_partial' => $beatsPartial,
                    'latency_ms' => (int) ($res['data']['latency_ms'] ?? 0),
                    'rows' => array_slice($detailedRows, 0, 10),
                ];
            }
        }

        render_view('admin/eval', [
            'pageTitle' => 'Rà soát kết quả tìm kiếm (1 & 2 thuộc tính)',
            'queries' => $queries,
            'allImages' => $allImages,
            'imgById' => $imgById,
            'mode' => $mode,
            'runAll' => $runAll,
            'singleQueryId' => $singleQueryId,
            'evalError' => $evalError,
            'evalResults' => $evalResults,
            'summary' => $summary,
        ]);
    }

    public function createQuery(): void
    {
        $this->requireAdmin();
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Thiếu mã xác thực CSRF.');
            redirect('/admin/eval');
        }

        $queryText = trim((string) ($_POST['query_text'] ?? ''));
        $attrCount = ((int) ($_POST['attribute_count'] ?? 1)) === 2 ? 2 : 1;
        $authorGroup = trim((string) ($_POST['author_group'] ?? 'Nhóm đối chiếu'));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $exactIds = isset($_POST['exact_image_ids']) && is_array($_POST['exact_image_ids']) ? $_POST['exact_image_ids'] : [];
        $partialIds = isset($_POST['partial_image_ids']) && is_array($_POST['partial_image_ids']) ? $_POST['partial_image_ids'] : [];

        if ($queryText === '' || empty($exactIds)) {
            flash('error', 'Vui lòng nhập câu mô tả tiếng Việt và chọn ít nhất 1 ảnh đúng tham chiếu.');
            redirect('/admin/eval');
        }

        $qid = uuid4();
        $this->repos->evalQueries->createQuery([
            'id' => $qid,
            'query_text' => $queryText,
            'attribute_count' => $attrCount,
            'author_group' => $authorGroup !== '' ? $authorGroup : 'Nhóm độc lập',
            'notes' => $notes,
            'created_at' => now_iso(),
        ]);
        $this->repos->evalQueries->setTargets($qid, $exactIds, $partialIds);

        flash('success', "Đã thêm mô tả kiểm thử \"{$queryText}\" ({$attrCount} thuộc tính).");
        redirect('/admin/eval?query_id=' . urlencode($qid));
    }

    public function deleteQuery(string $id): void
    {
        $this->requireAdmin();
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            redirect('/admin/eval');
        }
        $this->repos->evalQueries->deleteQuery($id);
        flash('success', 'Đã xóa mô tả kiểm thử.');
        redirect('/admin/eval');
    }
}
