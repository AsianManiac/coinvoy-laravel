<?php

use Coinvoy\Laravel\Http\Controllers\DashboardController;
use Coinvoy\Laravel\Http\Controllers\PayController;
use Coinvoy\Laravel\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Signed events from the gateway. No session, no CSRF: the Ed25519 signature is the check.
Route::post(config('coinvoy.webhook.path', 'coinvoy/webhook'), WebhookController::class)
    ->middleware('throttle:240,1')
    ->name('coinvoy.webhook');

// The customer's payment page.
Route::middleware(config('coinvoy.pay_page.middleware', ['web']))
    ->prefix(config('coinvoy.pay_page.path', 'coinvoy/pay'))
    ->group(function () {
        Route::get('{payment}', [PayController::class, 'show'])->name('coinvoy.pay');
        Route::get('{payment}/status', [PayController::class, 'status'])->middleware('throttle:40,1')->name('coinvoy.pay.status');
    });

// Dashboard.
if (config('coinvoy.dashboard.enabled', true)) {
    Route::middleware([...config('coinvoy.dashboard.middleware', ['web', 'auth']), 'can:viewCoinvoy'])
        ->prefix(config('coinvoy.dashboard.path', 'coinvoy'))
        ->name('coinvoy.dashboard')
        ->group(function () {
            Route::get('/', [DashboardController::class, 'overview']);
            Route::get('payments', [DashboardController::class, 'payments'])->name('.payments');
            Route::post('payments', [DashboardController::class, 'createLink'])->name('.link');
            Route::get('payments/{payment}', [DashboardController::class, 'payment'])->name('.payment');
            Route::post('payments/{payment}/refresh', [DashboardController::class, 'refresh'])->name('.refresh');
            Route::get('settings', [DashboardController::class, 'settings'])->name('.settings');
            Route::post('settings', [DashboardController::class, 'saveSettings'])->name('.settings.save');
            Route::get('webhooks', [DashboardController::class, 'webhooks'])->name('.webhooks');
        });
}
