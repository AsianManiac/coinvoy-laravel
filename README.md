# Coinvoy for Laravel

[![Tests](https://github.com/AsianManiac/coinvoy-laravel/actions/workflows/tests.yml/badge.svg)](https://github.com/AsianManiac/coinvoy-laravel/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/github/v/tag/AsianManiac/coinvoy-laravel?label=version)](https://github.com/AsianManiac/coinvoy-laravel/tags)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![Laravel 11–13](https://img.shields.io/badge/Laravel-11%E2%80%9313-ff2d20)
![License MIT](https://img.shields.io/badge/license-MIT-blue)

Accept Bitcoin and crypto payments that go **straight to your own wallet**. Customers pay into a
one-time address; the gateway forwards the money to your wallet(s) automatically, minus a
small fee. Nobody holds your funds, and this package re-checks every deposit address on
your server before a customer sees it.

* Blade components: `<x-coinvoy::coin-picker>`, `<x-coinvoy::payment>`, `<x-coinvoy::status>`
* Customer payment page on your own domain (`/coinvoy/pay/{id}`), with live status
* Blade dashboard (`/coinvoy`): payments, payout wallets, coins, fees, webhooks, payment links
* Signed webhooks (Ed25519), stored and de-duplicated, with Laravel events
* "Payment received" emails for the customer and for you
* Bitcoin straight into your own wallet from its zpub/xpub, every address re-derived and checked
* Laravel 11, 12 and 13 · PHP 8.2+ (needs `ext-sodium`; `ext-gmp` only for Bitcoin)

## Install

```bash
composer require coinvoy/laravel
php artisan coinvoy:install          # publishes config/coinvoy.php and runs the migration
```

Until the package is listed on Packagist, add the GitHub repository first:

```bash
composer config repositories.coinvoy vcs https://github.com/AsianManiac/coinvoy-laravel
composer require coinvoy/laravel:^1.1
```

`.env` (all optional):

```dotenv
COINVOY_API_KEY=                              # optional for EVM coins, required for Bitcoin
COINVOY_DASHBOARD_EMAILS=you@shop.com         # who may open /coinvoy outside local dev
```

There is no gateway address to set: the package uses its built-in default
(`config('coinvoy.api_url')`). Set `COINVOY_API_URL` only for a self-hosted gateway. The
webhook URL is sent with every payment automatically.

Open **/coinvoy/settings**, paste your wallet address, then save. One EVM address
(MetaMask, Trust Wallet, Ledger, Safe…) receives every coin on every EVM network. You can
also split payouts (`0xAAA… 70` / `0xBBB… 30`) or send particular networks or coins to
other wallets. Check it all with `php artisan coinvoy:status`.

### Bitcoin

Bitcoin goes straight into your own wallet. In **/coinvoy/settings → Bitcoin wallet**, paste
your wallet's extended **public** key: a `zpub` (Native SegWit), `ypub`, `xpub`, or a
descriptor such as `wpkh([…]xpub…/0/*)`. You can also set `COINVOY_BTC_XPUB` in `.env`. Each
payment gets the next receive address of that wallet, and the package re-derives it from your
key before showing it.

- A public key can only create addresses; it cannot spend.
- Private keys (`xprv`/`zprv`) are refused.
- Bitcoin needs `COINVOY_API_KEY`: the gateway bills its fee to your account instead of taking
  it from the payment.
- It also needs the PHP `gmp` extension.

The settings page shows your first three addresses so you can compare them with your wallet.

## Connect your orders

```php
use Coinvoy\Laravel\Concerns\HasCoinvoyPayments;
use Coinvoy\Laravel\Contracts\Payable;
use Coinvoy\Laravel\Models\CoinvoyPayment;

class Order extends Model implements Payable
{
    use HasCoinvoyPayments;   // reads total, currency, order_number, email by default

    public function coinvoyPaid(CoinvoyPayment $payment): void
    {
        $this->update(['payment_status' => 'paid', 'paid_at' => now()]);   // runs exactly once
    }
}
```

Checkout form:

```blade
<form method="post" action="{{ route('checkout.store') }}">
    @csrf
    …
    <x-coinvoy::coin-picker :amount="$cart->total" currency="USD" />
    <button>Place order</button>
</form>
```

Controller:

```php
use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Coinvoy\Laravel\Facades\Coinvoy;

$order = Order::create([...]);

try {
    $payment = Coinvoy::create($order, $request->input('coinvoy_asset'), [
        'return_url' => route('orders.show', $order),
    ]);
} catch (CoinvoyException $e) {
    return back()->withErrors(['coinvoy_asset' => $e->customerMessage()]);
}

return redirect($payment->url());        // or show <x-coinvoy::payment :payment="$payment" /> on your own page
```

Opening the checkout again for the same order and coin reuses the open payment, so it
doesn't create a new address every time.

## Payment links (no order model)

```php
$payment = Coinvoy::create(['amount' => '49.90', 'currency' => 'EUR', 'order_id' => 'INV-1042'], 'usdc_base');
```

You can also do this from the dashboard: **Payments → New payment link**.

## Events

| Event | When |
|---|---|
| `PaymentDetected` | money seen on the chain, not yet confirmed |
| `PaymentPaid` | confirmed in full (once per payment, right after `coinvoyPaid()`) |
| `PaymentPartiallyPaid` | the time ran out with only part paid |
| `PaymentExpired` | the time ran out with nothing paid |
| `LatePayment` | money arrived after the window |
| `PaymentSettled` | everything was forwarded to your wallets |
| `PaymentUpdated` | any change |
| `WebhookReceived` | every verified webhook (raw event array) |

All of them are in `Coinvoy\Laravel\Events`. They carry `$event->payment`
(`CoinvoyPayment`, with `->payable` being your order) and `$event->previousStatus`.

## Webhooks

Nothing to configure. Each payment carries your callback URL
(`https://your-site/coinvoy/webhook`); it is outside the `web` middleware, so CSRF does
not apply. Every request has its Ed25519 signature checked against the gateway's public
key (`GET /v1/keys`, cached), is refused if more than 5 minutes old, and is stored in
`coinvoy_webhook_events`. Duplicates are ignored.

In case webhooks can't reach you (a firewall, or downtime), add a safety net:

```php
// routes/console.php
Schedule::command('coinvoy:sync')->everyFiveMinutes();
```

While the customer page is open it also refreshes itself, and so does **Check now** in
the dashboard.

## Why you can trust the address

For Bitcoin, the address must be receive address `#index` of your own key, derived on your
server (BIP32), with the fee within your limit. For EVM coins:

Before saving or showing any payment, `DepositVerifier` checks that:

1. the payout wallets and shares are exactly yours;
2. the platform fee is at most `COINVOY_MAX_FEE_PERCENT` (default 1%) and the network fee
   is at most 5% of the amount;
3. the router and vault code are the audited ones pinned in `config/coinvoy.php`;
4. the fee is taken in the coin being paid, on the right chain;
5. the address is `CREATE2(router, keccak256(terms), vault_code_hash)`.

The contracts have no owner, so that address can only ever pay out on these terms. If any
check fails, the payment is refused, logged at `critical`, and the customer is shown a
neutral "unavailable" message. Every later update is checked again in the same way.

## Customising

```bash
php artisan vendor:publish --tag=coinvoy-views    # resources/views/vendor/coinvoy
php artisan vendor:publish --tag=coinvoy-config
```

* Colours: `.cv { --cv-accent: #0f766e; --cv-radius: 6px; }` in your own CSS.
  The components carry their own small stylesheet; they don't need Tailwind.
* Put the payment box in your layout: `@extends('layouts.app')` and `@section('content')`,
  then `<x-coinvoy::payment :payment="$payment" />`.
* Dashboard access: define the `viewCoinvoy` gate yourself, e.g.
  `Gate::define('viewCoinvoy', fn ($user) => $user->hasRole('admin'));`.
* Paths and middleware: `dashboard.path`, `dashboard.middleware`, `pay_page.path`, `webhook.path`.
* Table names: `table_prefix` (default `coinvoy_`).
* Strings go through `__()`, so add them to `lang/*.json` to translate.

## Commands

| | |
|---|---|
| `coinvoy:install` | publish config, migrate, test the connection |
| `coinvoy:status` | gateway, webhook URL, coins and where each one pays out |
| `coinvoy:sync [--all]` | pull open payments from the gateway |

## Testing

```bash
composer install && vendor/bin/pest
```

CI runs the suite on PHP 8.2–8.4 against Laravel 11, 12 and 13.

## Versioning

Releases are git tags (`v1.1.0`, …) following SemVer; see [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).
