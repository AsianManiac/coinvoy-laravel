<?php

namespace Coinvoy\Laravel\Tests;

use Coinvoy\Laravel\CoinvoyServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [CoinvoyServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('coinvoy.api_url', 'https://gateway.test');
        $app['config']->set('coinvoy.wallets.evm', MERCHANT_WALLET);
    }

    protected function defineRoutes($router): void
    {
        $router->get('login', fn () => 'login')->name('login');
    }
}
