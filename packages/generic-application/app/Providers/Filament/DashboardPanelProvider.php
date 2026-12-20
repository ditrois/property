<?php

namespace App\Providers\Filament;

use App\Http\Controllers\ImpersonationController;
use App\Http\Middleware\CheckOverdueTasks;
use App\Http\Middleware\RedirectLegacyPropertySlug;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class DashboardPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        $this->app['view']->getFinder()->addLocation(resource_path('views'));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->darkMode(false)
            ->id('dashboard')
            ->globalSearch(false)
            ->path('dashboard')
            ->login()
            ->colors([
                'primary' => [
                    50 => '#f4fdf0',
                    100 => '#e6fbd9',
                    200 => '#d0f7b8',
                    300 => '#b5f18d',
                    400 => '#9fe870',
                    500 => '#7fd944',
                    600 => '#63b82f',
                    700 => '#4d9126',
                    800 => '#407323',
                    900 => '#375f22',
                    950 => '#1a350e',
                ],
            ])
            ->pages([])
            ->discoverResources(in: base_path('app/Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: base_path('app/Filament/Pages'), for: 'App\Filament\Pages')
            ->navigationGroups([
                'Tugas Saya',
                'Properti',
                'Penjualan',
                'Lelang',
                'Sosial Media',
                'Keuangan',
                'Sistem',
            ])
            ->discoverWidgets(in: base_path('app/Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                                             
            ])
            ->userMenuItems([
                MenuItem::make()
                    ->label('Uninpersonate')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->postAction(fn () => route('impersonate.stop'))
                    ->visible(fn () => session()->has(ImpersonationController::SESSION_KEY)),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                RedirectLegacyPropertySlug::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                CheckOverdueTasks::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
