<?php

namespace App\Console\Commands;

use App\Models\BufferAccount;
use App\Services\BufferPropertyDailyPool;
use Illuminate\Console\Command;

                                                                                    
class BufferPropertyPoolStatus extends Command
{
    protected $signature = 'buffer:property-pool-status {account : Exact Buffer account ID}';

    protected $description = 'Read the configured shared property pool and current WITA-day selection without posting.';

    public function handle(BufferPropertyDailyPool $pool): int
    {
        $id = (string) $this->argument('account');
        if (! ctype_digit($id) || (int) $id < 1 || ! ($account = BufferAccount::find((int) $id))) {
            $this->error('Exact Buffer account not found.');

            return self::FAILURE;
        }
        try {
            $ids = $pool->accountIds($account);
            $this->line(json_encode([
                'policy' => 'buffer-shared-property-pool-v1',
                'read_only' => true,
                'date_wita' => now('Asia/Makassar')->toDateString(),
                'account_id' => $account->id,
                'enabled' => $ids !== null,
                'member_account_ids' => $ids,
                'max_unique_properties' => BufferPropertyDailyPool::LIMIT,
                'state' => $pool->state($account),
                'external_writes' => 0,
            ], JSON_THROW_ON_ERROR));
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
