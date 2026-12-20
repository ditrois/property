<?php

namespace App\Console\Commands;

use App\Jobs\PostPropertyToBuffer;
use App\Models\BufferPost;
use App\Models\BufferPostSlot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

   
                                                                         
                                                                         
                                     
                                                                       
                                                                          
  
                                                                   
                                                        
   
class BufferAutoPost extends Command
{
    protected $signature = 'buffer:auto-post';

    protected $description = 'Dispatch Buffer post jobs for any slots due in the last 5 minutes.';

    public function handle(): int
    {
        $since = now()->subMinutes(5);
        $until = now();

        $candidates = BufferPostSlot::query()
            ->whereNull('claimed_at')
            ->whereBetween('scheduled_at', [$since, $until])
            ->orderBy('scheduled_at')
            ->pluck('id');

        $dispatched = 0;
        foreach ($candidates as $slotId) {
            $claimed = BufferPostSlot::query()
                ->whereKey($slotId)
                ->whereNull('claimed_at')
                ->update(['claimed_at' => now()]);

            if (! $claimed) {
                continue;                        
            }

            PostPropertyToBuffer::dispatch($slotId);
            $dispatched++;
        }

                                                                             
                                                                
        $held = $this->holdMissedSlots($since);
        $this->info("buffer:auto-post: dispatched {$dispatched} job(s).");
        $this->info("buffer:auto-post: held {$held} missed slot(s); no historical replay.");

        return self::SUCCESS;
    }

    private function holdMissedSlots(\DateTimeInterface $cutoff): int
    {
        $held = 0;
        BufferPostSlot::query()
            ->whereNull('claimed_at')
            ->where('scheduled_at', '<', $cutoff)
            ->whereHas('bufferPost', fn ($query) => $query
                ->where('status', BufferPost::STATUS_PENDING)
                ->where('processing_stage', 'scheduled')
                ->where('attempt_count', 0)
                ->whereNull('started_at'))
            ->chunkById(100, function ($slots) use (&$held, $cutoff): void {
                foreach ($slots as $candidate) {
                    $held += DB::transaction(function () use ($candidate, $cutoff): int {
                        $slot = BufferPostSlot::query()->lockForUpdate()->find($candidate->id);
                        if (! $slot || $slot->claimed_at !== null || $slot->scheduled_at->greaterThanOrEqualTo($cutoff)) {
                            return 0;
                        }
                        $post = $slot->bufferPost()->lockForUpdate()->first();
                        if (! $post || $post->status !== BufferPost::STATUS_PENDING
                            || $post->processing_stage !== 'scheduled'
                            || $post->attempt_count !== 0 || $post->started_at !== null
                            || $post->buffer_update_id !== null || $post->posted_at !== null
                            || $post->failed_at !== null || ! empty($post->channel_results)) {
                            return 0;
                        }

                        $post->update([
                            'status' => BufferPost::STATUS_HELD,
                            'processing_stage' => 'missed_schedule',
                            'error_message' => 'missed_schedule: slot tidak diklaim dalam jendela 5 menit; '
                                .'ditahan tanpa replay historis. Penyebab runtime belum diketahui. '
                                .'Terdeteksi '.now()->toIso8601String(),
                        ]);

                                                                                     
                                                                             
                        return 1;
                    });
                }
            });

        if ($held > 0) {
            Log::warning('BufferAutoPost: missed claim windows held without replay', ['held_count' => $held]);
        }

        return $held;
    }
}
