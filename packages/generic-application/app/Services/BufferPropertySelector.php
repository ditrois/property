<?php

namespace App\Services;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\Property;
use App\Services\ReadyVideos\VideoBudget;

   
                                                                        
  
                                                        
  
                                                    
                                                           
                                                              
                                                                
  
                                                                             
                                                                        
                                                                             
                                                                            
   
class BufferPropertySelector
{
    public const HIGH_WINDOW_DAYS = 7;

    public function pick(BufferAccount $account, ?int $currentPostId = null): ?Property
    {
        $reference = now()->toImmutable();
        $weeklyCutoff = $reference->subDays(self::HIGH_WINDOW_DAYS);
        $monthlyCutoff = $reference->subMonthNoOverflow();
        $quarterlyCutoff = $reference->subMonthsNoOverflow(3);

                                                                            
                                                                              
                                                                            
                                                                   
        $recentCounts = BufferPost::query()
            ->join('properties', 'properties.id', '=', 'buffer_posts.property_id')
            ->where('buffer_posts.buffer_account_id', $account->id)
            ->where('buffer_posts.status', BufferPost::STATUS_POSTED)
            ->where(function ($query) use ($weeklyCutoff, $monthlyCutoff, $quarterlyCutoff) {
                $query->where(function ($query) use ($weeklyCutoff) {
                    $query->whereIn('properties.priority', [Property::PRIORITY_HIGH, Property::PRIORITY_PAID_ENDORSE])
                        ->where('buffer_posts.posted_at', '>', $weeklyCutoff);
                })->orWhere(function ($query) use ($monthlyCutoff) {
                    $query->where('properties.priority', Property::PRIORITY_MEDIUM)
                        ->where('buffer_posts.posted_at', '>', $monthlyCutoff);
                })->orWhere(function ($query) use ($quarterlyCutoff) {
                    $query->where(function ($query) {
                        $query->whereNull('properties.priority')
                            ->orWhereNotIn('properties.priority', [Property::PRIORITY_HIGH, Property::PRIORITY_PAID_ENDORSE, Property::PRIORITY_MEDIUM]);
                    })->where('buffer_posts.posted_at', '>', $quarterlyCutoff);
                });
            })
            ->select('buffer_posts.property_id', 'properties.priority')
            ->selectRaw('COUNT(*) as cnt')
            ->groupBy('buffer_posts.property_id', 'properties.priority')
            ->get();

        $readyCounts = app(VideoBudget::class)->counts($account);
        foreach ($recentCounts as $count) {
            $count->cnt += $readyCounts[$count->property_id] ?? 0;
            unset($readyCounts[$count->property_id]);
        }
        if ($readyCounts !== []) {
            foreach (Property::whereKey(array_keys($readyCounts))->get(['id', 'priority']) as $property) {
                $recentCounts->push((object) ['property_id' => $property->id, 'priority' => $property->priority, 'cnt' => $readyCounts[$property->id]]);
            }
        }
        $atCapIds = [];
        foreach ($recentCounts as $count) {
            if ($count->cnt >= self::postingCapFor($count->priority)) {
                $atCapIds[] = $count->property_id;
            }
        }

                                                                           
                                                                           
                                                                       
        $base = Property::query()
            ->where('status', 'Published')
            ->whereNotIn('id', $atCapIds)
            ->where(function ($query) {
                $query->whereJsonLength('photos', '>', 0)
                    ->orWhereJsonLength('photo_denah', '>', 0)
                    ->orWhereJsonLength('video', '>', 0);
            });

        $daily = app(BufferPropertyDailyPool::class)->state($account, $currentPostId);
        if ($daily !== null) {
            if ($daily['uncertain'] || count($daily['property_ids']) > BufferPropertyDailyPool::LIMIT) {
                return null;
            }
            $base->whereNotIn('id', $daily['own_property_ids']);
            $pinned = $currentPostId ? BufferPost::whereKey($currentPostId)
                ->where('buffer_account_id', $account->id)->value('property_id') : null;
            if ($pinned) {
                return (clone $base)->whereKey($pinned)->first();
            }
                                                                                
                                                                                
            $shared = (clone $base)->whereIn('id', $daily['property_ids'])->inRandomOrder()->first();
            if ($shared) {
                return $shared;
            }
            if (count($daily['property_ids']) >= BufferPropertyDailyPool::LIMIT) {
                return null;
            }
        }

                                                                           
                                                                               
        $never = (clone $base)
            ->whereNotIn('id', app(VideoBudget::class)->everPromoted($account))
            ->whereNotIn('id', function ($sub) use ($account) {
                $sub->from('buffer_posts')
                    ->select('property_id')
                                                                               
                                                                                     
                    ->whereNotNull('property_id')
                    ->where('buffer_account_id', $account->id)
                    ->where('status', BufferPost::STATUS_POSTED);
            })
            ->inRandomOrder()
            ->first();

        if ($never) {
            return $never;
        }

        return $base->inRandomOrder()->first();
    }

       
                                                                           
                                                        
       
    public static function postingCapFor(?string $priority): int
    {
        return match ($priority) {
            Property::PRIORITY_HIGH => 2,
            Property::PRIORITY_PAID_ENDORSE => 3,
            default => 1,
        };
    }
}
