<?php

namespace App\Services\RecurringIssues;

use InvalidArgumentException;
use RuntimeException;

/** Opt-in metadata for a catalogued task, without enrolling its entire repository. */
class RecurringIssueProjectEstimate
{
    public function __construct(private RecurringGitHubClient $github) {}

    public function validate(mixed $hours): float
    {
        if ((! is_int($hours) && ! is_float($hours)) || ! is_finite((float) $hours) || $hours < 0) {
            throw new InvalidArgumentException('Recurring estimate_hours must be a finite nonnegative number.');
        }

        return (float) $hours;
    }

    public function sync(string $repository, string $url, mixed $hours): void
    {
        $hours = $this->validate($hours);
        $issue = $this->github->issue($repository, $this->github->recordedIssueNumber($repository, $url));
        $node = $issue['node_id'] ?? null;
        if (! is_string($node) || $node === '') {
            throw new RuntimeException('Recurring issue node ID is missing.');
        }

        $cursor = null;
        $seen = [];
        $item = null;
        for ($page = 0; $page < 100; $page++) {
            $data = $this->github->graphql(<<<'GRAPHQL'
query RecurringIssueProjectEstimate($content: ID!, $cursor: String) {
  organization(login: "ditrois") {
    projectV2(number: 4) {
      id
      estimate: field(name: "Estimate") { ... on ProjectV2Field { id dataType } }
    }
  }
  node(id: $content) { ... on Issue {
    id
    projectItems(first: 100, after: $cursor, includeArchived: true) {
      nodes {
        id
        project { id }
        estimate: fieldValueByName(name: "Estimate") { ... on ProjectV2ItemFieldNumberValue { number } }
      }
      pageInfo { hasNextPage endCursor }
    }
  } }
}
GRAPHQL, ['content' => $node, 'cursor' => $cursor]);
            $project = $data['organization']['projectV2'] ?? null;
            $connection = $data['node']['projectItems'] ?? null;
            if (! is_string($project['id'] ?? null) || ! is_string($project['estimate']['id'] ?? null)
                || ($project['estimate']['dataType'] ?? null) !== 'NUMBER'
                || ($data['node']['id'] ?? null) !== $node || ! is_array($connection['nodes'] ?? null)
                || ! is_bool($connection['pageInfo']['hasNextPage'] ?? null)) {
                throw new RuntimeException('Project Ditrois #4 or recurring issue membership is inaccessible.');
            }
            foreach ($connection['nodes'] as $candidate) {
                if (! is_string($candidate['id'] ?? null) || ! is_string($candidate['project']['id'] ?? null)) {
                    throw new RuntimeException('Recurring issue Project membership is incomplete.');
                }
                if ($candidate['project']['id'] === $project['id']) {
                    $item = $candidate;
                    break;
                }
            }
            if ($item || ! $connection['pageInfo']['hasNextPage']) {
                break;
            }
            $cursor = $connection['pageInfo']['endCursor'] ?? null;
            if (! is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || $page === 99) {
                throw new RuntimeException('Recurring issue Project pagination is incomplete.');
            }
            $seen[$cursor] = true;
        }

        if ($item === null) {
            $added = $this->github->graphql(<<<'GRAPHQL'
mutation AddRecurringIssueToProject($project: ID!, $content: ID!) {
  addProjectV2ItemById(input: {projectId: $project, contentId: $content}) { item { id } }
}
GRAPHQL, ['project' => $project['id'], 'content' => $node]);
            $item = $added['addProjectV2ItemById']['item'] ?? null;
            if (! is_string($item['id'] ?? null) || $item['id'] === '') {
                throw new RuntimeException('Recurring issue Project addition was not confirmed.');
            }
        }
        if (isset($item['estimate']['number']) && (float) $item['estimate']['number'] === $hours) {
            return;
        }
        $this->github->graphql(<<<'GRAPHQL'
mutation SetRecurringIssueEstimate($project: ID!, $item: ID!, $field: ID!, $hours: Float!) {
  updateProjectV2ItemFieldValue(input: {projectId: $project, itemId: $item, fieldId: $field, value: {number: $hours}}) {
    projectV2Item { id }
  }
}
GRAPHQL, ['project' => $project['id'], 'item' => $item['id'], 'field' => $project['estimate']['id'], 'hours' => $hours]);

        $verified = $this->github->graphql(<<<'GRAPHQL'
query VerifyRecurringIssueEstimate($item: ID!) {
  node(id: $item) { ... on ProjectV2Item {
    id
    estimate: fieldValueByName(name: "Estimate") { ... on ProjectV2ItemFieldNumberValue { number } }
  } }
}
GRAPHQL, ['item' => $item['id']]);
        if (($verified['node']['id'] ?? null) !== $item['id']
            || ! isset($verified['node']['estimate']['number']) || (float) $verified['node']['estimate']['number'] !== $hours) {
            throw new RuntimeException('Recurring issue Estimate readback did not match the configured hours.');
        }
    }
}
