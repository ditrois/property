<?php

namespace App\Console\Commands;

use App\Support\SqliteReadiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckSqliteReadiness extends Command
{
    protected $signature = 'sqlite:check {--connection= : Named SQLite connection} {--integrity : Also scan integrity and foreign keys}';

    protected $description = 'Check SQLite runtime readiness without changing records or running automation';

    public function handle(SqliteReadiness $readiness): int
    {
        try {
            $checks = $readiness->inspect(DB::connection($this->option('connection')), (bool) $this->option('integrity'));
        } catch (\Throwable) {
                                                                           
            $this->error('SQLite readiness could not be inspected; check the selected connection privately.');

            return self::FAILURE;
        }
        $this->table(['Check', 'Result'], collect($checks)->map(fn ($ok, $name) => [$name, $ok ? 'PASS' : 'FAIL'])->all());
        $this->line('This checks runtime settings only, not migration parity, load capacity, or backup recovery.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
