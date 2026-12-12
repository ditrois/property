<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\PropertyController;
use App\Models\Property;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/properties', [PropertyController::class, 'index'])->name('properties.index');
Route::get('/properties/{property}', [PropertyController::class, 'show'])->name('properties.show');
Route::get('/sitemap.xml', function () {
    return response()->view('sitemap', [
        'slugs' => Property::query()->where('status', 'Published')->orderBy('slug')->pluck('slug'),
    ], 200, ['Content-Type' => 'application/xml; charset=utf-8']);
})->name('sitemap');

// Keep link generation viable without loading the private site's policy copy.
Route::view('/privacy', 'disclosure')->name('legal.privacy');
Route::view('/terms', 'disclosure')->name('legal.terms');
Route::view('/data-deletion', 'disclosure')->name('legal.data-deletion');
