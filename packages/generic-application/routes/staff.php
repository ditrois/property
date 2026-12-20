<?php

                                                                           
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\ListingExecutionContextController;
use App\Http\Controllers\MarketplaceLedgerExportController;
use App\Http\Controllers\MarketplaceLedgerImportController;
use App\Http\Controllers\MarketplaceReceiptArchiveController;
use App\Http\Controllers\Oauth\RumahpostOAuthController;
use App\Http\Controllers\PropertyMediaDownloadController;
use App\Http\Controllers\PropertyPrivateMediaController;
use App\Http\Controllers\PropertyStatusConfirmationPhotoController;
use App\Http\Controllers\Rumah123ExportDownloadController;
use App\Http\Controllers\Rumah123InventoryExportController;
use Illuminate\Support\Facades\Route;

return [
    'staff-docs-and-confirmations' => static function (): void {
                                  
        Route::get('/api/docs', function () {
            $resources = collect(config('api.resources', []))
                ->map(function ($cfg) {
                    $model = $cfg['model'];
                    $cfg['fillable'] = (new $model)->getFillable();

                    return $cfg;
                })
                ->toArray();

            return view('api.docs', ['resources' => $resources]);
        })->name('api.docs');

        Route::get('/dashboard/property-status-confirmations/{confirmation}/photos/{photo}', PropertyStatusConfirmationPhotoController::class)
            ->middleware('auth')
            ->whereNumber('photo')
            ->name('property-status-confirmations.photo');
    },

    'marketplace-and-inventory' => static function (): void {
                                                                                        
                                                                                       
        Route::get('/dashboard/listing-execution-context', ListingExecutionContextController::class)
            ->name('listing-execution-context')->middleware('auth');

        Route::get('/dashboard/rumah123-inventory-export', Rumah123InventoryExportController::class)
            ->name('rumah123-inventory-export')->middleware('auth');

        Route::get('/dashboard/marketplace-ledger-export', MarketplaceLedgerExportController::class)
            ->name('marketplace-ledger-export')->middleware('auth');

        Route::middleware('auth')->group(function () {
            Route::get('/dashboard/marketplace-ledger-import', [MarketplaceLedgerImportController::class, 'show'])->name('marketplace-ledger-import');
            Route::post('/dashboard/marketplace-ledger-import/preview', [MarketplaceLedgerImportController::class, 'preview'])->name('marketplace-ledger-import.preview');
            Route::post('/dashboard/marketplace-ledger-import', [MarketplaceLedgerImportController::class, 'store'])->name('marketplace-ledger-import.store');
            Route::post('/dashboard/marketplace-receipt-archive/preview', [MarketplaceReceiptArchiveController::class, 'preview'])->name('marketplace-receipt-archive.preview');
            Route::post('/dashboard/marketplace-receipt-archive', [MarketplaceReceiptArchiveController::class, 'store'])->name('marketplace-receipt-archive.store');
            Route::get('/dashboard/marketplace-receipt-archive', [MarketplaceReceiptArchiveController::class, 'download'])->name('marketplace-receipt-archive.download');
        });

        Route::get('/properties/{property}/rumah123-export/download', Rumah123ExportDownloadController::class)
            ->name('properties.rumah123-export.download')
            ->middleware('auth');
    },

    'oauth-media-and-impersonation' => static function (): void {
                                                                                             
        Route::middleware('auth')->prefix('oauth')->group(function () {
            Route::get('/rumahpost/redirect', [RumahpostOAuthController::class, 'redirect'])->name('oauth.rumahpost.redirect');
            Route::get('/rumahpost/callback', [RumahpostOAuthController::class, 'callback'])->name('oauth.rumahpost.callback');
        });

                                                                                 
                                                                                   
                                                                                   
        Route::get('/properties/{property}/media/{category}/download', PropertyMediaDownloadController::class)
            ->name('properties.media.download')
            ->middleware('auth');

        Route::get('/properties/{property}/media/{category}/{photo}', PropertyPrivateMediaController::class)
            ->whereNumber('photo')
            ->name('properties.media.private')
            ->middleware('auth');

                                                                                  
                                                             
        Route::middleware('auth')->prefix('dashboard')->group(function () {
            Route::post('/impersonate/{user}', [ImpersonationController::class, 'start'])
                ->whereNumber('user')
                ->name('impersonate.start');
            Route::post('/leave-impersonation', [ImpersonationController::class, 'stop'])
                ->name('impersonate.stop');
        });
    },
];
