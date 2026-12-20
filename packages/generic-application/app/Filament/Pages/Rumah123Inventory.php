<?php

namespace App\Filament\Pages;

use App\Models\RecurringIssueState;
use App\Services\RecurringIssues\Rumah123Register;
use App\Services\RecurringIssues\Rumah123TitlePriceSync;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Rumah123Inventory extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?string $navigationLabel = 'Inventaris Rumah123';

    protected static ?string $title = 'Inventaris Rumah123';

    protected static ?string $slug = 'rumah123-inventory';

    protected string $view = 'filament.pages.rumah123-inventory';

    public string $importJson = '';

    #[Locked]
    public string $registerVersion = '';

    #[Locked]
    public ?array $preview = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Sistem';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->registerVersion = app(Rumah123Register::class)->manifest()['register_version'];
    }

    private function imported(array $old): array
    {
        try {
            if (strlen($this->importJson) > 5_000_000) {
                throw new \RuntimeException('Maximum 5 MB.');
            }

            return app(Rumah123Register::class)->merge($old, json_decode($this->importJson, true, flags: JSON_THROW_ON_ERROR));
        } catch (\Throwable $error) {
            throw ValidationException::withMessages(['importJson' => $error->getMessage()]);
        }
    }

    public function previewImport(): void
    {
        abort_unless(static::canAccess(), 403);
        $new = $this->imported(RecurringIssueState::where('key', Rumah123Register::KEY)->first()?->payload ?? []);
        $this->preview = ['version' => app(Rumah123Register::class)->version($new), 'listings' => count($new['listings']),
            'mapped' => count(array_filter($new['listings'], fn ($r) => isset($r['mapping']))), 'coverage' => $new['coverage'] ?? null,
            'external_actions' => 0, 'property_changes' => 0];
    }

    public function saveImport(): void
    {
        $this->persist(fn ($old) => $this->imported($old));
    }

    public function acceptHistoricalBaseline(): void
    {
        $this->persist(fn ($old) => app(Rumah123TitlePriceSync::class)->acceptHistory($old, app(Rumah123Register::class)->manifest($old)));
    }

    private function persist(callable $change): void
    {
        abort_unless(static::canAccess(), 403);
        $lock = Cache::lock('recurring-ledger:'.Rumah123Register::KEY, 60);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['importJson' => 'Register busy. Reload and retry.']);
        }
        try {
            $version = DB::transaction(function () use ($change) {
                $state = RecurringIssueState::where('key', Rumah123Register::KEY)->lockForUpdate()->first();
                $old = $state?->payload ?? [];
                $service = app(Rumah123Register::class);
                if ($this->registerVersion !== $service->version($old)) {
                    throw ValidationException::withMessages(['importJson' => 'Register changed. Reload; no newer history was overwritten.']);
                }
                $new = $change($old);
                if ($service->version($new) !== $service->version($old)) {
                    RecurringIssueState::firstOrCreate(['key' => 'rumah123-backup:'.$this->registerVersion], ['payload' => $old]);
                    RecurringIssueState::updateOrCreate(['key' => Rumah123Register::KEY], ['payload' => $new]);
                }
                                                                                              
                $actual = RecurringIssueState::where('key', Rumah123Register::KEY)->useWritePdo()->first()?->payload ?? [];
                if ($service->version($new) !== $service->version($actual)) {
                    throw ValidationException::withMessages(['importJson' => 'Register write did not read back. Input retained; nothing acknowledged. Reload before retrying.']);
                }

                return $service->version($actual);
            });
            $this->registerVersion = $version;
            $this->preview = null;
            $this->importJson = '';
        } catch (ValidationException $error) {
            throw $error;
        } catch (\Throwable $error) {
            report($error);
            throw ValidationException::withMessages(['importJson' => 'Register could not be confirmed. Input retained; reload and inspect persistence before retrying.']);
        } finally {
            $lock->release();
        }
        Notification::make()->title('Register Rumah123 tersimpan; iklan dan properti tidak diubah')->success()->send();
    }

    public function inventory(): array
    {
        abort_unless(static::canAccess(), 403);

        return app(Rumah123Register::class)->manifest();
    }

    public function titlePriceWorklist(): array
    {
        return app(Rumah123Register::class)->reviewWorklist($this->inventory());
    }
}
