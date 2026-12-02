<?php

use App\Http\Controllers\Auth\EmailAuthController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

// Main app page
Route::get('/', function () {
    return view('app');
})->name('app');

// Sitemap for search engines
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

// Daily AI call counts for the Lore analytics page (bearer token)
Route::get('/integrations/lore/usage', \App\Http\Controllers\LoreUsageController::class)->middleware('throttle:30,1')->name('integrations.lore.usage');

// Health check
Route::get('/health', function () {
    return response()->json(['status' => 'healthy']);
});

// Authentication (Google or GitHub via Socialite, or email + password)
Route::prefix('auth')->group(function () {
    Route::get('/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->whereIn('provider', array_keys(SocialAuthController::PROVIDERS))
        ->name('auth.social.redirect');
    Route::get('/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->whereIn('provider', array_keys(SocialAuthController::PROVIDERS))
        ->name('auth.social.callback');
    Route::middleware(['guest', 'throttle:10,1'])->group(function () {
        Route::post('/register', [EmailAuthController::class, 'register'])->name('auth.register');
        Route::post('/login', [EmailAuthController::class, 'login'])->name('auth.login');
    });
    Route::get('/user', [SocialAuthController::class, 'user'])->name('auth.user');
    Route::post('/logout', [SocialAuthController::class, 'logout'])->middleware('auth')->name('auth.logout');
});

// SPA routes (keep in sync with resources/js/router.js). Anything else is a real 404.
Route::get('/{any}', function () {
    return view('app');
})->where('any', 'about|achievements|account/prompts(/\\d+)?|account/access');
