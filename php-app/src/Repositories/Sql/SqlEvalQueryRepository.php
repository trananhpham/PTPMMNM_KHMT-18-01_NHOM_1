<?php

declare(strict_types=1);

namespace App\Repositories\Sql;

use App\Repositories\Contracts\EvalQueryRepositoryInterface;
use PDO;

final class SqlEvalQueryRepository implements EvalQueryRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function allWithTargets(): array
    {
        $queries = $this->pdo->query('SELECT * FROM eval_queries ORDER BY attribute_count ASC, created_at ASC')->fetchAll();
        $targets = $this->pdo->query('SELECT * FROM eval_query_targets')->fetchAll();

        $byQuery = [];
        foreach ($targets as $t) {
            $byQuery[(string) $t['query_id']][] = $t;
        }

        foreach ($queries as &$q) {
            $qid = (string) $q['id'];
            $q['attribute_count'] = (int) $q['attribute_count'];
            $q['exact_image_ids'] = [];
            $q['partial_image_ids'] = [];
            foreach (($byQuery[$qid] ?? []) as $t) {
                if (($t['match_type'] ?? 'exact') === 'exact') {
                    $q['exact_image_ids'][] = (string) $t['image_id'];
                } else {
                    $q['partial_image_ids'][] = (string) $t['image_id'];
                }
            }
        }
        unset($q);
        return $queries;
    }

    public function findByIdWithTargets(string $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM eval_queries WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $q = $stmt->fetch();
        if (!is_array($q)) {
            return null;
        }

        $tStmt = $this->pdo->prepare('SELECT * FROM eval_query_targets WHERE query_id = :id');
        $tStmt->execute(['id' => $id]);
        $q['attribute_count'] = (int) $q['attribute_count'];
        $q['exact_image_ids'] = [];
        $q['partial_image_ids'] = [];
        foreach ($tStmt->fetchAll() as $t) {
            if (($t['match_type'] ?? 'exact') === 'exact') {
                $q['exact_image_ids'][] = (string) $t['image_id'];
            } else {
                $q['partial_image_ids'][] = (string) $t['image_id'];
            }
        }
        return $q;
    }

    public function createQuery(array $query): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO eval_queries (id, query_text, attribute_count, author_group, notes, created_at)
             VALUES (:id, :query_text, :attribute_count, :author_group, :notes, :created_at)'
        );
        $stmt->execute([
            'id' => $query['id'],
            'query_text' => $query['query_text'],
            'attribute_count' => (int) ($query['attribute_count'] ?? 1),
            'author_group' => $query['author_group'] ?? 'Nhóm độc lập',
            'notes' => $query['notes'] ?? '',
            'created_at' => $query['created_at'] ?? now_iso(),
        ]);
        return $query;
    }

    public function setTargets(string $queryId, array $exactImageIds, array $partialImageIds): void
    {
        $del = $this->pdo->prepare('DELETE FROM eval_query_targets WHERE query_id = :id');
        $del->execute(['id' => $queryId]);

        $ins = $this->pdo->prepare(
            'INSERT INTO eval_query_targets (id, query_id, image_id, match_type)
             VALUES (:id, :query_id, :image_id, :match_type)'
        );
        $seen = [];
        foreach ($exactImageIds as $imgId) {
            $imgId = trim((string) $imgId);
            if ($imgId === '' || isset($seen[$imgId])) {
                continue;
            }
            $seen[$imgId] = true;
            $ins->execute([
                'id' => uuid4(),
                'query_id' => $queryId,
                'image_id' => $imgId,
                'match_type' => 'exact',
            ]);
        }
        foreach ($partialImageIds as $imgId) {
            $imgId = trim((string) $imgId);
            if ($imgId === '' || isset($seen[$imgId])) {
                continue;
            }
            $seen[$imgId] = true;
            $ins->execute([
                'id' => uuid4(),
                'query_id' => $queryId,
                'image_id' => $imgId,
                'match_type' => 'partial',
            ]);
        }
    }

    public function deleteQuery(string $id): bool
    {
        $this->pdo->prepare('DELETE FROM eval_query_targets WHERE query_id = :id')->execute(['id' => $id]);
        $stmt = $this->pdo->prepare('DELETE FROM eval_queries WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
