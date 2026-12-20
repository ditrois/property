<?php

namespace App\Console\Commands;

use App\Jobs\PostOtherProductToBuffer;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Services\BufferRateLimit;
use App\Services\OtherProducts\OtherProductScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

   
                                                                           
  
                                                                               
                                                                             
                                                                     
  
                                                                               
                                                                          
                                                                    
                                                                               
                                                                   
  
                                                                              
                                                                            
   
class BufferPostOtherProducts extends Command
{
    protected $signature = 'buffer:post-other-products
                            {--force : Ignore the weekly cooldown and post every enabled product now}';

    protected $description = 'Dispatch weekly Buffer posts for enabled "Produk Lain" products (Jasa Pengukuran / Patok BPN / Jasa Kontraktor).';

                                                                                   
    private const COOLDOWN_DAYS = 6;

                                                                              
                                                                             
                                                 
    private const PRODUCTS = [
        'promote_jasa_pengukuran' => BufferAccount::PRODUCT_JASA_PENGUKURAN,
        'promote_patok_bpn' => BufferAccount::PRODUCT_PATOK_BPN,
        'promote_jasa_kontraktor' => BufferAccount::PRODUCT_JASA_KONTRAKTOR,
    ];

    public function handle(OtherProductScheduler $scheduler): int
    {
        $force = (bool) $this->option('force');
        $dispatched = 0;
        $skipped = 0;

        $accounts = BufferAccount::query()->where('is_active', true)->get();

        foreach ($accounts as $account) {
            if ($account->promote_loker_gianyar) {
                continue;
            }
            if (app(BufferRateLimit::class)->blockedState($account)) {
                $skipped++;

                continue;                                                      
            }
            if (empty($account->getSelectedChannelIds())) {
                continue;
            }

                                                                              
                                                                              
                                                       
            $kinds = [];
            foreach (self::PRODUCTS as $column => $kind) {
                if (! $account->{$column}) {
                    continue;
                }
                if (! $force && $this->dispatchedRecently($account->id, $kind)) {
                    $skipped++;

                    continue;
                }
                $kinds[] = $kind;
            }

            if ($kinds === []) {
                continue;
            }

            foreach ($scheduler->scheduleFor($kinds, CarbonImmutable::now()) as $kind => $scheduledAt) {
                $post = BufferPost::create([
                    'buffer_account_id' => $account->id,
                    'other_product_kind' => $kind,
                    'status' => BufferPost::STATUS_PENDING,
                    'scheduled_at' => $scheduledAt,
                ]);

                PostOtherProductToBuffer::dispatch($post->id)->delay($scheduledAt);
                $dispatched++;
            }
        }

        $this->info("buffer:post-other-products: dispatched {$dispatched} job(s), skipped {$skipped} (cooldown).");

        return self::SUCCESS;
    }

       
                                                                              
                                                                          
                                                                               
                                                                           
                                                                             
                                   
       
    private function dispatchedRecently(int $accountId, string $kind): bool
    {
        return BufferPost::query()
            ->where('buffer_account_id', $accountId)
            ->where('other_product_kind', $kind)
            ->where('created_at', '>=', now()->subDays(self::COOLDOWN_DAYS))
            ->exists();
    }
}
