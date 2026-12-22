<?php

namespace App\Services\IssueOperations;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Query-only, bounded Project #4 snapshot; no issue text or comments. */
class EstimateRecoverySnapshot
{
    public function read(): array
    {
        $token = config('issue_operations.github_token');
        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Existing operations credential is missing.');
        }
        $query = <<<'GRAPHQL'
query($cursor:String) { organization(login:"ditrois") { projectV2(number:4) {
 id field(name:"Estimate") {... on ProjectV2Field {id dataType}}
 items(first:100,after:$cursor) {totalCount pageInfo {hasNextPage endCursor} nodes {
  id estimate:fieldValueByName(name:"Estimate") {... on ProjectV2ItemFieldNumberValue {number updatedAt}}
 }}
}}}
GRAPHQL;
        $cursor = null;
        $items = [];
        $expected = null;
        $started = microtime(true);
        for ($page = 0; $page < 200; $page++) {
            if (microtime(true) - $started > 300) {
                throw new RuntimeException('Recovery snapshot exceeded its read budget.');
            }
            $response = Http::withToken($token)->acceptJson()->connectTimeout(10)->timeout(30)
                ->post('https://api.github.com/graphql', ['query' => $query, 'variables' => ['cursor' => $cursor]]);
            $project = $response->json('data.organization.projectV2');
            $connection = $project['items'] ?? [];
            if (! $response->successful() || $response->json('errors') || ! is_string($project['id'] ?? null)
                || ($project['field']['dataType'] ?? null) !== 'NUMBER' || ! is_string($project['field']['id'] ?? null)
                || ! is_array($connection['nodes'] ?? null) || ! is_int($connection['totalCount'] ?? null)
                || ! is_bool($connection['pageInfo']['hasNextPage'] ?? null)
                || ($expected !== null && $expected !== [$project['id'], $project['field']['id'], $connection['totalCount']])) {
                throw new RuntimeException('Project recovery snapshot is incomplete or changing.');
            }
            $expected = [$project['id'], $project['field']['id'], $connection['totalCount']];
            foreach ($connection['nodes'] as $item) {
                if (! is_string($item['id'] ?? null) || isset($items[$item['id']])) {
                    throw new RuntimeException('Project snapshot contains invalid or duplicate items.');
                }
                $estimate = $item['estimate'] ?? null;
                if ($estimate !== null && (! is_array($estimate)
                    || (! is_float($estimate['number'] ?? null) && ! is_int($estimate['number'] ?? null))
                    || ! is_finite((float) $estimate['number']) || ! is_string($estimate['updatedAt'] ?? null))) {
                    throw new RuntimeException('Invalid Estimate readback.');
                }
                $items[$item['id']] = $item['estimate'] ?? null;
            }
            if (! $connection['pageInfo']['hasNextPage']) {
                if (count($items) !== $expected[2]) {
                    throw new RuntimeException('Project recovery pagination count mismatch.');
                }
                ksort($items);
                $snapshot = ['project' => $expected[0], 'field' => $expected[1], 'items' => $items];

                return $snapshot + ['sha256' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))];
            }
            $next = $connection['pageInfo']['endCursor'] ?? null;
            if (! is_string($next) || $next === '' || $next === $cursor) {
                throw new RuntimeException('Invalid Project recovery cursor.');
            }
            $cursor = $next;
        }
        throw new RuntimeException('Project recovery pagination limit exceeded.');
    }
}
