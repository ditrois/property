<?php

namespace App\Services;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\ReadyVideoDelivery;
use Illuminate\Database\Eloquent\Builder;

                                                                                  
class BufferPropertyDailyPool
{
    public const LIMIT = 3;

    public function isRegular(BufferAccount $account): bool
    {
        return ! ($account->promote_loker_gianyar || $account->promote_master_cpns
            || $account->promote_jasa_drone || $account->promote_sosmed_kos
            || $account->promote_lelang || $account->isSeratusArt());
    }

                                  
    public function accountIds(BufferAccount $account): ?array
    {
        if (! $this->isRegular($account)) {
            return null;
        }
        $pools = config('buffer.property_daily_pools', []);
        if (! is_array($pools)) {
            throw new \DomainException('Konfigurasi pool properti tidak valid; jangan kirim.');
        }
        $matches = [];
        $seen = [];
        foreach ($pools as $ids) {
            if (! is_array($ids) || count($ids) < 2
                || count(array_filter($ids, fn ($id) => is_int($id) && $id > 0)) !== count($ids)
                || count(array_unique($ids)) !== count($ids)) {
                throw new \DomainException('Keanggotaan pool properti tidak valid; jangan kirim.');
            }
            foreach ($ids as $id) {
                if (isset($seen[$id])) {
                    throw new \DomainException('Keanggotaan beberapa pool tumpang tindih; jangan kirim.');
                }
                $seen[$id] = true;
            }
            if (in_array((int) $account->id, $ids, true)) {
                $matches[] = $ids;
            }
        }
        if ($matches === []) {
            return null;
        }
        if (count($matches) !== 1) {
            throw new \DomainException('Akun berada di beberapa pool properti; jangan kirim.');
        }
        $ids = $matches[0];
        sort($ids);
        $members = BufferAccount::whereKey($ids)->get();
        if ($members->count() !== count($ids)
            || $members->contains(fn ($member) => (int) $member->user_id !== (int) $account->user_id || ! $this->isRegular($member))) {
            throw new \DomainException('Owner/mode anggota pool berubah; rekonsiliasi sebelum mengirim.');
        }
        $channels = [];
        foreach ($members as $member) {
            foreach (array_unique($member->getSelectedChannelIds()) as $channel) {
                if (isset($channels[$channel])) {
                    throw new \DomainException('Channel pool tumpang tindih; jangan posting dua kali.');
                }
                $channels[$channel] = true;
            }
        }

        return $ids;
    }

    public function lockKey(BufferAccount $account): string
    {
        $ids = $this->accountIds($account);

        return $ids ? 'buffer-property-daily-pool:'.hash('sha256', implode(',', $ids))
            : 'buffer-property-account:'.$account->id;
    }

                                                                                   
    public function state(BufferAccount $account, ?int $exceptPost = null): ?array
    {
        $ids = $this->accountIds($account);
        if ($ids === null) {
            return null;
        }
        $start = now('Asia/Makassar')->startOfDay();
        $end = $start->copy()->addDay();
        $posts = BufferPost::whereIn('buffer_account_id', $ids)->whereNotNull('property_id')
            ->whereNull('other_product_kind')->whereNull('auction_id')
            ->whereNull('seratus_product_kode')->whereNull('loker_gianyar_listing_id')
            ->when($exceptPost, fn ($q) => $q->whereKeyNot($exceptPost));
                                                                                
                                                                                  
        $uncertain = (clone $posts)->where(function ($q) {
            $q->where(fn ($q) => $q->where('processing_stage', 'buffer_api')
                ->whereIn('status', [BufferPost::STATUS_PENDING, BufferPost::STATUS_FAILED]))
                ->orWhere(fn ($q) => $q->where('processing_stage', 'uncertain_submission')
                    ->whereNotIn('status', [BufferPost::STATUS_POSTED, BufferPost::STATUS_DELETED]));
        })->exists();
        $today = (clone $posts)->where(function (Builder $q) use ($start, $end) {
            foreach (['started_at', 'posted_at', 'scheduled_at'] as $column) {
                $q->orWhere(fn ($q) => $q->where($column, '>=', $start)->where($column, '<', $end));
            }
        })->get(['buffer_account_id', 'property_id']);
        $deliveries = ReadyVideoDelivery::whereIn('buffer_account_id', $ids)
            ->whereIn('status', ['processing', 'submitting', 'uncertain', 'accepted', 'published']);
                                                                              
                                                                             
        $uncertain = $uncertain || (clone $deliveries)->whereIn('status', ['submitting', 'uncertain'])->exists();
                                                                         
                                                                             
                                                                         
        $readyToday = $deliveries->where(function (Builder $q) use ($start, $end) {
            foreach (['due_at', 'started_at', 'accepted_at'] as $column) {
                $q->orWhere(fn ($q) => $q->where($column, '>=', $start)->where($column, '<', $end));
            }
        })->get(['buffer_account_id', 'property_ids']);
        $pool = $today->pluck('property_id')->map(fn ($id) => (int) $id)
            ->merge($readyToday->flatMap(fn ($row) => $row->property_ids ?? []))->unique()->values()->all();
        $own = $today->where('buffer_account_id', $account->id)->pluck('property_id')->map(fn ($id) => (int) $id)
            ->merge($readyToday->where('buffer_account_id', $account->id)->flatMap(fn ($row) => $row->property_ids ?? []))
            ->unique()->values()->all();

        return ['property_ids' => $pool, 'own_property_ids' => $own, 'uncertain' => $uncertain];
    }

    public function assertAvailable(BufferAccount $account, array $propertyIds, ?int $exceptPost = null): void
    {
        $state = $this->state($account, $exceptPost);
        if ($state && ($state['uncertain'] || count(array_unique([...$state['property_ids'], ...$propertyIds])) > self::LIMIT)) {
            throw new \DomainException('Pool gabungan maksimal 3 properti/hari atau hasil sebelumnya belum pasti; tidak ada replay.');
        }
    }
}
