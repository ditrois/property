<?php

namespace App\Services;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use App\Models\RecurringIssueState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
/** Three exact #2353 decisions; append-only receipts, never a generic capacity reset. */
class FbMarketplaceC2nContinuation
{
    use \App\RuntimeConfig\Generated\C_cf068a92ad848060a056b168;
    public const PROPERTY = 277;
    public const ALIAS = 'ersa_alias';
    public const DELETION = 'pakyan_deleted';
    public const EXTRA = 'ni_extra';
    public function definitions(): array
    {
        return [self::ALIAS => ['key' => \App\Support\RuntimePolicy::text('extension.texts.T_a0a7ecdb2611af7b3eb3a88f'), 'seller_id' => self::ERSA, 'archive_item' => self::ARCHIVE_ERSA, 'canonical_item' => self::CANONICAL_ERSA, 'authority' => 'Direct original URL owner Edit/product and independent mapped buyer verification; identity only, not a new submission.'], self::DELETION => ['key' => \App\Support\RuntimePolicy::text('extension.texts.T_7b6c0357a4298a59c4bc395f'), 'seller_id' => self::PAKYAN, 'archive_item' => self::ARCHIVE_PAKYAN, 'authority' => \App\Support\RuntimePolicy::text('extension.texts.T_709d641676d93988eea08679')], self::EXTRA => ['key' => \App\Support\RuntimePolicy::text('extension.texts.T_65c713fefccd62cd896830c2'), 'seller_id' => self::NI, 'anchor_item' => self::ANCHOR_NI, 'preserved_skip' => self::SKIP_NI, 'extra_historical_slots' => 1, 'historical_ceiling' => 4, 'active_target' => 3, 'authority' => \App\Support\RuntimePolicy::text('extension.texts.T_709d641676d93988eea08679')]];
    }
    private function definition(string $kind): array
    {
        return $this->definitions()[$kind] ?? throw ValidationException::withMessages(['c2n' => 'Unknown exact decision.']);
    }
    private function hash(array $value): string
    {
        return app(FbMarketplaceHistoricalBaselines::class)->hash($value);
    }
    public function receipt(string $kind): ?array
    {
        return RecurringIssueState::where('key', $this->definition($kind)['key'])->first()?->payload;
    }
    private function archiveRow(string $kind, array $archive): array
    {
        $d = $this->definition($kind);
        $account = $kind === self::ALIAS ? \App\Support\RuntimePolicy::text('extension.texts.T_d02b9e74d95507862e084234') : \App\Support\RuntimePolicy::text('extension.texts.T_ee0d440fbd4ee292b501c90a');
        $rows = collect($archive['assignments'] ?? [])->filter(fn($r) => is_array($r) && ($r['property_id'] ?? null) === self::PROPERTY && ($r['account'] ?? null) === $account && ($r['marketplace_url'] ?? null) === 'https://www.facebook.com/marketplace/item/' . $d['archive_item'] . '/' && ($r['status'] ?? null) === 'published' && ($r['approval_status'] ?? null) === 'approved');
        if ($rows->count() !== 1 || FbMarketplaceListing::where('item_id', $d['archive_item'])->exists()) {
            $this->fail('Exact archive-only reference missing/ambiguous/native conflict; preserve history.');
        }
        return $rows->first();
    }
    private function anchor(string $kind, bool $fresh): FbMarketplaceListing
    {
        $d = $this->definition($kind);
        $item = $kind === self::ALIAS ? self::CANONICAL_ERSA : self::ANCHOR_NI;
        $row = FbMarketplaceListing::where('item_id', $item)->first();
        if (!$row || $row->property_id !== self::PROPERTY || $row->seller_id !== $d['seller_id'] || $row->url !== 'https://www.facebook.com/marketplace/item/' . $item . '/' || $row->protected || $row->status !== 'active' || !$row->approval_verified || !$row->owner_verified_at || !$row->buyer_verified_at || $row->buyer_seller_id !== self::PAKYAN) {
            $this->fail('Exact active owner/buyer-verified anchor required; no protected offer edits.');
        }
        if ($fresh) {
            $snapshot = app(FbMarketplaceWorkflow::class)->snapshot(Property::findOrFail(self::PROPERTY));
            if (!$row->baseline_verified || $this->hash($row->source_snapshot ?? []) !== $this->hash($snapshot) || $row->owner_verified_at->isFuture() || $row->buyer_verified_at->isFuture() || $row->owner_verified_at->lt(now()->subDay()) || $row->buyer_verified_at->lt(now()->subDay())) {
                $this->fail('Fresh current title/price baseline and actual owner/buyer readbacks required.');
            }
        }
        return $row;
    }
    private function skip(): FbMarketplaceListing
    {
        $row = FbMarketplaceListing::where('item_id', self::SKIP_NI)->first();
        if (!$row || $row->property_id !== self::PROPERTY || $row->seller_id !== self::NI || !$row->protected || $row->url !== 'https://www.facebook.com/marketplace/item/' . self::SKIP_NI . '/') {
            $this->fail('Exact Ni permanent skip must remain preserved and protected.');
        }
        return $row;
    }
    private function context(string $kind, bool $fresh): array
    {
        $this->definition($kind);
        $property = Property::withTrashed()->find(self::PROPERTY);
        $archive = RecurringIssueState::where('key', 'marketplace-properties')->first();
        if (!$property || $property->trashed() || $property->status !== 'Published' || $property->hide_price || !$archive || !RecurringIssueState::where('key', FbMarketplaceWorkflow::IMPORT_KEY)->exists()) {
            $this->fail('Published visible-price source and original imported archive required.');
        }
        $result = ['source_hash' => $this->hash(app(FbMarketplaceWorkflow::class)->snapshot($property)), 'archive_hash' => $this->hash($archive->payload), 'native_hash' => $this->hash(FbMarketplaceListing::where('property_id', self::PROPERTY)->orderBy('id')->get()->map->toArray()->all())];
        if ($kind !== self::EXTRA) {
            $result['archive_row_hash'] = $this->hash($this->archiveRow($kind, $archive->payload));
        }
        if ($kind !== self::DELETION) {
            $result['anchor_id'] = $this->anchor($kind, $fresh)->id;
        }
        if ($kind === self::EXTRA) {
            $result['preserved_skip_hash'] = $this->hash($this->skip()->toArray());
        }
        return $result;
    }
    public function preview(string $kind, array $proof = []): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $context = $this->context($kind, true);
        $actualProof = [];
        if ($kind === self::ALIAS) {
            Validator::make($proof, ['owner_at' => 'required|date', 'buyer_at' => 'required|date'])->validate();
            $row = $this->anchor($kind, true);
            foreach (['owner_at', 'buyer_at'] as $key) {
                $at = CarbonImmutable::parse($proof[$key]);
                if ($at->isFuture() || $at->lt(now()->subDay()) || $row->observed_at && $at->lt($row->observed_at)) {
                    $this->fail('Direct alias owner/buyer times must be real, fresh and after latest observation.');
                }
                $actualProof[$key] = $at->toIso8601String();
            }
        }
        $preview = ['kind' => $kind, 'property_id' => self::PROPERTY, 'definition' => $this->definition($kind), ...$context, 'proof' => $actualProof, 'native_changes' => 0, 'archive_changes' => 0, 'external_writes' => 0, 'approval_changes' => 0, 'facebook_deletion_verified' => false];
        $preview['fingerprint'] = $this->hash($preview);
        return $preview;
    }
    public function apply(string $kind, array $proof, string $fingerprint): array
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        $d = $this->definition($kind);
        return DB::transaction(function () use ($kind, $proof, $fingerprint, $d) {
            Property::withTrashed()->lockForUpdate()->findOrFail(self::PROPERTY);
            RecurringIssueState::whereIn('key', ['marketplace-properties', FbMarketplaceWorkflow::IMPORT_KEY, $d['key']])->orderBy('id')->lockForUpdate()->get();
            FbMarketplaceListing::where('property_id', self::PROPERTY)->orderBy('id')->lockForUpdate()->get();
            if ($receipt = $this->receipt($kind)) {
                if (!hash_equals($receipt['fingerprint'] ?? '', $fingerprint)) {
                    $this->fail('Immutable receipt; not another slot or a reset.');
                }
                return $receipt;
            }
            $preview = $this->preview($kind, $proof);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->fail('Preview changed; no partial write. Refresh exact evidence.');
            }
            $receipt = [...$preview, 'actor_id' => auth()->id(), 'applied_at' => now()->toIso8601String()];
            RecurringIssueState::create(['key' => $d['key'], 'payload' => $receipt]);
            if (!hash_equals($this->hash($receipt), $this->hash($this->receipt($kind) ?? []))) {
                $this->fail('Receipt readback failed; rollback.');
            }
            return $receipt;
        });
    }
    public function policies(int $property): array
    {
        if ($property !== self::PROPERTY) {
            return [];
        }
        $result = [];
        foreach ($this->definitions() as $kind => $definition) {
            if (!$receipt = $this->receipt($kind)) {
                continue;
            }
            $unsigned = $receipt;
            unset($unsigned['fingerprint'], $unsigned['actor_id'], $unsigned['applied_at']);
            $valid = ($receipt['kind'] ?? null) === $kind && ($receipt['property_id'] ?? null) === self::PROPERTY && $this->hash($receipt['definition'] ?? []) === $this->hash($definition) && hash_equals($this->hash($unsigned), $receipt['fingerprint'] ?? '');
            try {
                $context = $this->context($kind, false);
                foreach (['archive_row_hash', 'preserved_skip_hash', 'anchor_id'] as $key) {
                    if (array_key_exists($key, $context)) {
                        $valid = $valid && ($receipt[$key] ?? null) === $context[$key];
                    }
                }
            } catch (ValidationException $e) {
                $valid = false;
            }
            $result[$kind] = [...$receipt, 'valid' => $valid];
        }
        return $result;
    }
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['c2n' => $message]);
    }
}
