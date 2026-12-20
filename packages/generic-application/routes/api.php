<?php

use App\Http\Controllers\Api\LelangIngestController;
use App\Http\Controllers\Api\LelangMarketplaceController;
use App\Http\Controllers\Api\LokerGianyarController;
use App\Http\Controllers\Api\PublicApiController;
use App\Http\Controllers\Api\ResourceApiController;
use App\Http\Middleware\EnsureApiReadAccess;
use App\Http\Middleware\EnsureApiWriteToken;
use App\Http\Middleware\EnsureLelangIngestToken;
use App\Http\Middleware\RedirectLegacyPropertySlug;
use Illuminate\Support\Facades\Route;

  
                                                                           
            
                                                                           
                                          
                                                                            
                                          
  

Route::get('/v1/meta', [PublicApiController::class, 'meta'])->name('api.meta');
                                                                                
                                                                               
Route::apiResource('v1/loker-gianyar-listings', LokerGianyarController::class)
    ->middleware('throttle:60,1,loker-gianyar:')
    ->parameters(['loker-gianyar-listings' => 'id'])
    ->where(['id' => '[0-9]+']);
Route::get('/v1/categories', [PublicApiController::class, 'categories'])->name('api.categories');
Route::get('/v1/locations', [PublicApiController::class, 'locations'])->name('api.locations');
Route::get('/v1/properties', [PublicApiController::class, 'properties'])->name('api.properties.index');
Route::get('/v1/properties/{key}', [PublicApiController::class, 'property'])
    ->middleware(RedirectLegacyPropertySlug::class)
    ->where('key', '[A-Za-z0-9\-_]+')
    ->name('api.properties.show');

  
                                                                             
                                                                      
  
Route::get('/v1/lelang/marketplace', [LelangMarketplaceController::class, 'index'])
    ->name('api.lelang.marketplace');

Route::get('/v1/lelang/{auction}/posting-eligibility', [LelangMarketplaceController::class, 'eligibility'])
    ->whereNumber('auction')->name('api.lelang.posting-eligibility');

Route::get('/v1/transactions', [PublicApiController::class, 'transactions'])
    ->middleware(EnsureApiReadAccess::class)->name('api.transactions.index');
Route::get('/v1/transactions/{key}', [PublicApiController::class, 'transaction'])
    ->middleware(EnsureApiReadAccess::class)
    ->where('key', '[0-9]+')
    ->name('api.transactions.show');

  
                                                                           
                                                                
                                                                           
                                                                         
                                                                        
                                                                      
                                 
  

$resourceRegex = implode('|', array_map(
    fn ($s) => preg_quote($s, '/'),
    array_keys((array) config('api.resources', []))
));

if ($resourceRegex !== '') {
    Route::get('/v1/{resource}', [ResourceApiController::class, 'index'])
        ->middleware(EnsureApiReadAccess::class)
        ->where('resource', $resourceRegex)
        ->name('api.resources.index');
    Route::get('/v1/{resource}/{id}', [ResourceApiController::class, 'show'])
        ->middleware(EnsureApiReadAccess::class)
        ->where(['resource' => $resourceRegex, 'id' => '[0-9]+'])
        ->name('api.resources.show');

    Route::middleware(EnsureApiWriteToken::class)->group(function () use ($resourceRegex) {
        Route::post('/v1/{resource}', [ResourceApiController::class, 'store'])
            ->where('resource', $resourceRegex)
            ->name('api.resources.store');
        Route::match(['put', 'patch'], '/v1/{resource}/{id}', [ResourceApiController::class, 'update'])
            ->where(['resource' => $resourceRegex, 'id' => '[0-9]+'])
            ->name('api.resources.update');
        Route::delete('/v1/{resource}/{id}', [ResourceApiController::class, 'destroy'])
            ->where(['resource' => $resourceRegex, 'id' => '[0-9]+'])
            ->name('api.resources.destroy');
    });
}

  
                                                                      
                                       
  
Route::fallback(function () {
    return response()->json(['error' => 'Not found.'], 404);
});

  
                                                                           
                       
                                                                           
                                                                              
                                                                                
                                                                          
                                                          
  
Route::middleware(EnsureLelangIngestToken::class)
    ->prefix('v1/lelang')
    ->group(function () {
        Route::post('/session', [LelangIngestController::class, 'startSession'])->name('api.lelang.session');
        Route::post('/ingest', [LelangIngestController::class, 'ingest'])->name('api.lelang.ingest');
        Route::post('/finalize', [LelangIngestController::class, 'finalize'])->name('api.lelang.finalize');
    });
