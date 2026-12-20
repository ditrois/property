<?php

namespace App\Filament\Pages;

use App\Models\FbMarketplaceListing;
use App\Models\Property;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class FbMarketplaceInventory extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Inventaris FB Marketplace';

    protected static ?string $title = 'Inventaris FB Marketplace';

    protected static ?string $slug = 'fb-marketplace-inventory';

    protected string $view = 'filament.pages.fb-marketplace-inventory';

    #[Url]
    public ?int $propertyId = null;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $editingVersion = null;

    #[Locked]
    public string $sourceHash = '';

    public array $form = [];

    #[Locked]
    public array $renon302Preview = [];

    public bool $renon302Confirmed = false;

    public function previewRenon302(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0008'), 403);
        $this->renon302Confirmed = false;
        $this->renon302Preview = app(\App\Support\PrivateAdapters::className('adapter_0057'))->preview();
    }

    public function applyRenon302(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0008'), 403);
        if (! $this->renon302Confirmed || empty($this->renon302Preview['fingerprint'])) {
            throw ValidationException::withMessages(['renon302' => 'Fresh exact302 preview and separate confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0057'))->apply($this->renon302Preview['fingerprint']);
        $this->renon302Preview = [];
        $this->renon302Confirmed = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0526'))->success()->send();
    }

    public array $saba311Proof = [];

    public array $celuk288Proof = [];

    #[Locked]
    public array $celuk288Preview = [];

    public bool $celuk288Confirmed = false;

    public function previewCeluk288(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0023'), 403);
        $this->celuk288Confirmed = false;
        $this->celuk288Preview = app(\App\Support\PrivateAdapters::className('adapter_0007'))->preview($this->celuk288Proof);
    }

    public function applyCeluk288(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0023'), 403);
        if (! $this->celuk288Confirmed || empty($this->celuk288Preview['fingerprint'])) {
            throw ValidationException::withMessages(['celuk288' => 'Fresh exact288 preview and separate confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0007'))->apply($this->celuk288Proof, $this->celuk288Preview['fingerprint']);
        $this->celuk288Preview = [];
        $this->celuk288Confirmed = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0393'))->success()->send();
    }

    public array $celuk290Proof = [];

    #[Locked]
    public array $celuk290Preview = [];

    public bool $celuk290Confirmed = false;

    public function previewCeluk290(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0034'), 403);
        $this->celuk290Confirmed = false;
        $this->celuk290Preview = app(\App\Support\PrivateAdapters::className('adapter_0008'))->preview($this->celuk290Proof);
    }

    public function applyCeluk290(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0034'), 403);
        if (! $this->celuk290Confirmed || empty($this->celuk290Preview['fingerprint'])) {
            throw ValidationException::withMessages(['celuk290' => 'Fresh exact290 preview and separate confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0008'))->apply($this->celuk290Proof, $this->celuk290Preview['fingerprint']);
        $this->celuk290Preview = [];
        $this->celuk290Confirmed = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0322'))->success()->send();
    }

    #[Locked]
    public array $saba311Preview = [];

    public bool $saba311Confirmed = false;

    public function previewSaba311(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0038'), 403);
        $this->saba311Confirmed = false;
        $this->saba311Preview = app(\App\Support\PrivateAdapters::className('adapter_0058'))->preview($this->saba311Proof);
    }

    public function applySaba311(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0038'), 403);
        if (! $this->saba311Confirmed || empty($this->saba311Preview['fingerprint'])) {
            throw ValidationException::withMessages(['saba311' => 'Fresh exact311 preview and separate confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0058'))->apply($this->saba311Proof, $this->saba311Preview['fingerprint']);
        $this->saba311Preview = [];
        $this->saba311Confirmed = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0053'))->success()->send();
    }

    #[Locked]
    public array $abianbase349Preview = [];

    public bool $abianbase349Confirmed = false;

    public function previewAbianbase349(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0032'), 403);
        $this->abianbase349Confirmed = false;
        $this->abianbase349Preview = app(\App\Support\PrivateAdapters::className('adapter_0012'))->preview();
    }

    public function applyAbianbase349(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0032'), 403);
        if (! $this->abianbase349Confirmed || empty($this->abianbase349Preview['fingerprint'])) {
            throw ValidationException::withMessages([\App\Support\RuntimePolicy::text('texts.setting_0464') => 'Fresh exact349 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0012'))->apply($this->abianbase349Preview['fingerprint']);
        $this->abianbase349Preview = [];
        $this->abianbase349Confirmed = false;
        Notification::make()->title('Receipt exact349 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $tegal351Preview = [];

    public bool $tegal351Confirmed = false;

    public function previewTegal351(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0019'), 403);
        $this->tegal351Confirmed = false;
        $this->tegal351Preview = ['kind' => $kind, 'plan' => $this->tegal351Service($kind)->preview()];
    }

    public function applyTegal351(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0019'), 403);
        if (! $this->tegal351Confirmed || empty($this->tegal351Preview['plan']['fingerprint'])) {
            throw ValidationException::withMessages(['tegal351' => 'Fresh exact351 preview dan konfirmasi wajib.']);
        }
        $this->tegal351Service($this->tegal351Preview['kind'])->apply($this->tegal351Preview['plan']['fingerprint']);
        $this->tegal351Preview = [];
        $this->tegal351Confirmed = false;
        Notification::make()->title('Receipt exact351 tersimpan dan dibaca ulang')->success()->send();
    }

    private function tegal351Service(string $kind): \App\PrivateAdapters\Adapter0032|\App\PrivateAdapters\Adapter0013
    {
        return match ($kind) {
            \App\Support\RuntimePolicy::text('texts.profile_0001') => app(\App\Support\PrivateAdapters::className('adapter_0032')),
            \App\Support\RuntimePolicy::text('texts.profile_0002') => app(\App\Support\PrivateAdapters::className('adapter_0013')),
            default => abort(403),
        };
    }

    #[Locked]
    public array $dukuhsari355Preview = [];

    public bool $dukuhsari355Confirmed = false;

    public function previewDukuhsari355(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0005'), 403);
        $this->dukuhsari355Confirmed = false;
        $this->dukuhsari355Preview = app(\App\Support\PrivateAdapters::className('adapter_0014'))->preview();
    }

    public function applyDukuhsari355(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0005'), 403);
        if (! $this->dukuhsari355Confirmed || empty($this->dukuhsari355Preview['fingerprint'])) {
            throw ValidationException::withMessages(['dukuhsari355' => 'Fresh exact355 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0014'))->apply($this->dukuhsari355Preview['fingerprint']);
        $this->dukuhsari355Preview = [];
        $this->dukuhsari355Confirmed = false;
        Notification::make()->title('Receipt exact355 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $permata356Preview = [];

    public bool $permata356Confirmed = false;

    public function previewPermata356(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0013'), 403);
        $this->permata356Confirmed = false;
        $this->permata356Preview = ['kind' => $kind, 'plan' => $this->permata356Service($kind)->preview()];
    }

    public function applyPermata356(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0013'), 403);
        if (! $this->permata356Confirmed || empty($this->permata356Preview['plan']['fingerprint'])) {
            throw ValidationException::withMessages(['permata356' => 'Fresh exact356 preview dan konfirmasi wajib.']);
        }
        $this->permata356Service($this->permata356Preview['kind'])->apply($this->permata356Preview['plan']['fingerprint']);
        $this->permata356Preview = [];
        $this->permata356Confirmed = false;
        Notification::make()->title('Receipt exact356 tersimpan dan dibaca ulang')->success()->send();
    }

    private function permata356Service(string $kind): \App\PrivateAdapters\Adapter0033|\App\PrivateAdapters\Adapter0015
    {
        return match ($kind) {
            \App\Support\RuntimePolicy::text('texts.profile_0001') => app(\App\Support\PrivateAdapters::className('adapter_0033')),
            \App\Support\RuntimePolicy::text('texts.profile_0002') => app(\App\Support\PrivateAdapters::className('adapter_0015')),
            default => abort(403),
        };
    }

    #[Locked]
    public array $ni367DeletionPreview = [];

    public bool $ni367DeletionConfirmed = false;

    #[Locked]
    public array $ni347DeletionPreview = [];

    public bool $ni347DeletionConfirmed = false;

    #[Locked]
    public array $pak331DeletionPreview = [];

    public bool $pak331DeletionConfirmed = false;

    public function previewPak331Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0026'), 403);
        $this->pak331DeletionConfirmed = false;
        $this->pak331DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0052'))->preview();
    }

    public function applyPak331Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0026'), 403);
        if (! $this->pak331DeletionConfirmed || empty($this->pak331DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Fresh exact Pak331 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0052'))->apply($this->pak331DeletionPreview['fingerprint']);
        $this->pak331DeletionPreview = [];
        $this->pak331DeletionConfirmed = false;
        Notification::make()->title('Receipt Pak331 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $pak334DeletionPreview = [];

    public bool $pak334DeletionConfirmed = false;

    public function previewPak334Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0015'), 403);
        $this->pak334DeletionConfirmed = false;
        $this->pak334DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0053'))->preview();
    }

    public function applyPak334Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0015'), 403);
        if (! $this->pak334DeletionConfirmed || empty($this->pak334DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Fresh exact Pak334 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0053'))->apply($this->pak334DeletionPreview['fingerprint']);
        $this->pak334DeletionPreview = [];
        $this->pak334DeletionConfirmed = false;
        Notification::make()->title('Receipt Pak334 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $pak330DeletionPreview = [];

    public bool $pak330DeletionConfirmed = false;

    public function previewPak330Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0004'), 403);
        $this->pak330DeletionConfirmed = false;
        $this->pak330DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0051'))->preview();
    }

    public function applyPak330Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0004'), 403);
        if (! $this->pak330DeletionConfirmed || empty($this->pak330DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Fresh exact Pak330 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0051'))->apply($this->pak330DeletionPreview['fingerprint']);
        $this->pak330DeletionPreview = [];
        $this->pak330DeletionConfirmed = false;
        Notification::make()->title('Receipt Pak330 tersimpan dan dibaca ulang')->success()->send();
    }

    public function previewNi347Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0011'), 403);
        $this->ni347DeletionConfirmed = false;
        $this->ni347DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0030'))->preview();
    }

    public function applyNi347Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0011'), 403);
        if (! $this->ni347DeletionConfirmed || empty($this->ni347DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Fresh exact Ni347 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0030'))->apply($this->ni347DeletionPreview['fingerprint']);
        $this->ni347DeletionPreview = [];
        $this->ni347DeletionConfirmed = false;
        Notification::make()->title('Receipt Ni347 tersimpan dan dibaca ulang')->success()->send();
    }

    public function previewNi367Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0035'), 403);
        $this->ni367DeletionConfirmed = false;
        $this->ni367DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0035'))->preview();
    }

    public function applyNi367Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0035'), 403);
        if (! $this->ni367DeletionConfirmed || empty($this->ni367DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Fresh exact Ni367 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0035'))->apply($this->ni367DeletionPreview['fingerprint']);
        $this->ni367DeletionPreview = [];
        $this->ni367DeletionConfirmed = false;
        Notification::make()->title('Receipt Ni367 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $ni282ReservationPreview = [];

    public bool $ni282ReservationConfirmed = false;

    public function previewNi282Reservation(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'), 403);
        $this->ni282ReservationConfirmed = false;
        $this->ni282ReservationPreview = app(\App\Support\PrivateAdapters::className('adapter_0024'))->preview();
    }

    public function applyNi282Reservation(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'), 403);
        if (! $this->ni282ReservationConfirmed || empty($this->ni282ReservationPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ni282Reservation' => 'Fresh exact 14 August preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0024'))->apply($this->ni282ReservationPreview['fingerprint']);
        $this->ni282ReservationPreview = [];
        $this->ni282ReservationConfirmed = false;
        Notification::make()->title('Receipt Ni282 August14 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $alias282Preview = [];

    public array $alias282Proof = [];

    public bool $alias282Confirmed = false;

    public function previewAlias282(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'), 403);
        $this->alias282Confirmed = false;
        $this->alias282Preview = app(\App\Support\PrivateAdapters::className('adapter_0021'))->preview($this->alias282Proof);
    }

    public function applyAlias282(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'), 403);
        if (! $this->alias282Confirmed || empty($this->alias282Preview['fingerprint'])) {
            throw ValidationException::withMessages(['legacyAlias' => 'Fresh exact Ersa282 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0021'))->apply($this->alias282Proof, $this->alias282Preview['fingerprint']);
        $this->alias282Preview = [];
        $this->alias282Confirmed = false;
        Notification::make()->title('Receipt alias Ersa282 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $pakyan282Preview = [];

    public bool $pakyan282Confirmed = false;

    public function previewPakyan282Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'), 403);
        $this->pakyan282Confirmed = false;
        $this->pakyan282Preview = app(\App\Support\PrivateAdapters::className('adapter_0049'))->preview();
    }

    public function applyPakyan282Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0016'), 403);
        if (! $this->pakyan282Confirmed || empty($this->pakyan282Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Fresh exact Pakyan282 preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0049'))->apply($this->pakyan282Preview['fingerprint']);
        $this->pakyan282Preview = [];
        $this->pakyan282Confirmed = false;
        Notification::make()->title('Receipt deleted Pakyan282 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $mengwi279Preview = [];

    public array $mengwi279Proof = [];

    public bool $mengwi279Confirmed = false;

    public function previewMengwi279(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0025') && in_array($kind, [\App\Support\RuntimePolicy::text('texts.profile_0003'), \App\Support\RuntimePolicy::text('texts.profile_0004')], true), 403);
        $this->mengwi279Confirmed = false;
        $plan = $kind === \App\Support\RuntimePolicy::text('texts.profile_0003') ? app(\App\Support\PrivateAdapters::className('adapter_0023'))->preview($this->mengwi279Proof)
            : app(\App\Support\PrivateAdapters::className('adapter_0048'))->preview();
        $this->mengwi279Preview = ['kind' => $kind, 'plan' => $plan];
    }

    public function applyMengwi279(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0025'), 403);
        if (! $this->mengwi279Confirmed || empty($this->mengwi279Preview['plan']['fingerprint'])) {
            throw ValidationException::withMessages(['mengwi279' => 'Fresh exact preview dan konfirmasi terpisah wajib.']);
        }
        $fingerprint = $this->mengwi279Preview['plan']['fingerprint'];
        match ($this->mengwi279Preview['kind'] ?? null) {
            \App\Support\RuntimePolicy::text('texts.profile_0003') => app(\App\Support\PrivateAdapters::className('adapter_0023'))->apply($this->mengwi279Proof, $fingerprint),
            \App\Support\RuntimePolicy::text('texts.profile_0004') => app(\App\Support\PrivateAdapters::className('adapter_0048'))->apply($fingerprint),
            default => abort(403),
        };
        $this->mengwi279Preview = [];
        $this->mengwi279Confirmed = false;
        Notification::make()->title('Receipt Mengwi279 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $c2n277DeletionPreview = [];

    public bool $c2n277DeletionConfirmed = false;

    private function c2n277DeletionService(string $profile): \App\PrivateAdapters\Adapter0037
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0030'), 403);

        return match ($profile) {
            \App\Support\RuntimePolicy::text('texts.profile_0005') => app(\App\Support\PrivateAdapters::className('adapter_0011')),
            \App\Support\RuntimePolicy::text('texts.profile_0006') => app(\App\Support\PrivateAdapters::className('adapter_0047')),
            default => abort(403),
        };
    }

    public function previewC2n277Deletion(string $profile): void
    {
        $service = $this->c2n277DeletionService($profile);
        $this->c2n277DeletionConfirmed = false;
        $this->c2n277DeletionPreview = ['profile' => $profile, 'plan' => $service->preview()];
    }

    public function applyC2n277Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0030'), 403);
        if (! $this->c2n277DeletionConfirmed || empty($this->c2n277DeletionPreview['plan']['fingerprint'])) {
            throw ValidationException::withMessages(['c2n277Deletion' => 'Fresh exact preview and confirmation required.']);
        }
        $service = $this->c2n277DeletionService($this->c2n277DeletionPreview['profile']);
        $service->apply($this->c2n277DeletionPreview['plan']['fingerprint']);
        $this->c2n277DeletionPreview = [];
        $this->c2n277DeletionConfirmed = false;
        Notification::make()->title('Receipt deleted C2N277 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $beng276Preview = [];

    public array $beng276Proof = [];

    public bool $beng276Confirmed = false;

    private function beng276Service(string $decision): object
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0017'), 403);

        return match ($decision) {
            \App\Support\RuntimePolicy::text('texts.profile_0005') => app(\App\Support\PrivateAdapters::className('adapter_0001')),
            \App\Support\RuntimePolicy::text('texts.profile_0007') => app(\App\Support\PrivateAdapters::className('adapter_0003')),
            'extra' => app(\App\Support\PrivateAdapters::className('adapter_0002')),
            \App\Support\RuntimePolicy::text('texts.profile_0008') => app(\App\Support\PrivateAdapters::className('adapter_0046')),
            default => abort(403),
        };
    }

    public function previewBeng276(string $decision): void
    {
        $service = $this->beng276Service($decision);
        $this->beng276Confirmed = false;
        $this->beng276Preview = ['decision' => $decision, 'plan' => in_array($decision, [\App\Support\RuntimePolicy::text('texts.profile_0005'), \App\Support\RuntimePolicy::text('texts.profile_0007')], true)
            ? $service->preview($this->beng276Proof[$decision]) : $service->preview()];
    }

    public function applyBeng276(): void
    {
        $decision = $this->beng276Preview['decision'] ?? '';
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0017'), 403);
        if (! $this->beng276Confirmed || empty($this->beng276Preview['plan']['fingerprint'])) {
            throw ValidationException::withMessages(['beng276' => 'Fresh exact preview and confirmation required.']);
        }
        $service = $this->beng276Service($decision);
        $fingerprint = $this->beng276Preview['plan']['fingerprint'];
        if (in_array($decision, [\App\Support\RuntimePolicy::text('texts.profile_0005'), \App\Support\RuntimePolicy::text('texts.profile_0007')], true)) {
            $service->apply($this->beng276Proof[$decision], $fingerprint);
        } else {
            $service->apply($fingerprint);
        }
        $this->beng276Preview = [];
        $this->beng276Confirmed = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0190'))->success()->send();
    }

    #[Locked]
    public array $ukir270Preview = [];

    public bool $ukir270Confirmed = false;

    public function previewUkir270(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0027'), 403);
        $this->ukir270Confirmed = false;
        $this->ukir270Preview = app(\App\Support\PrivateAdapters::className('adapter_0062'))->preview();
    }

    public function applyUkir270(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0027'), 403);
        if (! $this->ukir270Confirmed || empty($this->ukir270Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ukir270' => 'Exact preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0062'))->apply($this->ukir270Preview['fingerprint']);
        $this->ukir270Preview = [];
        $this->ukir270Confirmed = false;
        Notification::make()->title('Receipt Ukir270 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $pakyan246Preview = [];

    public bool $pakyan246Confirmed = false;

    public function previewPakyan246(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0037'), 403);
        $this->pakyan246Confirmed = false;
        $this->pakyan246Preview = app(\App\Support\PrivateAdapters::className('adapter_0040'))->preview();
    }

    public function applyPakyan246(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0037'), 403);
        if (! $this->pakyan246Confirmed || empty($this->pakyan246Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Exact preview dan konfirmasi owner Pakyan246 wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0040'))->apply($this->pakyan246Preview['fingerprint']);
        $this->pakyan246Preview = [];
        $this->pakyan246Confirmed = false;
        Notification::make()->title('Receipt Pakyan246 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $pakyan205Preview = [];

    public bool $pakyan205Confirmed = false;

    public function previewPakyan205(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0028'), 403);
        $this->pakyan205Confirmed = false;
        $this->pakyan205Preview = app(\App\Support\PrivateAdapters::className('adapter_0039'))->preview();
    }

    public function applyPakyan205(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0028'), 403);
        if (! $this->pakyan205Confirmed || empty($this->pakyan205Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Exact preview dan konfirmasi owner Pakyan205 wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0039'))->apply($this->pakyan205Preview['fingerprint']);
        $this->pakyan205Preview = [];
        $this->pakyan205Confirmed = false;
        Notification::make()->title('Receipt Pakyan205 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $serongga162Preview = [];

    public bool $serongga162Confirmed = false;

    #[Locked]
    public array $darmasaba320Preview = [];

    public bool $darmasaba320Confirmed = false;

    #[Locked]
    public array $segara326Preview = [];

    public bool $segara326Confirmed = false;

    public function previewSegara326(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0002'), 403);
        $this->segara326Confirmed = false;
        $this->segara326Preview = app(\App\Support\PrivateAdapters::className('adapter_0059'))->preview();
    }

    public function applySegara326(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0002'), 403);
        if (! $this->segara326Confirmed || empty($this->segara326Preview['fingerprint'])) {
            throw ValidationException::withMessages(['segara326' => 'Exact preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0059'))->apply($this->segara326Preview['fingerprint']);
        $this->segara326Preview = [];
        $this->segara326Confirmed = false;
        Notification::make()->title('Receipt Segara326 tersimpan dan dibaca ulang')->success()->send();
    }

    public function previewDarmasaba320(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0033'), 403);
        $this->darmasaba320Confirmed = false;
        $this->darmasaba320Preview = app(\App\Support\PrivateAdapters::className('adapter_0009'))->preview();
    }

    public function applyDarmasaba320(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0033'), 403);
        if (! $this->darmasaba320Confirmed || empty($this->darmasaba320Preview['fingerprint'])) {
            throw ValidationException::withMessages(['darmasaba320' => 'Exact preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0009'))->apply($this->darmasaba320Preview['fingerprint']);
        $this->darmasaba320Preview = [];
        $this->darmasaba320Confirmed = false;
        Notification::make()->title('Receipt Darmasaba320 tersimpan dan dibaca ulang')->success()->send();
    }

    public function previewSerongga162(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0042'), 403);
        $this->serongga162Confirmed = false;
        $this->serongga162Preview = app(\App\Support\PrivateAdapters::className('adapter_0060'))->preview();
    }

    public function applySerongga162(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0042'), 403);
        if (! $this->serongga162Confirmed || empty($this->serongga162Preview['fingerprint'])) {
            throw ValidationException::withMessages(['serongga162' => 'Exact preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0060'))->apply($this->serongga162Preview['fingerprint']);
        $this->serongga162Preview = [];
        $this->serongga162Confirmed = false;
        Notification::make()->title('Receipt Serongga162 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $sinta161Preview = [];

    public bool $sinta161Confirmed = false;

    public function previewSinta161(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0036'), 403);
        $this->sinta161Confirmed = false;
        $this->sinta161Preview = app(\App\Support\PrivateAdapters::className('adapter_0061'))->preview();
    }

    public function applySinta161(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0036'), 403);
        if (! $this->sinta161Confirmed || empty($this->sinta161Preview['fingerprint'])) {
            throw ValidationException::withMessages(['sinta161' => 'Exact preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0061'))->apply($this->sinta161Preview['fingerprint']);
        $this->sinta161Preview = [];
        $this->sinta161Confirmed = false;
        Notification::make()->title('Receipt Sinta161 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $pakyan133Preview = [];

    public bool $pakyan133Confirmed = false;

    public function previewPakyan133(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0012'), 403);
        $this->pakyan133Confirmed = false;
        $this->pakyan133Preview = app(\App\Support\PrivateAdapters::className('adapter_0038'))->preview();
    }

    public function applyPakyan133(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0012'), 403);
        if (! $this->pakyan133Confirmed || empty($this->pakyan133Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Exact preview dan konfirmasi owner Pakyan133 wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0038'))->apply($this->pakyan133Preview['fingerprint']);
        $this->pakyan133Preview = [];
        $this->pakyan133Confirmed = false;
        Notification::make()->title('Receipt Pakyan133 tersimpan dan dibaca ulang')
            ->body('July owner-reported deleted; August owner-confirmed never posted. Native/archive/external changes:0.')->success()->send();
    }

    #[Locked]
    public array $ni374DeletionPreview = [];

    public bool $ni374DeletionConfirmed = false;

    public function previewNi374Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0006'), 403);
        $this->ni374DeletionConfirmed = false;
        $this->ni374DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0036'))->preview();
    }

    public function applyNi374Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0006'), 403);
        if (! $this->ni374DeletionConfirmed || empty($this->ni374DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Exact Ni374 preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0036'))->apply($this->ni374DeletionPreview['fingerprint']);
        $this->ni374DeletionPreview = [];
        $this->ni374DeletionConfirmed = false;
        Notification::make()->title('Receipt Ni374 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $mandangan130Preview = [];

    public bool $mandangan130Confirmed = false;

    public function previewMandangan130(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0039'), 403);
        $this->mandangan130Confirmed = false;
        $this->mandangan130Preview = app(\App\Support\PrivateAdapters::className('adapter_0022'))->preview();
    }

    public function applyMandangan130(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0039'), 403);
        if (! $this->mandangan130Confirmed || empty($this->mandangan130Preview['fingerprint'])) {
            throw ValidationException::withMessages(['mandangan130' => 'Exact preview dan konfirmasi owner wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0022'))->apply($this->mandangan130Preview['fingerprint']);
        $this->mandangan130Preview = [];
        $this->mandangan130Confirmed = false;
        Notification::make()->title('Receipt Mandangan130 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $beng278Preview = [];

    public array $beng278Proof = [];

    public bool $beng278Confirmed = false;

    public function previewBeng278(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0001'), 403);
        $this->beng278Confirmed = false;
        $this->beng278Preview = app(\App\Support\PrivateAdapters::className('adapter_0004'))->preview($this->beng278Proof);
    }

    public function applyBeng278(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0001'), 403);
        if (! $this->beng278Confirmed || empty($this->beng278Preview['fingerprint'])) {
            throw ValidationException::withMessages(['beng278' => 'Fresh exact preview dan konfirmasi wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0004'))->apply($this->beng278Proof, $this->beng278Preview['fingerprint']);
        $this->beng278Preview = [];
        $this->beng278Confirmed = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0093'))->success()->send();
    }

    #[Locked]
    public array $pakyan273Preview = [];

    public bool $pakyan273Confirmed = false;

    public function previewPakyan273(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0024'), 403);
        $this->pakyan273Confirmed = false;
        $this->pakyan273Preview = app(\App\Support\PrivateAdapters::className('adapter_0044'))->preview();
    }

    public function applyPakyan273(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0024'), 403);
        if (! $this->pakyan273Confirmed || empty($this->pakyan273Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Exact Pakyan273 preview and confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0044'))->apply($this->pakyan273Preview['fingerprint']);
        $this->pakyan273Preview = [];
        $this->pakyan273Confirmed = false;
        Notification::make()->title('Receipt Pakyan273 tersimpan & dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $kutuh305Preview = [];

    public array $kutuh305Proof = ['group_url' => '', 'same_group_destination_verified' => false];

    public bool $kutuh305Confirmed = false;

    public function previewKutuh305(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0041'), 403);
        $this->kutuh305Confirmed = false;
        $this->kutuh305Preview = app(\App\Support\PrivateAdapters::className('adapter_0018'))->preview($this->kutuh305Proof);
    }

    public function applyKutuh305(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0041'), 403);
        if (! $this->kutuh305Confirmed || empty($this->kutuh305Preview['fingerprint'])) {
            throw ValidationException::withMessages(['kutuh305' => 'Exact preview and explicit confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0018'))->apply($this->kutuh305Proof, $this->kutuh305Preview['fingerprint']);
        $this->kutuh305Preview = [];
        $this->kutuh305Confirmed = false;
        Notification::make()->title('Receipt Kutuh305 tersimpan & dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $c2nPreviews = [];

    public array $c2nProof = ['owner_at' => '', 'buyer_at' => ''];

    public array $c2nConfirmed = [];

    public function previewC2n(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\PrivateAdapters::constant('adapter_0006', 'PROPERTY'), 403);
        $this->c2nConfirmed[$kind] = false;
        $this->c2nPreviews[$kind] = app(\App\Support\PrivateAdapters::className('adapter_0006'))->preview($kind, $this->c2nProof);
    }

    public function applyC2n(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\PrivateAdapters::constant('adapter_0006', 'PROPERTY'), 403);
        if (! ($this->c2nConfirmed[$kind] ?? false) || empty($this->c2nPreviews[$kind]['fingerprint'])) {
            throw ValidationException::withMessages(['c2n' => 'Exact preview and explicit decision confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0006'))->apply($kind, $this->c2nProof, $this->c2nPreviews[$kind]['fingerprint']);
        unset($this->c2nPreviews[$kind]);
        $this->c2nConfirmed[$kind] = false;
        Notification::make()->title('Receipt exact C2N tersimpan & dibaca ulang')
            ->body('Native/archive/approval/external changes:0. Semua histori dan permanent skips tetap.')->success()->send();
    }

    #[Locked]
    public array $blahbatuh147Previews = [];

    public array $blahbatuh147Proof = [];

    public array $blahbatuh147Confirmed = [];

    #[Locked]
    public array $ersa147Preview = [];

    public array $ersa147Proof = [];

    public bool $ersa147Confirmed = false;

    public function previewErsa147(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'), 403);
        $this->ersa147Confirmed = false;
        $this->ersa147Preview = app(\App\Support\PrivateAdapters::className('adapter_0010'))->preview($this->ersa147Proof);
    }

    public function applyErsa147(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'), 403);
        if (! $this->ersa147Confirmed || empty($this->ersa147Preview['fingerprint'])) {
            throw ValidationException::withMessages(['ersa147' => 'Exact three-offer preview and scoped owner confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0010'))->apply($this->ersa147Proof, $this->ersa147Preview['fingerprint']);
        $this->ersa147Preview = [];
        $this->ersa147Confirmed = false;
        Notification::make()->title('Tiga mapping Ersa147 tersimpan dan dibaca ulang')->success()->send();
    }

    #[Locked]
    public array $blahbatuh147TimePreview = [];

    public bool $blahbatuh147TimeConfirmed = false;

    public function previewBlahbatuh147Time(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'), 403);
        $this->blahbatuh147TimeConfirmed = false;
        $this->blahbatuh147TimePreview = app(\App\Support\PrivateAdapters::className('adapter_0005'))->previewTimeRepair();
    }

    public function applyBlahbatuh147Time(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'), 403);
        if (! $this->blahbatuh147TimeConfirmed || empty($this->blahbatuh147TimePreview['fingerprint'])) {
            throw ValidationException::withMessages(['blahbatuh147' => 'Exact timestamp repair preview and confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0005'))->applyTimeRepair($this->blahbatuh147TimePreview['fingerprint']);
        $this->blahbatuh147TimePreview = [];
        $this->blahbatuh147TimeConfirmed = false;
        Notification::make()->title('Waktu exact Ni147 dinormalisasi dan dibaca ulang')->success()->send();
    }

    public function previewBlahbatuh147(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'), 403);
        $this->blahbatuh147Confirmed[$kind] = false;
        $this->blahbatuh147Previews[$kind] = app(\App\Support\PrivateAdapters::className('adapter_0005'))->preview($kind, $this->blahbatuh147Proof);
    }

    public function applyBlahbatuh147(string $kind): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0014'), 403);
        if (! ($this->blahbatuh147Confirmed[$kind] ?? false) || empty($this->blahbatuh147Previews[$kind]['fingerprint'])) {
            throw ValidationException::withMessages(['blahbatuh147' => 'Exact preview and scoped confirmation required.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0005'))->apply($kind, $this->blahbatuh147Proof, $this->blahbatuh147Previews[$kind]['fingerprint']);
        unset($this->blahbatuh147Previews[$kind]);
        $this->blahbatuh147Confirmed[$kind] = false;
        Notification::make()->title('Receipt exact Blahbatuh147 tersimpan & dibaca ulang')->success()->send();
    }

    #[Locked]
    public ?int $referenceId = null;

    #[Locked]
    public array $referencePreview = [];

    public array $referenceForm = [];

    public bool $referenceConfirmed = false;

    #[Locked]
    public array $legacyAlias275Preview = [];

    public array $legacyAlias275Proof = ['owner_at' => '', 'buyer_at' => ''];

    public bool $legacyAlias275Confirmed = false;

    #[Locked]
    public array $legacyAlias254Preview = [];

    public array $legacyAlias254Proof = ['owner_at' => '', 'buyer_at' => ''];

    public bool $legacyAlias254Confirmed = false;

    public function previewLegacyAlias254(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0022'), 422);
        $this->legacyAlias254Confirmed = false;
        $this->legacyAlias254Preview = app(\App\Support\PrivateAdapters::className('adapter_0019'))->preview($this->legacyAlias254Proof);
    }

    public function applyLegacyAlias254(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0022'), 422);
        if (! $this->legacyAlias254Confirmed || empty($this->legacyAlias254Preview['fingerprint'])) {
            throw ValidationException::withMessages(['legacyAlias' => 'Preview fresh dan konfirmasi exact alias wajib; bukan izin merge offer independen.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0019'))->apply($this->legacyAlias254Proof, $this->legacyAlias254Preview['fingerprint']);
        $this->legacyAlias254Preview = [];
        $this->legacyAlias254Confirmed = false;
        Notification::make()->title('Alias arsip254 tersimpan & dibaca ulang: '.$receipt['pair']['archive_item'].' → '.$receipt['pair']['canonical_item'])
            ->body('Satu offer; dua URL dan seluruh histori tetap. Facebook, approval, baseline, archive dan reservations tidak diubah.')->success()->send();
    }

    #[Locked]
    public array $ni275ContinuationPreview = [];

    public array $ni275ContinuationProof = ['july_owner_at' => '', 'july_buyer_at' => '', 'august_owner_at' => '', 'august_buyer_at' => ''];

    public bool $ni275ContinuationConfirmed = false;

    public function previewNi275Continuation(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'), 422);
        $this->ni275ContinuationConfirmed = false;
        $this->ni275ContinuationPreview = app(\App\Support\PrivateAdapters::className('adapter_0025'))->preview($this->ni275ContinuationProof);
    }

    public function applyNi275Continuation(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'), 422);
        if (! $this->ni275ContinuationConfirmed || empty($this->ni275ContinuationPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ni275Continuation' => 'Preview fresh dan konfirmasi exception exact Ni275 wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0025'))->apply($this->ni275ContinuationProof, $this->ni275ContinuationPreview['fingerprint']);
        $this->ni275ContinuationPreview = [];
        $this->ni275ContinuationConfirmed = false;
        Notification::make()->title('Receipt Ni275 tersimpan & dibaca ulang')
            ->body('Satu extra historical slot menuju target3; skip, semua native/arsip dan histori tetap. Tidak ada aksi Facebook.')->success()->send();
    }

    #[Locked]
    public array $n7vPreview = [];

    public array $n7vConfirmed = [];

    private function n7vService(string $seller): \App\PrivateAdapters\Adapter0037
    {
        abort_unless(auth()->user()?->role === 'Admin', 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0009'), 403);

        return match ($seller) {
            \App\Support\RuntimePolicy::text('texts.setting_0430') => app(\App\Support\PrivateAdapters::className('adapter_0031')),
            \App\Support\RuntimePolicy::text('texts.setting_0114') => app(\App\Support\PrivateAdapters::className('adapter_0054')),
            default => abort(403),
        };
    }

    public function previewN7v(string $seller): void
    {
        $service = $this->n7vService($seller);
        $this->n7vConfirmed[$seller] = false;
        $this->n7vPreview[$seller] = $service->preview();
    }

    public function applyN7v(string $seller): void
    {
        $service = $this->n7vService($seller);
        if (empty($this->n7vPreview[$seller]['fingerprint']) || ! ($this->n7vConfirmed[$seller] ?? false)) {
            throw ValidationException::withMessages(['n7v' => 'Preview exact N7V dan konfirmasi keputusan owner wajib.']);
        }
        $service->apply($this->n7vPreview[$seller]['fingerprint']);
        unset($this->n7vPreview[$seller]);
        $this->n7vConfirmed[$seller] = false;
        Notification::make()->title('Receipt exact N7V tersimpan & dibaca ulang')->success()->send();
    }

    public array $pakyan275DeletionPreview = [];

    public bool $pakyan275DeletionConfirmed = false;

    public function previewPakyan275Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'), 422);
        $this->pakyan275DeletionConfirmed = false;
        $this->pakyan275DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0045'))->preview();
    }

    public function applyPakyan275Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'), 422);
        if (! $this->pakyan275DeletionConfirmed || empty($this->pakyan275DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Preview exact arsip Pakyan275 dan konfirmasi baru wajib.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0045'))->apply($this->pakyan275DeletionPreview['fingerprint']);
        $this->pakyan275DeletionPreview = [];
        $this->pakyan275DeletionConfirmed = false;
        Notification::make()->title('Receipt arsip Pakyan275 tersimpan & dibaca ulang')
            ->body($receipt['archive_reference_count'].' exact archive reference; semua histori tetap. Tidak ada aksi Facebook atau approval baru.')->success()->send();
    }

    #[Locked]
    public array $pakyan259DeletionPreview = [];

    public bool $pakyan259DeletionConfirmed = false;

    public function previewPakyan259Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0029'), 422);
        $this->pakyan259DeletionConfirmed = false;
        $this->pakyan259DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0041'))->preview();
    }

    public function applyPakyan259Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0029'), 422);
        if (! $this->pakyan259DeletionConfirmed || empty($this->pakyan259DeletionPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Preview exact arsip Pakyan259 dan konfirmasi baru wajib.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0041'))->apply($this->pakyan259DeletionPreview['fingerprint']);
        $this->pakyan259DeletionPreview = [];
        $this->pakyan259DeletionConfirmed = false;
        Notification::make()->title('Receipt arsip Pakyan259 tersimpan & dibaca ulang')
            ->body($receipt['archive_reference_count'].' exact archive reference; semua histori tetap. Tidak ada aksi Facebook atau approval baru.')->success()->send();
    }

    public function previewLegacyAlias275(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'), 422);
        $this->legacyAlias275Confirmed = false;
        $this->legacyAlias275Preview = app(\App\Support\PrivateAdapters::className('adapter_0020'))->preview($this->legacyAlias275Proof);
    }

    public function applyLegacyAlias275(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0010'), 422);
        if (! $this->legacyAlias275Confirmed || empty($this->legacyAlias275Preview['fingerprint'])) {
            throw ValidationException::withMessages(['legacyAlias' => 'Preview fresh dan konfirmasi exact alias wajib; bukan izin merge offer independen.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0020'))->apply($this->legacyAlias275Proof, $this->legacyAlias275Preview['fingerprint']);
        $this->legacyAlias275Preview = [];
        $this->legacyAlias275Confirmed = false;
        Notification::make()->title('Alias arsip275 tersimpan & dibaca ulang: '.$receipt['pair']['archive_item'].' → '.$receipt['pair']['canonical_item'])
            ->body('Satu offer; dua URL dan seluruh histori tetap. Facebook, approval, archive dan reservations tidak diubah.')->success()->send();
    }

    public function openReferenceLink(int $listingId): void
    {
        abort_unless(static::canAccess(), 403);
        $listing = FbMarketplaceListing::findOrFail($listingId);
        abort_if($listing->protected, 403);
        $this->referenceId = $listing->id;
        $this->referencePreview = [];
        $this->referenceConfirmed = false;
        $this->referenceForm = ['marketplace_url' => '', 'group_url' => '', 'owner_at' => '',
            'buyer_at' => '', 'buyer_seller_id' => '', 'evidence' => ''];
    }

    public function previewReferenceLink(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->referenceId, 422);
        $this->referenceConfirmed = false;
        $this->referencePreview = app(\App\Support\PrivateAdapters::className('adapter_0056'))->preview($this->referenceId, $this->referenceForm);
    }

    public function applyReferenceLink(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->referenceId || ! $this->referenceConfirmed || empty($this->referencePreview['fingerprint'])) {
            throw ValidationException::withMessages(['referenceLink' => 'Preview dan konfirmasi hubungan destination wajib; bukan merge berdasarkan judul/foto.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0056'))->apply($this->referenceId, $this->referenceForm, $this->referencePreview['fingerprint']);
        $this->referenceId = null;
        $this->referenceForm = $this->referencePreview = [];
        $this->referenceConfirmed = false;
        Notification::make()->title('Reference link tersimpan & dibaca ulang: '.$receipt['reference_item'].' → '.$receipt['marketplace_item'])
            ->body('Satu underlying offer; kedua URL/status/histori tetap. Tidak ada aksi Facebook atau approval baru.')->success()->send();
    }

    #[Locked]
    public array $holdReleasePreview = [];

    #[Locked]
    public array $ownerDeletionPreview = [];

    public bool $ownerDeletionConfirmed = false;

    #[Locked]
    public array $niWayan327DeletionPreview = [];

    public bool $niWayan327DeletionConfirmed = false;

    #[Locked]
    public array $niWayan363DeletionPreview = [];

    public bool $niWayan363DeletionConfirmed = false;

    #[Locked]
    public array $niWayan342DeletionPreview = [];

    public bool $niWayan342DeletionConfirmed = false;

    #[Locked]
    public array $ni342ExtraPreview = [];

    public bool $ni342ExtraConfirmed = false;

    public function previewNi342Extra(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0021'), 403);
        $this->ni342ExtraConfirmed = false;
        $this->ni342ExtraPreview = app(\App\Support\PrivateAdapters::className('adapter_0029'))->preview();
    }

    public function applyNi342Extra(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0021'), 403);
        if (! $this->ni342ExtraConfirmed || empty($this->ni342ExtraPreview['fingerprint'])) {
            throw ValidationException::withMessages(['ni342Extra' => 'Preview exact dan konfirmasi satu extra slot wajib.']);
        }
        app(\App\Support\PrivateAdapters::className('adapter_0029'))->apply($this->ni342ExtraPreview['fingerprint']);
        $this->ni342ExtraPreview = [];
        $this->ni342ExtraConfirmed = false;
        Notification::make()->title('Receipt satu extra slot Ni342 tersimpan; histori tetap')->success()->send();
    }

    #[Locked]
    public array $pakyan363CDeletionPreview = [];

    public bool $pakyan363CDeletionConfirmed = false;

    #[Locked]
    public array $pakyan264DeletionPreview = [];

    public bool $pakyan264DeletionConfirmed = false;

    #[Locked]
    public array $pakyan263DeletionPreview = [];

    public bool $pakyan263DeletionConfirmed = false;

    #[Locked]
    public array $beng315DeletionPreview = [];

    public array $beng315DeletionConfirmed = [];

    private function beng315Deletion(string $seller): \App\PrivateAdapters\Adapter0037
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0007'), 422);

        return match ($seller) {
            \App\Support\RuntimePolicy::text('texts.setting_0430') => app(\App\Support\PrivateAdapters::className('adapter_0026')),
            \App\Support\RuntimePolicy::text('texts.setting_0114') => app(\App\Support\PrivateAdapters::className('adapter_0050')),
            default => abort(422),
        };
    }

    public function previewBeng315Deletion(string $seller): void
    {
        $service = $this->beng315Deletion($seller);
        $this->beng315DeletionConfirmed[$seller] = false;
        $this->beng315DeletionPreview[$seller] = $service->preview();
    }

    public function applyBeng315Deletion(string $seller): void
    {
        $service = $this->beng315Deletion($seller);
        if (empty($this->beng315DeletionPreview[$seller]['fingerprint']) || ! ($this->beng315DeletionConfirmed[$seller] ?? false)) {
            throw ValidationException::withMessages(['ownerDeletion' => \App\Support\RuntimePolicy::text('texts.setting_0248')]);
        }
        $receipt = $service->apply($this->beng315DeletionPreview[$seller]['fingerprint']);
        unset($this->beng315DeletionPreview[$seller]);
        $this->beng315DeletionConfirmed[$seller] = false;
        Notification::make()->title(\App\Support\RuntimePolicy::text('texts.setting_0223').$seller.': owner-reported deleted')
            ->body($receipt['native_count'].' exact native; seluruh histori dan alias uncertainty tetap. Receipt dibaca ulang; tidak menghapus/posting di Facebook.')->success()->send();
    }

    public function previewPakyan263Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->pakyan263DeletionConfirmed = false;
        $this->pakyan263DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0042'))->preview();
    }

    public function applyPakyan263Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->pakyan263DeletionPreview['fingerprint']) || ! $this->pakyan263DeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Preview exact Pakyan263 dan konfirmasi wajib.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0042'))->apply($this->pakyan263DeletionPreview['fingerprint']);
        $this->pakyan263DeletionPreview = [];
        $this->pakyan263DeletionConfirmed = false;
        Notification::make()->title('Pakyan263: owner-reported deleted')
            ->body($receipt['native_count'].' native, '.$receipt['archive_reference_count'].' referensi arsip; histori/alias uncertainty tetap. Tidak menghapus Facebook.')->success()->send();
    }

    public function previewPakyan264Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->pakyan264DeletionConfirmed = false;
        $this->pakyan264DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0043'))->preview();
    }

    public function applyPakyan264Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->pakyan264DeletionPreview['fingerprint']) || ! $this->pakyan264DeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Preview exact Pakyan264 dan konfirmasi wajib.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0043'))->apply($this->pakyan264DeletionPreview['fingerprint']);
        $this->pakyan264DeletionPreview = [];
        $this->pakyan264DeletionConfirmed = false;
        Notification::make()->title('Pakyan264: owner-reported deleted')
            ->body($receipt['native_count'].' native, '.$receipt['archive_reference_count'].' referensi arsip; histori/alias uncertainty tetap. Tidak menghapus Facebook.')->success()->send();
    }

    public function previewPakyan363CDeletion(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->pakyan363CDeletionConfirmed = false;
        $this->pakyan363CDeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0055'))->preview();
    }

    public function applyPakyan363CDeletion(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->pakyan363CDeletionPreview['fingerprint']) || ! $this->pakyan363CDeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Preview exact Pakyan363/C dan konfirmasi wajib.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0055'))->apply($this->pakyan363CDeletionPreview['fingerprint']);
        $this->pakyan363CDeletionPreview = [];
        $this->pakyan363CDeletionConfirmed = false;
        Notification::make()->title('Pakyan363/C: owner-reported deleted')
            ->body($receipt['archive_reference_count'].' referensi arsip; histori penolakan tetap. Bukan aksi/verifikasi penghapusan Facebook.')->success()->send();
    }

    public function previewNiWayan363Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->niWayan363DeletionConfirmed = false;
        $this->niWayan363DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0034'))->preview();
    }

    public function previewNiWayan342Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0021'), 403);
        $this->niWayan342DeletionConfirmed = false;
        $this->niWayan342DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0028'))->preview();
    }

    public function applyNiWayan342Deletion(): void
    {
        abort_unless(static::canAccess() && $this->propertyId === \App\Support\RuntimePolicy::integer('integers.setting_0021'), 403);
        if (empty($this->niWayan342DeletionPreview['fingerprint']) || ! $this->niWayan342DeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => \App\Support\RuntimePolicy::text('texts.setting_0266')]);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0028'))->apply($this->niWayan342DeletionPreview['fingerprint']);
        $this->niWayan342DeletionPreview = [];
        $this->niWayan342DeletionConfirmed = false;
        Notification::make()->title($receipt['native_count'].\App\Support\RuntimePolicy::text('texts.setting_0216'))
            ->body('Histori tetap; C rejected tetap memakai satu slot. Maksimal dua replacement terverifikasi, bukan tiga.')->success()->send();
    }

    public function applyNiWayan363Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->niWayan363DeletionPreview['fingerprint']) || ! $this->niWayan363DeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => \App\Support\RuntimePolicy::text('texts.setting_0038')]);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0034'))->apply($this->niWayan363DeletionPreview['fingerprint']);
        $this->niWayan363DeletionPreview = [];
        $this->niWayan363DeletionConfirmed = false;
        Notification::make()->title($receipt['native_count'].\App\Support\RuntimePolicy::text('texts.setting_0048'))
            ->body('Histori dipertahankan; receipt dibaca ulang. Bukan aksi/verifikasi penghapusan Facebook.')->success()->send();
    }

    public function previewNiWayan327Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->niWayan327DeletionConfirmed = false;
        $this->niWayan327DeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0027'))->preview();
    }

    public function applyNiWayan327Deletion(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->niWayan327DeletionPreview['fingerprint']) || ! $this->niWayan327DeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => \App\Support\RuntimePolicy::text('texts.setting_0476')]);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0027'))->apply($this->niWayan327DeletionPreview['fingerprint']);
        $this->niWayan327DeletionPreview = [];
        $this->niWayan327DeletionConfirmed = false;
        Notification::make()->title($receipt['native_count'].\App\Support\RuntimePolicy::text('texts.setting_0497'))
            ->body('Histori dipertahankan; receipt dibaca ulang. Bukan aksi/verifikasi penghapusan Facebook.')->success()->send();
    }

    public function previewOwnerDeletions(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->ownerDeletionConfirmed = false;
        $this->ownerDeletionPreview = app(\App\Support\PrivateAdapters::className('adapter_0037'))->preview();
    }

    public function applyOwnerDeletions(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->ownerDeletionPreview['fingerprint']) || ! $this->ownerDeletionConfirmed) {
            throw ValidationException::withMessages(['ownerDeletion' => 'Preview exact dan konfirmasi checkbox wajib sebelum mencatat keputusan owner.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0037'))->apply($this->ownerDeletionPreview['fingerprint']);
        $this->ownerDeletionPreview = [];
        $this->ownerDeletionConfirmed = false;
        Notification::make()->title($receipt['native_count'].\App\Support\RuntimePolicy::text('texts.setting_0135'))
            ->body('Histori/arsip dipertahankan. Bukan aksi/verifikasi penghapusan Facebook. Receipt dibaca ulang.')->success()->send();
    }

    public function previewInternalHolds(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->holdReleasePreview = app(\App\Support\PrivateAdapters::className('adapter_0017'))->preview();
    }

    public function releaseInternalHolds(): void
    {
        abort_unless(static::canAccess(), 403);
        if (empty($this->holdReleasePreview['fingerprint'])) {
            throw ValidationException::withMessages(['internalHoldRelease' => 'Preview wajib sebelum pelepasan hold.']);
        }
        $receipt = app(\App\Support\PrivateAdapters::className('adapter_0017'))->release($this->holdReleasePreview['fingerprint']);
        $this->holdReleasePreview = [];
        Notification::make()->title($receipt['candidate_count'].' internal content holds dilepas; '.$receipt['mapping_hold_items'].' mapping holds diwaive')
            ->body('Skips/accepted exceptions, histori dan seluruh bukti Facebook tetap. Receipt dibaca ulang.')->success()->send();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Sosial Media';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->beng276Proof = [\App\Support\RuntimePolicy::text('texts.profile_0005') => ['owner_at' => '', 'buyer_at' => ''], \App\Support\RuntimePolicy::text('texts.profile_0007') => ['owner_at' => '', 'buyer_at' => '']];
    }

    public function importLegacy(): void
    {
        abort_unless(static::canAccess(), 403);
        $count = app(\App\Support\PrivateAdapters::className('adapter_0063'))->importLegacy();
        Notification::make()->title($count.' record legacy disalin; histori/holds/skips dipertahankan')->success()->send();
    }

    public function openForm(int $propertyId, ?int $listingId = null): void
    {
        abort_unless(static::canAccess(), 403);
        $property = Property::withTrashed()->findOrFail($propertyId);
        $listing = $listingId ? FbMarketplaceListing::where('property_id', $propertyId)->findOrFail($listingId) : null;
        abort_if($listing?->protected, 403);
        $this->editingId = $listing?->id;
        $this->editingVersion = $listing?->version;
        $this->sourceHash = hash('sha256', json_encode(app(\App\Support\PrivateAdapters::className('adapter_0063'))->snapshot($property), JSON_THROW_ON_ERROR));
        $this->form = ['property_id' => $propertyId, 'seller_id' => $listing?->seller_id ?? '',
            'url' => $listing?->url ?? '', 'status' => $listing?->status ?? 'under_review',
            'observed_at' => now()->toIso8601String(), 'submitted_at' => $listing?->submitted_at?->toIso8601String() ?? '',
            'owner_verified_at' => '', 'buyer_verified_at' => '', 'buyer_seller_id' => '',
            'evidence' => '', 'aligned' => false];
    }

    public function saveObservation(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['form.property_id' => 'required|integer|exists:properties,id',
            'form.seller_id' => 'required|string', 'form.url' => 'required|string|max:500',
            'form.status' => 'required|string', 'form.evidence' => 'required|string|min:20|max:10000',
            'form.observed_at' => 'required|date', 'form.submitted_at' => 'nullable|date',
            'form.owner_verified_at' => 'nullable|date', 'form.buyer_verified_at' => 'nullable|date',
            'form.buyer_seller_id' => 'nullable|string', 'form.aligned' => 'boolean']);
        $saved = app(\App\Support\PrivateAdapters::className('adapter_0063'))->record([...$this->form, 'source_hash' => $this->sourceHash], $this->editingId, $this->editingVersion);
                                                                                        
        $this->editingId = null;
        $this->editingVersion = null;
        $this->form = [];
        Notification::make()->title('Exact item '.$saved->item_id.' tersimpan, versi '.$saved->version)
            ->body('Facebook tidak diubah oleh form ini. Hasil dan histori dibaca ulang dari database.')->success()->send();
    }

    public function rows()
    {
        abort_unless(static::canAccess(), 403);

        return FbMarketplaceListing::with('property:id,title,slug,status,harga_jual,harga_per,type,hide_price')
            ->when($this->propertyId, fn ($q) => $q->where('property_id', $this->propertyId))
            ->orderBy('property_id')->orderBy('seller_id')->orderBy('id')->paginate(30);
    }
}
