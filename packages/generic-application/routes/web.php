<?php

use Illuminate\Support\Facades\Route;

// Preserve the private draft's registration order while allowing catalogue-only CI
// to use the public route sections without loading this entrypoint.
$catalogue = require __DIR__.'/catalogue-sections.php';
$privateWeb = require __DIR__.'/../routes/staff.php';

($catalogue['core'])();
($privateWeb['staff-docs-and-confirmations'])();
($catalogue['property-listings'])();
($privateWeb['marketplace-and-inventory'])();
($catalogue['auctions'])();
($privateWeb['oauth-media-and-impersonation'])();

Route::fallback(function () {
    return redirect()->route('home');
});
