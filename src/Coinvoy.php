<?php

namespace Coinvoy\Laravel;

use Coinvoy\Laravel\Bitcoin\Xpub;
use Coinvoy\Laravel\Contracts\Payable;
use Coinvoy\Laravel\Events\LatePayment;
use Coinvoy\Laravel\Events\PaymentDetected;
use Coinvoy\Laravel\Events\PaymentExpired;
use Coinvoy\Laravel\Events\PaymentPaid;
use Coinvoy\Laravel\Events\PaymentPartiallyPaid;
use Coinvoy\Laravel\Events\PaymentSettled;
use Coinvoy\Laravel\Events\PaymentUpdated;
use Coinvoy\Laravel\Evm\DepositVerifier;
use Coinvoy\Laravel\Evm\Evm;
use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Coinvoy\Laravel\Exceptions\UntrustedPayment;
use Coinvoy\Laravel\Mail\PaymentReceived;
use Coinvoy\Laravel\Models\CoinvoyPayment;
use Coinvoy\Laravel\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Everything an app needs:
 *
 *   Coinvoy::coins($order->total, 'USD')          coins to offer at checkout, with estimates
 *   Coinvoy::create($order, 'usdt_polygon')       verified payment for an order
 *   Coinvoy::refresh($payment)                    pull the latest state from the gateway
 */
class Coinvoy
{
    public function __construct(
        private Client $client,
        private Settings $settings,
        private DepositVerifier $verifier,
    ) {}

    public function client(): Client
    {
        return $this->client;
    }

    public function settings(): Settings
    {
        return $this->settings;
    }

    /**
     * Payout wallets for a coin: a coin rule beats a network rule beats the family default.
     *
     * @return array<array{address:string, share:float}>|null
     */
    public function payeesFor(array $asset): ?array
    {
        if (self::isXpubCoin($asset)) {
            return $this->bitcoinProblem($asset) === null
                ? [['xpub' => $this->settings->bitcoin()['xpub'], 'address_type' => $this->bitcoinKey()->type]]
                : null;
        }

        $wallets = $this->settings->wallets();

        foreach (['asset:'.$asset['id'], 'chain:'.$asset['chain'], $asset['family'] ?? 'evm'] as $key) {
            if (! empty($wallets[$key])) {
                return array_values($wallets[$key]);
            }
        }

        return null;
    }

    /** Paid to an extended public key (Bitcoin) rather than 0x wallets? */
    public static function isXpubCoin(array $asset): bool
    {
        return ($asset['payout'] ?? (($asset['family'] ?? 'evm') === 'evm' ? 'address' : 'xpub')) === 'xpub';
    }

    /** The saved Bitcoin key, parsed (null when none is set or it cannot be read). */
    public function bitcoinKey(): ?Xpub
    {
        $saved = $this->settings->bitcoin();
        if (! $saved || ! extension_loaded('gmp')) {
            return null;
        }
        try {
            return Xpub::parse($saved['xpub'], $saved['address_type']);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** Why Bitcoin cannot be offered right now, or null when it can. */
    public function bitcoinProblem(?array $asset = null): ?string
    {
        if (! extension_loaded('gmp')) {
            return __('Bitcoin needs the PHP GMP extension on this server.');
        }
        if (! $this->settings->bitcoin()) {
            return __('Add your Bitcoin wallet key (zpub / xpub) in the Coinvoy dashboard.');
        }
        if (! config('coinvoy.api_key')) {
            return __('Bitcoin needs an API key: set COINVOY_API_KEY in .env.');
        }
        $key = $this->bitcoinKey();
        if (! $key) {
            return __('The saved Bitcoin wallet key cannot be read. Paste it again in the dashboard.');
        }
        $network = $asset['network'] ?? 'mainnet';
        if (! $key->fitsNetwork($network)) {
            return $key->net === 'main'
                ? __('Your Bitcoin key is a mainnet key but the gateway runs Bitcoin :network.', ['network' => $network])
                : __('Your Bitcoin key is a test-network key but the gateway runs Bitcoin mainnet.');
        }

        return null;
    }

    /**
     * Coins to offer: accepted by the gateway, enabled by you, and with a payout wallet.
     * With an amount, each coin gets an estimated "pay" amount ("≈ 0.0213 ETH").
     */
    public function coins(string|float|null $amount = null, ?string $currency = null): Collection
    {
        $enabled = $this->settings->enabledAssets();
        $coins = collect($this->client->assets())
            ->filter(fn ($a) => $enabled === null || in_array($a['id'], $enabled, true))
            ->filter(fn ($a) => $this->payeesFor($a) !== null)
            ->values();

        if ($amount === null || $coins->isEmpty()) {
            return $coins;
        }

        $currency = strtoupper($currency ?: $this->settings->checkout('currency'));
        try {
            $rates = $this->client->rates($currency);
        } catch (CoinvoyException) {
            $rates = [];
        }

        return $coins->map(function ($a) use ($rates, $amount) {
            $price = (float) ($rates[$a['id']] ?? 0);
            $a['estimate'] = $price > 0 ? rtrim(rtrim(number_format((float) $amount / $price, (int) ($a['display_decimals'] ?? 6), '.', ''), '0'), '.') : null;

            return $a;
        });
    }

    /**
     * Create (or reuse) a verified payment.
     *
     * @param  Payable|array  $for  an order, or ['amount' => '25', 'currency' => 'USD', 'order_id' => 'A1', 'email' => ...]
     * @param  array  $options  return_url, metadata, expires_in (minutes), fees_paid_by, tolerance, reuse (bool)
     */
    public function create(Payable|array $for, string $asset, array $options = []): CoinvoyPayment
    {
        $coin = collect($this->client->assets())->firstWhere('id', $asset);
        if (! $coin) {
            throw new CoinvoyException(__('This coin is not available right now.'), 'invalid_request', 422, ['asset' => [__('This coin is not available right now.')]]);
        }
        $enabled = $this->settings->enabledAssets();
        if ($enabled !== null && ! in_array($asset, $enabled, true)) {
            throw new CoinvoyException(__('This coin is not accepted.'), 'invalid_request', 422, ['asset' => [__('This coin is not accepted.')]]);
        }
        $payees = $this->payeesFor($coin) ?? throw new CoinvoyException(self::isXpubCoin($coin)
            ? (string) $this->bitcoinProblem($coin)
            : "No payout wallet is set for {$coin['symbol']} on {$coin['chain_name']}. Add one in the Coinvoy dashboard.", 'no_wallet');

        [$amount, $currency, $orderId, $payable] = $for instanceof Payable
            ? [$for->coinvoyAmount(), $for->coinvoyCurrency(), $for->coinvoyOrderId(), $for]
            : [(string) $for['amount'], (string) ($for['currency'] ?? $this->settings->checkout('currency')), $for['order_id'] ?? null, null];

        // Refreshing the page should not create a new address every time.
        if ($payable instanceof Model && ($options['reuse'] ?? true)) {
            $existing = CoinvoyPayment::query()->whereMorphedTo('payable', $payable)
                ->where('asset', $asset)->open()->where('expires_at', '>', now()->addMinutes(5))
                ->where('fiat_amount', $amount)->where('fiat_currency', strtoupper($currency))->latest('id')->first();
            if ($existing && $existing->payees == $payees) {
                return $existing;
            }
        }

        $metadata = array_filter(array_merge([
            'store_name' => (string) config('app.name'),
            'return_url' => $options['return_url'] ?? null,
            'source' => 'laravel',
        ], $options['metadata'] ?? []), fn ($v) => $v !== null && $v !== '');

        $input = array_filter([
            'asset' => $asset,
            'amount' => $amount,
            'currency' => strtoupper($currency),
            // Bitcoin: the gateway derives the next unused receive address of your key.
            'payees' => isset($payees[0]['xpub']) ? null : $payees,
            'xpub' => $payees[0]['xpub'] ?? null,
            'address_type' => $payees[0]['address_type'] ?? null,
            'fees_paid_by' => $options['fees_paid_by'] ?? $this->settings->checkout('fees_paid_by'),
            'tolerance' => $options['tolerance'] ?? $this->settings->checkout('tolerance'),
            'expires_in' => (int) (($options['expires_in'] ?? $this->settings->checkout('expires_in')) * 60),
            'order_id' => $orderId,
            'callback_url' => $this->callbackUrl(),
            'metadata' => array_map('strval', $metadata),
        ], fn ($v) => $v !== null);

        $data = $this->client->createPayment($input, 'lv_'.Str::uuid());

        try {
            $this->verifier->verify($data, $payees);
        } catch (UntrustedPayment $e) {
            Log::critical('[coinvoy] '.$e->getMessage(), ['payment' => $data['id'] ?? null, 'order' => $orderId]);

            throw $e;
        }

        $payment = new CoinvoyPayment([
            'public_id' => $data['id'],
            'order_id' => $orderId,
            'asset' => $asset,
            'symbol' => $coin['symbol'],
            'network' => $coin['chain_name'],
            'address' => $data['address'],
            'amount' => $data['amount'],
            'fiat_amount' => $data['fiat']['amount'] ?? ($currency !== $coin['symbol'] ? $amount : null),
            'fiat_currency' => $data['fiat']['currency'] ?? strtoupper($currency),
            'status' => $data['status'],
            'late' => (bool) ($data['late'] ?? false),
            'amount_received' => (string) ($data['amount_received'] ?? '0'),
            'amount_pending' => (string) ($data['amount_pending'] ?? '0'),
            'paid_at' => isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
            'payees' => $payees,
            'data' => $data,
            'expires_at' => $data['expires_at'] ?? null,
            'synced_at' => now(),
        ]);
        if ($payable instanceof Model) {
            $payment->payable()->associate($payable);
        }
        $payment->save();

        return $payment;
    }

    /**
     * Fetch the latest state. $check also asks the gateway to read the chain right now
     * (the "I have paid" button); the gateway allows that once every 20 seconds.
     */
    public function refresh(CoinvoyPayment $payment, bool $check = false): CoinvoyPayment
    {
        $data = null;
        if ($check) {
            try {
                $data = $this->client->check($payment->public_id); // the payment object + "checked"
            } catch (CoinvoyException) {
                // rate limited or unavailable: fall back to a plain read
            }
        }
        $data ??= $this->client->payment($payment->public_id);

        $this->apply($payment, $data);

        return $payment->refresh();
    }

    /** Refresh at most every $seconds (pay page polling). */
    public function refreshIfStale(CoinvoyPayment $payment, int $seconds = 15): CoinvoyPayment
    {
        if ($payment->synced_at && $payment->synced_at->gt(now()->subSeconds($seconds))) {
            return $payment;
        }
        if (! $payment->isOpen() && $payment->settled_at) {
            return $payment; // nothing left to change
        }
        try {
            return $this->refresh($payment);
        } catch (CoinvoyException $e) {
            Log::warning('[coinvoy] refresh failed: '.$e->getMessage(), ['payment' => $payment->public_id]);

            return $payment;
        }
    }

    /**
     * Store a payment object from the gateway (API read or signed webhook) and fire events
     * for what changed. The terms are verified again every time.
     */
    public function apply(CoinvoyPayment $payment, array $data): void
    {
        if (($data['id'] ?? null) !== $payment->public_id) {
            throw new UntrustedPayment('payment id mismatch', $payment->public_id);
        }
        if (! Evm::same($data['address'] ?? null, $payment->address)) {
            Log::critical('[coinvoy] deposit address changed in an update; ignored', ['payment' => $payment->public_id]);

            throw new UntrustedPayment('deposit address changed', $payment->public_id);
        }
        $this->verifier->verify($data, $payment->payees);

        $events = DB::transaction(function () use ($payment, $data) {
            /** @var CoinvoyPayment $locked */
            $locked = CoinvoyPayment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $before = $locked->only(['status', 'amount_received', 'amount_pending', 'settled_at', 'late']);
            $previous = $locked->status;

            $locked->fill([
                'status' => $data['status'],
                'late' => (bool) ($data['late'] ?? false),
                'amount_received' => (string) ($data['amount_received'] ?? '0'),
                'amount_pending' => (string) ($data['amount_pending'] ?? '0'),
                'data' => $data,
                'expires_at' => $data['expires_at'] ?? $locked->expires_at,
                'paid_at' => isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
                'settled_at' => isset($data['settled_at']) ? Carbon::parse($data['settled_at']) : null,
                'synced_at' => now(),
            ]);

            $events = [];
            if ($locked->status !== $previous) {
                $events[] = match ($locked->status) {
                    'confirming' => PaymentDetected::class,
                    'partially_paid' => $locked->late ? LatePayment::class : PaymentPartiallyPaid::class,
                    'expired' => PaymentExpired::class,
                    default => null,
                };
            }
            if ($locked->status === 'paid' && ! $locked->fulfilled_at) {
                $locked->fulfilled_at = now();
                $payable = $locked->payable;
                if ($payable instanceof Payable) {
                    $payable->coinvoyPaid($locked); // inside the transaction: if it fails, the webhook is retried
                }
                $events[] = PaymentPaid::class;
            }
            if ($locked->settled_at && ! $before['settled_at']) {
                $events[] = PaymentSettled::class;
            }
            if ($locked->late && ! $before['late'] && $locked->status !== 'paid') {
                $events[] = LatePayment::class;
            }

            $changed = $before !== $locked->only(array_keys($before));
            $locked->save();

            return [array_values(array_unique(array_filter($events))), $previous, $changed, $locked];
        });

        [$fire, $previous, $changed, $fresh] = $events;
        $payment->setRawAttributes($fresh->getAttributes(), true);

        foreach ($fire as $event) {
            event(new $event($payment, $previous));
        }
        if ($changed || $fire) {
            event(new PaymentUpdated($payment, $previous));
        }
        if (in_array(PaymentPaid::class, $fire, true)) {
            $this->sendPaidMails($payment);
        }
    }

    /** Handle a verified webhook event. Returns a short result for the log. */
    public function handleEvent(array $event): string
    {
        $data = $event['data'] ?? [];
        $payment = CoinvoyPayment::query()->where('public_id', $data['id'] ?? '')->first();
        if (! $payment) {
            return 'unknown payment (not created by this app)';
        }

        // Retries can arrive out of order: if what is stored was synced after this event was
        // created, its snapshot is out of date, so read the current state instead.
        $created = isset($event['created_at']) ? Carbon::parse($event['created_at']) : null;
        if ($created && $payment->synced_at && $created->lt($payment->synced_at)) {
            try {
                $payment = $this->refresh($payment);
            } catch (CoinvoyException) {
                return "{$event['type']}: older than the stored state, skipped";
            }

            return "{$event['type']}: older than the stored state, re-read (now {$payment->status})";
        }

        $this->apply($payment, $data);

        return "{$event['type']}: now {$payment->status}";
    }

    public function callbackUrl(): ?string
    {
        $url = route('coinvoy.webhook');

        return str_starts_with($url, 'http') ? $url : null;
    }

    private function sendPaidMails(CoinvoyPayment $payment): void
    {
        try {
            $payable = $payment->payable;
            $email = $payable instanceof Payable ? $payable->coinvoyEmail() : null;
            if ($email && $this->settings->mail('customer')) {
                Mail::to($email)->send(new PaymentReceived($payment));
            }
            if ($admin = $this->settings->mail('admin')) {
                Mail::to($admin)->send(new PaymentReceived($payment, forAdmin: true));
            }
        } catch (Throwable $e) {
            Log::error('[coinvoy] could not send the payment email: '.$e->getMessage(), ['payment' => $payment->public_id]);
        }
    }
}
