<?php

declare(strict_types=1);

namespace App\Repositories\Mongo;

use App\Repositories\Contracts\EvalQueryRepositoryInterface;

final class MongoEvalQueryRepository implements EvalQueryRepositoryInterface
{
    public function __construct(private MongoBridgeClient $client)
    {
    }

    public function allWithTargets(): array
    {
        $qRes = $this->client->post('/find', [
            'collection' => 'eval_queries',
            'filter' => (object) [],
            'sort' => [['attribute_count', 1], ['created_at', 1]],
        ]);
        $tRes = $this->client->post('/find', [
            'collection' => 'eval_query_targets',
            'filter' => (object) [],
        ]);

        $targetsByQuery = [];
        foreach (($tRes['items'] ?? []) as $t) {
            $qid = (string) ($t['query_id'] ?? '');
            if ($qid === '') {
                continue;
            }
            $targetsByQuery[$qid][] = $t;
        }

        $queries = [];
        foreach (($qRes['items'] ?? []) as $q) {
            $qid = (string) $q['id'];
            $q['exact_image_ids'] = [];
            $q['partial_image_ids'] = [];
            foreach (($targetsByQuery[$qid] ?? []) as $t) {
                if (($t['match_type'] ?? 'exact') === 'exact') {
                    $q['exact_image_ids'][] = (string) $t['image_id'];
                } else {
                    $q['partial_image_ids'][] = (string) $t['image_id'];
                }
            }
            $queries[] = $q;
        }
        return $queries;
    }

    public function findByIdWithTargets(string $id): ?array
    {
        $qRes = $this->client->post('/find-one', [
            'collection' => 'eval_queries',
            'filter' => ['id' => $id],
        ]);
        $q = $qRes['item'] ?? null;
        if (!is_array($q)) {
            return null;
        }

        $tRes = $this->client->post('/find', [
            'collection' => 'eval_query_targets',
            'filter' => ['query_id' => $id],
        ]);
        $q['exact_image_ids'] = [];
        $q['partial_image_ids'] = [];
        foreach (($tRes['items'] ?? []) as $t) {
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
        $res = $this->client->post('/insert', [
            'collection' => 'eval_queries',
            'document' => $query,
        ]);
        return $res['item'] ?? $query;
    }

    public function setTargets(string $queryId, array $exactImageIds, array $partialImageIds): void
    {
        $this->client->post('/delete', [
            'collection' => 'eval_query_targets',
            'filter' => ['query_id' => $queryId],
        ]);

        $seen = [];
        foreach ($exactImageIds as $imgId) {
            $imgId = trim((string) $imgId);
            if ($imgId === '' || isset($seen[$imgId])) {
                continue;
            }
            $seen[$imgId] = true;
            $this->client->post('/insert', [
                'collection' => 'eval_query_targets',
                'document' => [
                    'id' => uuid4(),
                    'query_id' => $queryId,
                    'image_id' => $imgId,
                    'match_type' => 'exact',
                ],
            ]);
        }

        foreach ($partialImageIds as $imgId) {
            $imgId = trim((string) $imgId);
            if ($imgId === '' || isset($seen[$imgId])) {
                continue;
            }
            $seen[$imgId] = true;
            $this->client->post('/insert', [
                'collection' => 'eval_query_targets',
                'document' => [
                    'id' => uuid4(),
                    'query_id' => $queryId,
                    'image_id' => $imgId,
                    'match_type' => 'partial',
                ],
            ]);
        }
    }

    public function deleteQuery(string $id): bool
    {
        $this->client->post('/delete', [
            'collection' => 'eval_query_targets',
            'filter' => ['query_id' => $id],
        ]);
        $res = $this->client->post('/delete', [
            'collection' => 'eval_queries',
            'filter' => ['id' => $id],
        ]);
        return (int) ($res['deleted'] ?? 0) > 0;
    }
}
