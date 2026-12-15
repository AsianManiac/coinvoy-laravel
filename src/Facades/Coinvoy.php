<?php

namespace Coinvoy\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Illuminate\Support\Collection coins(string|float|null $amount = null, ?string $currency = null)
 * @method static \Coinvoy\Laravel\Models\CoinvoyPayment create(\Coinvoy\Laravel\Contracts\Payable|array $for, string $asset, array $options = [])
 * @method static \Coinvoy\Laravel\Models\CoinvoyPayment refresh(\Coinvoy\Laravel\Models\CoinvoyPayment $payment, bool $check = false)
 * @method static \Coinvoy\Laravel\Models\CoinvoyPayment refreshIfStale(\Coinvoy\Laravel\Models\CoinvoyPayment $payment, int $seconds = 15)
 * @method static array|null payeesFor(array $asset)
 * @method static \Coinvoy\Laravel\Client client()
 * @method static \Coinvoy\Laravel\Support\Settings settings()
 *
 * @see \Coinvoy\Laravel\Coinvoy
 */
class Coinvoy extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Coinvoy\Laravel\Coinvoy::class;
    }
}
