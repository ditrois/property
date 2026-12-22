<?php

namespace App\Services\RecurringIssues;

use Carbon\CarbonImmutable;

class RecurringTaskRenderer
{
    public function render(array $task, CarbonImmutable $due): array
    {
        if (($task['handler'] ?? null) === 'sales-cars') {
            return app(SalesCarTaskRenderer::class)->render($task, $due);
        }
        if (($task['handler'] ?? null) === 'product') {
            return app(ProductTaskRenderer::class)->render($task, $due);
        }

        return app(AdminTaskRenderer::class)->render($task, $due);
    }
}
