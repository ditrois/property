<?php

namespace App\Providers;

use App\Models\PropertyCategory;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class ViewComposerServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Only public listing pages use this fallback. A wildcard also ran for
        // every Filament partial, repeatedly reading the database cache.
        View::composer(['home', 'properties.index'], function ($view) {
            if (! array_key_exists('categories', $view->getData()) && ! app()->runningInConsole()) {
                $categories = cache()->remember('property_categories', 3600, function () {
                    return PropertyCategory::whereNull('parent_id')
                        ->with('children')
                        ->orderBy('name')
                        ->get();
                });

                $view->with('categories', $categories);
            }
        });
    }
}
