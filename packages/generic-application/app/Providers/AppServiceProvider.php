<?php

namespace App\Providers;

use App\Contracts\CatalogueModelWrites;
use App\Contracts\MediaDiskPreparation;
use App\Filesystem\R2Filesystem;
use App\PrivateRuntime\Catalogue\OperationalModelWrites;
use App\PrivateRuntime\Catalogue\OperationalMediaDisks;
use App\Support\MediaStorage;
use App\Support\SqliteReadiness;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Contracts\Rumah123IssueBody::class, \App\Services\RecurringIssues\DefaultRumah123IssueBody::class);
        $this->app->singleton(CatalogueModelWrites::class, OperationalModelWrites::class);
        $this->app->singleton(\App\Contracts\BuyerMatchQueue::class, \App\PrivateRuntime\Catalogue\OperationalBuyerMatchQueue::class);
        $this->app->singleton(\App\Contracts\OwnerProfitPolicy::class, \App\PrivateRuntime\Catalogue\OperationalOwnerProfitPolicy::class);
        $this->app->singleton(\App\Contracts\StaffGuidance::class, \App\PrivateRuntime\Catalogue\OperationalStaffGuidance::class);
        $this->app->singleton(\App\Contracts\PublicMediaDefaults::class, \App\PrivateRuntime\Catalogue\OperationalPublicMediaDefaults::class);
        $this->app->singleton(\App\Contracts\MarketplaceStaffRuntime::class, \App\PrivateRuntime\Catalogue\OperationalMarketplaceStaff::class);
        $this->app->singleton(MediaDiskPreparation::class, OperationalMediaDisks::class);
        require_once __DIR__.'/../PrivateRuntime/Catalogue/buyer-helpers.php';

        $this->app->afterResolving('filesystem', function ($manager): void {
            // Keep the S3 driver name: Livewire uses it to select direct uploads.
            $manager->extend('s3', function ($app, array $config) use ($manager) {
                $disk = MediaStorage::isR2Endpoint((string) ($config['endpoint'] ?? ''))
                    ? R2Filesystem::make($config)
                    : $manager->createS3Driver($config);
                OperationalMediaDisks::guardWrites($disk->getClient());

                return $disk;
            });
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(ConnectionEstablished::class, function ($event): void {
            if ($this->app->environment('production') && $event->connection->getDriverName() === 'sqlite') {
                $checks = app(SqliteReadiness::class)->inspect($event->connection);
                $failed = array_keys(array_filter($checks, fn ($ok) => ! $ok));
                if ($failed !== []) {
                    throw new \RuntimeException('SQLite runtime is not ready: '.implode(', ', $failed).'. See docs/operations/sqlite-readiness.md.');
                }
            }
        });

        // Register the ViewComposerServiceProvider
        $this->app->register(ViewComposerServiceProvider::class);

        $this->app->booted(fn () => MediaStorage::configureR2Disks());
        // Stop reserving jobs while current work drains. Repeated release()
        // would consume job attempts and can fail otherwise healthy work.
        Queue::looping(fn () => ! MediaStorage::writesPaused());

        // Existing public S3 objects already have a URL. Avoid serial HEAD
        // requests for existence/size/type on every form hydration. Keep the
        // usual metadata checks for private files and other disks; validation
        // of new uploads and each field's access/visibility rules stay intact.
        FileUpload::configureUsing(fn (FileUpload $field) => $field->fetchFileInformation(
            fn (FileUpload $field): bool => ! in_array($field->getDiskName(), ['s3', media_disk_name()], true) || $field->getVisibility() !== 'public',
        ));

        // Recover gracefully from Livewire "Page expired" (419) errors instead
        // of the default confusing confirm() dialog — see GitHub issue #321.
        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): string => view('filament.hooks.page-expired-reload')->render(),
        );

        // Default every Filament admin resource list table to 50 rows per page
        // (issue #714). Scoped to ListRecords so dashboard widgets and relation
        // manager tables keep their own explicit pagination settings.
        Table::configureUsing(function (Table $table): void {
            if ($table->getLivewire() instanceof ListRecords) {
                $table->defaultPaginationPageOption(50);
            }
        });
    }
}
