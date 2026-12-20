<?php

namespace App\Console\Commands;

use App\Models\Auction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

   
                                       
  
                                                                              
                                                                             
                                                                           
                                                                              
                                                           
  
                                                                                 
                                                                                
                                                                               
                                                                  
  
                                          
  
                                                                             
                                                                               
                                                                            
                                                                         
                                                                              
                                                           
   
class ExpirePassedAuctions extends Command
{
    protected $signature = 'lelang:expire-passed';

    protected $description = 'Mark active auction lots as ended once their bidding deadline has passed';

    public function handle(): int
    {
        $query = Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            ->whereNotNull('batas_akhir_penawaran')
                                                                               
                                                                                
                                                                    
            ->where('batas_akhir_penawaran', '<', now());

        $ids = $query->pluck('id');

        if ($ids->isEmpty()) {
            $this->info('No auction lots have passed their bidding deadline.');

            return self::SUCCESS;
        }

                                                                             
                                                             
        $ended = Auction::query()->whereKey($ids)->update(['status' => Auction::STATUS_ENDED]);

        Log::info('lelang.expire_passed', ['ended' => $ended, 'auction_ids' => $ids->all()]);

        $this->info("Marked {$ended} auction lot(s) as ended.");

        return self::SUCCESS;
    }
}
