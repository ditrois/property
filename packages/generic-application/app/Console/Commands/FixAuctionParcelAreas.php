<?php

namespace App\Console\Commands;

use App\Models\Auction;
use App\Services\LelangGoIdService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

   
                                                   
  
                                                                            
                                                                                
                                                                             
                                                                                  
                                                      
  
                                                                                 
                                                                             
                                                                          
  
                                                                                 
   
class FixAuctionParcelAreas extends Command
{
    protected $signature = 'lelang:fix-parcel-areas
                            {--dry-run : Report what would change without writing}
                            {--auction= : Only this auction id}';

    protected $description = 'Recompute auction luas as the total area of all its parcels';

    public function handle(LelangGoIdService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $query = Auction::query()->whereNotNull('barangs');

        if ($auctionId = $this->option('auction')) {
            $query->whereKey($auctionId);
        }

        $corrected = [];
        $skipped = 0;

        foreach ($query->cursor() as $auction) {
            $total = $service->totalParcelArea($auction->barangs);

            if ($total === null) {
                $skipped++;

                continue;
            }

            $current = $auction->luas === null ? null : (float) $auction->luas;

                                                                                 
                                                                             
            if ($current !== null && abs($current - $total) < 0.01) {
                $skipped++;

                continue;
            }

            $corrected[] = [
                'id' => $auction->id,
                'from' => $current,
                'to' => $total,
                'title' => $auction->title,
            ];

            if (! $dryRun) {
                                                                                   
                                                                                 
                $auction->luas = $total;
                $auction->save();
            }
        }

        if ($corrected === []) {
            $this->info("Every auction lot already records its full parcel area. ($skipped checked)");

            return self::SUCCESS;
        }

        $this->table(
            ['Lot', 'Luas (m²) before', 'after', 'Are before', 'after', 'Title'],
            array_map(fn (array $row) => [
                $row['id'],
                $row['from'] === null ? '—' : number_format($row['from'], 2),
                number_format($row['to'], 2),
                $row['from'] === null ? '—' : number_format($row['from'] / 100, 2),
                number_format($row['to'] / 100, 2),
                mb_strimwidth((string) $row['title'], 0, 46, '…'),
            ], $corrected),
        );

        $verb = $dryRun ? 'would be corrected' : 'corrected';
        $this->info(count($corrected)." auction lot(s) $verb; $skipped already correct.");

        if ($dryRun) {
            $this->comment('Dry run: nothing was written.');

            return self::SUCCESS;
        }

        Log::info('lelang.fix_parcel_areas', [
            'corrected' => count($corrected),
            'auction_ids' => array_column($corrected, 'id'),
        ]);

        return self::SUCCESS;
    }
}
