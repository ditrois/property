<?php

namespace App\Console\Commands;

use App\Services\PropertyDecimalSlugRepair;
use Illuminate\Console\Command;

class AuditPropertyDecimalSlugs extends Command
{
    protected $signature = 'properties:audit-decimal-slugs {--apply : Repair legacy decimal slugs and retain aliases}';

    protected $description = 'Audit decimal titles in every property status, including soft-deleted rows; read-only by default.';

    public function handle(PropertyDecimalSlugRepair $repair): int
    {
        $this->line(json_encode($repair->run((bool) $this->option('apply')), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
