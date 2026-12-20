<?php

namespace App\Filament\Pages;

use App\Models\IssueCompletionCheck;
use App\Models\RecurringIssueRun;
use App\Models\RecurringIssueState;
use App\Services\RecurringIssues\MarketplaceAuditRegister;
use App\Services\RecurringIssues\MarketplaceLedgerEditor;
use App\Services\RecurringIssues\MarketplaceMonitorSnapshot;
use App\Services\RecurringIssues\MarketplaceRenewalQueue;
use App\Services\RecurringIssues\RecurringNodePlanner;
use App\Services\RecurringIssues\RecurringSchedule;
use App\Services\RecurringIssues\RecurringTaskCatalog;
use App\Services\RecurringIssues\RecurringTaskRenderer;
use App\Services\RecurringIssues\Rumah123TitlePriceSync;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class RecurringIssueMonitor extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Scheduler Issue';

    protected static ?string $title = 'Scheduler Issue Organisasi';

    protected static ?string $slug = 'recurring-issue-monitor';

    protected string $view = 'filament.pages.recurring-issue-monitor';

    public ?array $data = [];

    #[Locked]
    public ?string $ledgerVersion = null;

    #[Locked]
    public array $ledgerSummary = [];

    #[Locked]
    public bool $largeLedger = false;

    public string $auditImportJson = '';

    public string $renewalQueueJson = '';

    public string $seratusRenewalQueueJson = '';

    #[Locked]
    public string $seratusRenewalQueueVersion = '';

    #[Locked]
    public string $renewalQueueVersion = '';

    #[Locked]
    public ?array $auditPreview = null;

    private array $monitorSnapshots = [];

    private function ledgerSnapshot(string $key): array
    {
        return $this->monitorSnapshots[$key] ??= app(MarketplaceMonitorSnapshot::class)->read($key);
    }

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
        $this->form->fill(['ledger_key' => 'marketplace-properties']);
        $this->loadLedger('marketplace-properties');
        $this->renewalQueueVersion = app(MarketplaceRenewalQueue::class)->manifest()['sha256'];
        $this->seratusRenewalQueueVersion = app(MarketplaceRenewalQueue::class)->manifest(MarketplaceRenewalQueue::SERATUS_TASK)['sha256'];
    }

    public function saveRenewalQueue(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['renewalQueueJson' => 'required|string|max:20000']);
        try {
            $input = json_decode($this->renewalQueueJson, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($input)) {
                throw new \InvalidArgumentException('Object JSON diperlukan.');
            }
            $saved = app(MarketplaceRenewalQueue::class)->record($input, $this->renewalQueueVersion);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['renewalQueueJson' => implode(' ', $e->validator->errors()->all())]);
        } catch (\JsonException|\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['renewalQueueJson' => 'Receipt tidak valid: '.$e->getMessage()]);
        }
        $this->renewalQueueVersion = $saved['sha256'];
        $this->renewalQueueJson = '';
        Notification::make()->title('Receipt queue tersimpan dan dibaca balik')
            ->body('Tidak mengubah Facebook, inventory, approval, skips, holds atau spreadsheet.')->success()->send();
    }

    public function saveSeratusRenewalQueue(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['seratusRenewalQueueJson' => 'required|string|max:20000']);
        try {
            $input = json_decode($this->seratusRenewalQueueJson, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($input)) {
                throw new \InvalidArgumentException('Object JSON diperlukan.');
            }
            $saved = app(MarketplaceRenewalQueue::class)->record($input, $this->seratusRenewalQueueVersion, MarketplaceRenewalQueue::SERATUS_TASK);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['seratusRenewalQueueJson' => implode(' ', $e->validator->errors()->all())]);
        } catch (\JsonException|\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['seratusRenewalQueueJson' => 'Receipt tidak valid: '.$e->getMessage()]);
        }
        $this->seratusRenewalQueueVersion = $saved['sha256'];
        $this->seratusRenewalQueueJson = '';
        Notification::make()->title('Receipt queue tersimpan dan dibaca balik')
            ->body('Tidak mengubah Facebook, inventory, approval, skips, holds atau spreadsheet.')->success()->send();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('ledger_key')->label('Ledger')->options([
                'marketplace-properties' => 'Marketplace properti (3 akun aktif; histori tetap)',
                'marketplace-lelang' => 'Marketplace Info Lelang',
            ])->required()->live()->afterStateUpdated(fn ($state) => $this->loadLedger($state)),
            Textarea::make('ledger_json')->label('Ledger persisten (JSON)')->rows(18)->required()->visible(fn () => ! $this->largeLedger)
                ->helperText('Catat URL/status aktual, bukan file .github/data lama. Inventaris owner wajib lengkap dan diverifikasi ≤24 jam. Hold legacy/unmatched hanya dapat dibatasi per properti melalui planning_holds dengan exact seller/item dan semua possible_property_ids; scope tidak lengkap tetap menahan profil. Jangan buka permanent skips atau restamp bukti lama. Maksimum 3 upload/profil/hari WITA dan 3 submitted/reservasi per properti/profil lintas history; Sold/OOS/deleted tidak mereset batas. Panduan: docs/recurring-issues/marketplace-variants.md.'),
        ])->statePath('data');
    }

    public function loadLedger(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($key, ['marketplace-properties', 'marketplace-lelang'], true), 422);
        unset($this->monitorSnapshots[$key]);
        $snapshot = $this->ledgerSnapshot($key);
        $this->ledgerSummary = $snapshot['summary'];
        $this->ledgerVersion = $this->ledgerSummary['sha256'] ?? null;
        $this->largeLedger = ($this->ledgerSummary['bytes'] ?? 0) > MarketplaceLedgerEditor::INLINE_BYTES;
        $this->data['ledger_json'] = $snapshot['json'];
    }

    public function saveLedger(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->largeLedger) {
            throw ValidationException::withMessages(['data.ledger_json' => 'Ledger besar: gunakan preview/impor file privat; textarea tidak dimuat.']);
        }
        $form = $this->form->getState();
        $key = $form['ledger_key'];
        abort_unless(in_array($key, ['marketplace-properties', 'marketplace-lelang'], true), 422);
        try {
            $payload = json_decode($form['ledger_json'], true, flags: JSON_THROW_ON_ERROR);
            app(RecurringNodePlanner::class)->validateLedger($payload);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['data.ledger_json' => 'JSON/assignment tidak valid; ledger lama tidak diubah.']);
        }
        $lock = Cache::lock('recurring-ledger:'.$key, 600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['data.ledger_json' => 'Planner sedang berjalan. Muat ulang dan coba setelah selesai.']);
        }
        try {
            app(\App\Support\PrivateAdapters::className('adapter_0063'))->assertLegacyWritable($key);
            $state = RecurringIssueState::where('key', $key)->first();
            if (! $state || $this->ledgerVersion !== hash('sha256', json_encode($state->payload))) {
                throw ValidationException::withMessages(['data.ledger_json' => 'Ledger belum diimpor atau telah berubah. Muat ulang agar progres baru tidak tertimpa.']);
            }
                                                                       
            RecurringIssueState::updateOrCreate(['key' => $key.':before-manual-edit'], ['payload' => $state->payload]);
            $state->update(['payload' => $payload]);
            $this->loadLedger($key);
        } finally {
            $lock->release();
        }
        Notification::make()->title('Ledger tersimpan')->success()->send();
    }

    private function auditedLedger(array $ledger): array
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(($this->data['ledger_key'] ?? null) === 'marketplace-properties', 422);
        if (strlen($this->auditImportJson) > 5_000_000) {
            throw ValidationException::withMessages(['auditImportJson' => 'Audit terlalu besar (maksimum 5 MB).']);
        }
        try {
            return app(MarketplaceAuditRegister::class)->merge($ledger, json_decode($this->auditImportJson, true, flags: JSON_THROW_ON_ERROR));
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['auditImportJson' => 'Audit ditolak: '.$e->getMessage()]);
        }
    }

    public function previewAuditImport(): void
    {
        abort_unless(static::canAccess(), 403);
        $ledger = RecurringIssueState::where('key', 'marketplace-properties')->firstOrFail()->payload;
        $new = $this->auditedLedger($ledger);
        $this->auditPreview = [
            'version' => MarketplaceAuditRegister::VERSION,
            'assignments_preserved' => ($ledger['assignments'] ?? []) === ($new['assignments'] ?? []),
            'profiles' => array_map(fn ($p) => [
                'account' => $p['account'], 'verified_at' => $p['verified_at'],
                'observations' => count($p['audit_observations'] ?? []), 'mapped' => count($p['offers']),
                'unmatched' => count($p['unmatched_offer_urls']), 'non_property' => count($p['non_property_offer_urls'] ?? []),
                'planning_holds' => count($p['planning_holds'] ?? []),
            ], $new['marketplace_inventory']['profiles']),
        ];
    }

    public function importAudit(): void
    {
        abort_unless(static::canAccess(), 403);
        $lock = Cache::lock('recurring-ledger:marketplace-properties', 600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['auditImportJson' => 'Planner sedang berjalan; muat ulang sebelum impor.']);
        }
        try {
            app(\App\Support\PrivateAdapters::className('adapter_0063'))->assertLegacyWritable('marketplace-properties');
            $state = RecurringIssueState::where('key', 'marketplace-properties')->firstOrFail();
            if ($this->ledgerVersion !== hash('sha256', json_encode($state->payload))) {
                throw ValidationException::withMessages(['auditImportJson' => 'Ledger berubah; muat ulang. Tidak ada progres yang ditimpa.']);
            }
            $new = $this->auditedLedger($state->payload);
            RecurringIssueState::firstOrCreate(['key' => 'marketplace-audit-backup:'.$this->ledgerVersion], ['payload' => $state->payload]);
            $state->update(['payload' => $new]);
            $this->loadLedger('marketplace-properties');
            $this->auditPreview = null;
            $this->auditImportJson = '';
        } finally {
            $lock->release();
        }
        Notification::make()->title('Audit diimpor; assignment/history dipertahankan')->success()->send();
    }

    public function monitorData(): array
    {
        abort_unless(static::canAccess(), 403);

        return [
            'enabled' => (bool) config('recurring_issues.enabled'),
            'owner_paused_marketplace_creators' => collect(app(RecurringTaskCatalog::class)->all())
                ->whereIn('id', ['property.daily-lelang-marketplace-tasks', 'property.daily-lelang-marketplace-cleanup', 'property.weekly-fb-marketplace-other-products'])
                ->map(fn ($task) => ['id' => $task['id'], 'enabled' => $task['enabled'], 'reason' => $task['disabled_reason'] ?? null])
                ->values()->all(),
            'execution_context_version' => MarketplaceAuditRegister::VERSION,
            'marketplace_policy_files' => collect([
                'app/Services/RecurringIssues/Rumah123PriceReadback.php',
                'app/Services/RecurringIssues/Rumah123TitlePriceSync.php',
                'app/Services/RecurringIssues/Rumah123Renewal.php',
                'app/Services/RecurringIssues/Rumah123UploadOutbox.php',
                'app/Filament/Pages/Rumah123Inventory.php',
                'app/Jobs/CreatePropertyMarketplaceIssue.php',
                'app/Models/Property.php',
                \App\Support\PrivateAdapters::sourcePath('adapter_0063'),
                'database/migrations/2026_11_17_130000_add_fb_title_price_clock.php',
                '.github/scripts/plan-fb-marketplace-assignments.mjs',
                '.github/scripts/fb-marketplace-selection.mjs',
                '.github/scripts/fb-marketplace-variants.mjs',
                'app/Services/RecurringIssues/MarketplacePlanningHolds.php',
                'app/Services/RecurringIssues/MarketplaceAuditRegister.php',
                'app/Services/RecurringIssues/MarketplaceExistenceEvidence.php',
                'app/Services/RecurringIssues/ListingExecutionContext.php',
                'app/Services/RecurringIssues/MarketplaceLedgerEditor.php',
                'app/Services/RecurringIssues/MarketplaceLedgerDocument.php',
                'app/Services/RecurringIssues/RecurringStateStorage.php',
                'app/Models/RecurringIssueState.php',
                'app/Http/Controllers/MarketplaceLedgerImportController.php',
                'app/Http/Controllers/MarketplaceReceiptArchiveController.php',
                'app/Services/RecurringIssues/MarketplaceReceiptArchive.php',
                'app/Services/RecurringIssues/MarketplaceReceiptArchiveSpool.php',
                'app/Filament/Pages/RecurringIssueMonitor.php',
                'resources/views/marketplace-ledger-import.blade.php',
                'resources/views/filament/pages/recurring-issue-monitor.blade.php',
                'resources/recurring-issues/templates/web/property-weekly-marketplace-maintenance.md',
            ])->mapWithKeys(fn (string $path) => [$path => hash_file('sha256', base_path($path))])->all(),
            'marketplace_renewals' => $this->renewalPreview(),
            'seratus_marketplace_renewals' => $this->renewalPreview(MarketplaceRenewalQueue::SERATUS_TASK),
            'marketplace_maintenance' => $this->renewalPreview(\App\Support\RuntimePolicy::text('texts.setting_0421')),
            'rumah123_maintenance' => $this->renewalPreview('property.recurring-issue-review-rumah123'),
            'marketplace_report' => $this->ledgerSnapshot('marketplace-properties')['report'],
            'starts_at' => config('recurring_issues.starts_at'),
            'heartbeat' => RecurringIssueState::where('key', 'scheduler-heartbeat')->first()?->payload,
            'runs' => RecurringIssueRun::latest('updated_at')->limit(100)
                ->get(['id', 'task_id', 'scope', 'occurrence_at', 'status', 'attempts', 'issue_url', 'last_error']),
            'body_backups' => RecurringIssueState::where('key', 'like', 'issue-original:%')->latest()->limit(20)->get(),
            'completion_enabled' => (bool) config('recurring_issues.enabled') && (bool) config('recurring_issues.completion_reports_enabled', true),
            'completion_guard' => RecurringIssueState::where('key', 'issue-completion-guard')->first()?->payload,
            'completion_checks' => IssueCompletionCheck::latest('updated_at')->limit(100)->get(),
            'issue_operations_enabled' => (bool) config('issue_operations.enabled'),
            'issue_operations' => RecurringIssueState::where('key', 'like', 'issue-operations:%')->orderBy('key')->get()
                ->map(function ($state) {
                    $payload = $state->payload;

                    return ['key' => $state->key, 'payload' => array_intersect_key($payload, array_flip(['status', 'completed_at', 'requests', 'error']))];
                }),
        ];
    }

                                                                                   
    private function renewalPreview(?string $taskId = null): ?array
    {
        $taskId ??= \App\Support\RuntimePolicy::text('texts.setting_0372');
        $task = collect(app(RecurringTaskCatalog::class)->all())
            ->firstWhere('id', $taskId);
        if (! $task) {
            return null;
        }
        $activation = CarbonImmutable::parse($task['starts_at'], 'UTC');
        $due = app(RecurringSchedule::class)->latestDue($task, CarbonImmutable::now('UTC'), $activation);
        $preview = app(RecurringTaskRenderer::class)->render($task, $due ?? $activation)[0];

        return [
            'task_id' => $task['id'], 'enabled' => $task['enabled'],
            'starts_at' => $task['starts_at'], 'schedules_utc' => $task['schedules'],
            'latest_due' => $due?->toIso8601ZuluString(),
            'template_sha256' => hash_file('sha256', base_path($task['body_template'])),
            'preview_title' => $preview['title'], 'preview_body' => $preview['body'],
            'generation_decision' => $taskId === 'property.recurring-issue-review-rumah123'
                ? app(Rumah123TitlePriceSync::class)->generationDecision(null, $due ?? $activation)
                : (MarketplaceRenewalQueue::supports($taskId)
                    ? app(MarketplaceRenewalQueue::class)->generationDecision($due ?? $activation, $taskId) : null),
            'superseded_tasks' => collect(app(RecurringTaskCatalog::class)->all())->whereIn('id', $task['supersedes_task_ids'] ?? [])->map(fn ($old) => ['id' => $old['id'], 'enabled' => $old['enabled']])->values()->all(),
        ];
    }
}
