<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class LokerGianyarListing extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['images', 'details'];

    protected function casts(): array
    {
        return ['images' => 'array', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updated(function (self $listing): void {
            if ($listing->wasChanged('images')) {
                DB::table('loker_media_cooldowns')->where('listing_id', $listing->id)->delete();
            }
        });
    }

    public function scopeMediaAvailable(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('loker_media_cooldowns')
            ->whereColumn('listing_id', 'loker_gianyar_listings.id')->where('retry_after', '>', now()));
    }

    public function pauseBrokenMedia(array $images): void
    {
        DB::transaction(function () use ($images): void {
            $current = self::query()->lockForUpdate()->find($this->id);
            if ($current && $current->images === $images) {
                DB::table('loker_media_cooldowns')->updateOrInsert(['listing_id' => $this->id], ['retry_after' => now()->addHours(6)]);
            }
        });
    }

    public function scopePostable(Builder $query): Builder
    {
        $now = now();

        return $query->where('created_at', '>', $now->copy()->subDays(60))
            ->where('created_at', '<=', $now);
    }

    public function isPostable(): bool
    {
        return $this->created_at !== null
            && $this->created_at->lte(now())
            && $this->created_at->addDays(60)->isFuture();
    }

    public function contentFingerprint(): string
    {
        return hash('sha256', json_encode([$this->images, $this->details], JSON_THROW_ON_ERROR));
    }
}
