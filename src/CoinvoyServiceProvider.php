<?php

namespace Coinvoy\Laravel;

use Coinvoy\Laravel\Console\InstallCommand;
use Coinvoy\Laravel\Console\StatusCommand;
use Coinvoy\Laravel\Console\SyncCommand;
use Coinvoy\Laravel\Evm\DepositVerifier;
use Coinvoy\Laravel\Support\Settings;
use Coinvoy\Laravel\Support\Signature;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoinvoyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/coinvoy.php', 'coinvoy');

        $this->app->singleton(Client::class, fn ($app) => new Client(
            (string) $app['config']['coinvoy.api_url'],
            $app['config']['coinvoy.api_key'] ?: null,
            (int) $app['config']['coinvoy.timeout'],
        ));
        $this->app->singleton(Settings::class);
        $this->app->singleton(DepositVerifier::class, fn ($app) => new DepositVerifier((array) $app['config']['coinvoy.verify']));
        $this->app->singleton(Signature::class, fn ($app) => new Signature($app->make(Client::class), (int) $app['config']['coinvoy.webhook.tolerance']));
        $this->app->singleton(Coinvoy::class);
        $this->app->alias(Coinvoy::class, 'coinvoy');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/coinvoy.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'coinvoy');   // <x-coinvoy::coin-picker />, coinvoy::pay
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Outside local development only listed emails get in, unless you define the gate yourself.
        if (! Gate::has('viewCoinvoy')) {
            Gate::define('viewCoinvoy', fn ($user = null) => $user && (
                $this->app->environment('local') || in_array(strtolower((string) $user->email), array_map('strtolower', (array) config('coinvoy.dashboard.emails')), true)
            ));
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/coinvoy.php' => config_path('coinvoy.php')], 'coinvoy-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/coinvoy')], 'coinvoy-views');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'coinvoy-migrations');
            $this->commands([InstallCommand::class, SyncCommand::class, StatusCommand::class]);
        }
    }
}
