<?php

namespace App\Filament\Pages;

use App\Models\SalesCarListing;
use App\Models\SalesCarUnit;
use App\Services\SalesCars\CarInventory;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class InventarisMobil extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $title = 'Inventaris Mobil & FB';

    protected static ?string $slug = 'inventaris-mobil';

    protected string $view = 'filament.pages.inventaris-mobil';

    #[Locked]
    public int $dealerVersion;

    #[Locked]
    public ?int $unitId = null;

    #[Locked]
    public ?int $unitVersion = null;

    #[Locked]
    public ?string $sourceHash = null;

    #[Locked]
    public ?int $listingId = null;

    #[Locked]
    public ?int $listingVersion = null;

    public string $seller = '';

    public string $evidence = '';

    public string $url = '';

    public string $status = 'unknown';

    public string $availability = 'available';

    public bool $policyConfirmed = false;

    public bool $aligned = false;

    public string $ownerTime = '';

    public string $buyerTime = '';

    public string $submittedTime = '';

    public string $buyerSeller = '';

    public string $savedTitle = '';

    public string $savedCash = '';

    public static function getNavigationGroup(): ?string
    {
        return 'Penjualan';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public function mount(): void
    {
        $this->seller = \App\Support\RuntimePolicy::text('texts.setting_0337');
        abort_unless(static::canAccess(), 403);
        $this->dealerVersion = app(CarInventory::class)->dealer()->version;
    }

    public function work(): array
    {
        abort_unless(static::canAccess(), 403);

        return app(CarInventory::class)->work();
    }

    public function history(): array
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->unitId) {
            return [];
        }
        $ids = SalesCarListing::where('unit_id', $this->unitId)->pluck('id');

        return DB::table('sales_car_events')->where(function ($query) use ($ids) {
            $query->where(fn ($q) => $q->where('entity_type', 'unit')->where('entity_id', $this->unitId))
                ->orWhere(fn ($q) => $q->where('entity_type', 'listing')->whereIn('entity_id', $ids));
        })->orderByDesc('id')->limit(100)->get()->map(fn ($event) => (array) $event)->all();
    }

    public function syncSource(): void
    {
        abort_unless(static::canAccess(), 403);
        $receipt = app(CarInventory::class)->sync();
        $this->dealerVersion = $receipt['version'];
        $this->unitId = null;
        $this->listingId = null;
        Notification::make()->title('Sumber tersimpan dan dibaca ulang: '.$receipt['sync_receipt']['count'].' mobil; bukan verifikasi stok dealer.')->success()->send();
    }

    public function approvePolicy(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['policyConfirmed' => 'accepted']);
        app(CarInventory::class)->approveSource($this->dealerVersion, $this->evidence);
        $this->dealerVersion = app(CarInventory::class)->dealer()->version;
        $this->evidence = '';
    }

    public function selectUnit(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $unit = SalesCarUnit::findOrFail($id);
        $this->unitId = $id;
        $this->unitVersion = $unit->version;
        $this->sourceHash = $unit->source_hash;
        $this->listingId = null;
        $this->listingVersion = null;
        $this->url = $this->evidence = '';
        $this->aligned = false;
    }

    public function selectListing(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $listing = SalesCarListing::findOrFail($id);
        $this->selectUnit($listing->unit_id);
        $this->listingId = $listing->id;
        $this->listingVersion = $listing->version;
        $this->seller = $listing->seller_id;
        $this->status = $listing->status === 'reserved' ? 'unknown' : $listing->status;
        $this->url = $listing->url ?? '';
        $this->ownerTime = $this->buyerTime = $this->submittedTime = $this->buyerSeller = $this->savedTitle = $this->savedCash = '';
    }

    public function reserve(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['unitId' => 'required', 'unitVersion' => 'required', 'sourceHash' => 'required']);
        $listing = app(CarInventory::class)->reserve($this->unitId, $this->seller, $this->unitVersion, $this->sourceHash, $this->evidence);
        $this->selectListing($listing->id);
        Notification::make()->title('Reservasi tersimpan. Submit sekali saja; belum diposting atau disetujui.')->success()->send();
    }

    public function importOffer(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['unitId' => 'required', 'unitVersion' => 'required', 'sourceHash' => 'required']);
        $listing = app(CarInventory::class)->import($this->unitId, $this->seller, $this->unitVersion, $this->sourceHash, $this->url, $this->evidence);
        $this->selectListing($listing->id);
        Notification::make()->title('Mapping historis dibaca ulang; status belum terverifikasi.')->success()->send();
    }

    public function saveObservation(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['listingId' => 'required', 'listingVersion' => 'required', 'unitVersion' => 'required', 'sourceHash' => 'required']);
        $listing = app(CarInventory::class)->observe($this->listingId, $this->listingVersion, $this->unitVersion, $this->sourceHash, [
            'url' => $this->url, 'status' => $this->status, 'evidence' => $this->evidence,
            'owner_verified_at' => $this->ownerTime, 'buyer_verified_at' => $this->buyerTime,
            'buyer_seller_id' => $this->buyerSeller, 'submitted_at' => $this->submittedTime,
            'aligned' => $this->aligned, 'title' => $this->savedTitle, 'cash_price' => $this->savedCash,
        ]);
        $this->selectListing($listing->id);
        Notification::make()->title('Status aktual tersimpan dan dibaca ulang: '.$listing->status.' / versi '.$listing->version)->success()->send();
    }

    public function confirmAvailability(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['unitId' => 'required', 'unitVersion' => 'required', 'sourceHash' => 'required']);
        app(CarInventory::class)->availability($this->unitId, $this->unitVersion, $this->sourceHash, $this->availability, $this->evidence);
        $this->selectUnit($this->unitId);
    }
}
