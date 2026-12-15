<?php

use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Coinvoy\Laravel\Exceptions\UntrustedPayment;
use Coinvoy\Laravel\Facades\Coinvoy;
use Coinvoy\Laravel\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/*
 * Bitcoin is paid to the shop's own wallet: the package sends its extended public key, the
 * gateway answers with receive address #index, and the package re-derives that address.
 * Keys are the official BIP84 test vector wallet ("abandon … about").
 */
const BTC_ZPUB = 'zpub6rFR7y4Q2AijBEqTUquhVz398htDFrtymD9xYYfG1m4wAcvPhXNfE3EfH1r1ADqtfSdVCToUG868RvUUkgDKf31mGDtKsAYz2oz2AGutZYs';
const BTC_ADDRESS_0 = 'bc1qcr8te4kr609gcawutmrza0j4xv80jy8z306fyu';
const BTC_ADDRESS_1 = 'bc1qnjg0jd8228aq7egyzacy8cys3knf9xvrerkf9g';

function btcAsset(): array
{
    return [
        'id' => 'btc_bitcoin', 'symbol' => 'BTC', 'name' => 'Bitcoin', 'chain' => 'bitcoin', 'chain_name' => 'Bitcoin',
        'chain_id' => null, 'family' => 'utxo', 'network' => 'mainnet', 'payout' => 'xpub', 'requires_api_key' => true,
        'contract' => null, 'decimals' => 8, 'display_decimals' => 8, 'stablecoin' => false, 'min_amount_usd' => '5.00',
        'confirmations' => 2, 'logo' => 'https://gateway.test/images/coins/btc.svg',
    ];
}

function btcPayment(int $index = 0, string $address = BTC_ADDRESS_0, array $terms = []): array
{
    return [
        'id' => 'pay_BTC00000000000000000001', 'object' => 'payment', 'status' => 'awaiting_payment', 'late' => false,
        'order_id' => 'B-1', 'metadata' => [], 'asset' => btcAsset(), 'address' => $address,
        'amount' => '0.00025', 'amount_atomic' => '25000', 'amount_received' => '0', 'amount_pending' => '0',
        'amount_remaining' => '0.00025', 'amount_forwarded' => '0', 'tolerance_bps' => 50,
        'fiat' => ['amount' => '25.00', 'currency' => 'USD', 'rate' => '100000'],
        'fees' => ['paid_by' => 'merchant', 'platform_bps' => 50, 'network_fee' => '0', 'collection' => 'invoice'],
        'terms' => array_merge(['scheme' => 'xpub', 'key_id' => 'abc', 'address_type' => 'p2wpkh', 'path' => "0/{$index}", 'index' => $index, 'network' => 'mainnet', 'fee_bps' => 50, 'fee_collection' => 'invoice'], $terms),
        'transactions' => [], 'settlements' => [], 'extra_assets' => [],
        'expires_at' => now()->addHour()->toIso8601String(), 'paid_at' => null, 'settled_at' => null, 'created_at' => now()->toIso8601String(),
    ];
}

function fakeBtcGateway(array $payment): void
{
    Http::fake([
        'gateway.test/v1/health' => Http::response(['status' => 'ok', 'name' => 'Coinvoy']),
        'gateway.test/v1/assets' => Http::response(['object' => 'list', 'data' => [usdtAsset(), btcAsset()]]),
        'gateway.test/v1/rates*' => Http::response(['object' => 'rates', 'currency' => 'USD', 'rates' => ['usdt_polygon' => '1.0', 'btc_bitcoin' => '100000']]),
        'gateway.test/v1/payments' => Http::response($payment, 201),
        'gateway.test/v1/payments/*' => Http::response($payment),
    ]);
}

beforeEach(function () {
    config(['coinvoy.api_key' => 'ck_live_test', 'coinvoy.bitcoin.xpub' => BTC_ZPUB]);
});

it('sends the wallet key instead of payees and accepts its own receive address', function () {
    fakeBtcGateway(btcPayment(1, BTC_ADDRESS_1));

    $payment = Coinvoy::create(['amount' => '25', 'currency' => 'USD', 'order_id' => 'B-1'], 'btc_bitcoin');

    expect($payment->address)->toBe(BTC_ADDRESS_1)
        ->and($payment->isBitcoin())->toBeTrue()
        ->and($payment->walletUri())->toBe('bitcoin:'.BTC_ADDRESS_1.'?amount=0.00025');

    Http::assertSent(function (Request $r) {
        return $r->url() === 'https://gateway.test/v1/payments'
            && $r['xpub'] === BTC_ZPUB && $r['address_type'] === 'p2wpkh' && ! isset($r['payees']);
    });
});

it('refuses an address that is not one of the wallet’s addresses', function () {
    // Gateway claims index 0 but hands out someone else's address (here: index 1).
    fakeBtcGateway(btcPayment(0, BTC_ADDRESS_1));

    Coinvoy::create(['amount' => '25', 'currency' => 'USD'], 'btc_bitcoin');
})->throws(UntrustedPayment::class, 'not one of your wallet');

it('refuses a Bitcoin fee above the limit and EVM terms for a Bitcoin request', function () {
    fakeBtcGateway(btcPayment(0, BTC_ADDRESS_0, ['fee_bps' => 300]));
    expect(fn () => Coinvoy::create(['amount' => '25', 'currency' => 'USD'], 'btc_bitcoin'))
        ->toThrow(UntrustedPayment::class, 'platform fee');

    $evmTerms = gatewayPayment(['asset' => btcAsset()]);
    $verifier = app(\Coinvoy\Laravel\Evm\DepositVerifier::class);
    expect(fn () => $verifier->verify($evmTerms, [['xpub' => BTC_ZPUB, 'address_type' => 'p2wpkh']]))
        ->toThrow(UntrustedPayment::class, 'no Bitcoin payout terms');
});

it('only offers Bitcoin with a key and an API key', function () {
    fakeBtcGateway(btcPayment());
    expect(Coinvoy::coins()->pluck('id')->all())->toContain('btc_bitcoin');

    config(['coinvoy.api_key' => null]);
    expect(Coinvoy::coins()->pluck('id')->all())->not->toContain('btc_bitcoin')
        ->and(fn () => Coinvoy::create(['amount' => '25', 'currency' => 'USD'], 'btc_bitcoin'))
        ->toThrow(CoinvoyException::class, 'API key');
});

it('saves a Bitcoin key from the dashboard and refuses private keys', function () {
    fakeBtcGateway(btcPayment());
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email');
        $t->string('password');
        $t->timestamps();
    });
    config(['coinvoy.bitcoin.xpub' => null, 'coinvoy.dashboard.emails' => ['owner@shop.test']]);
    $this->actingAs(User::create(['name' => 'Owner', 'email' => 'owner@shop.test', 'password' => 'x']));
    $form = ['fees_paid_by' => 'merchant', 'tolerance' => 0.5, 'expires_in' => 60, 'currency' => 'USD', 'all_assets' => 1];

    $this->post(route('coinvoy.dashboard.settings.save'), $form + ['btc_xpub' => 'xprv9s21ZrQH143K3QTDL4LXw2F7HEK3wJUD2nW2nRk4stbPy6cq3jPPqjiChkVvvNKmPGJxWUtg6LnF5kejMRNNU3TGtRBeJgk33yuGBxrMPHi'])
        ->assertSessionHasErrors(['btc_xpub' => 'This is a PRIVATE key (…prv). Never share it with anyone. Paste the public key (xpub, ypub or zpub) instead.']);
    expect(Coinvoy::settings()->bitcoin())->toBeNull();

    $this->post(route('coinvoy.dashboard.settings.save'), $form + ['btc_xpub' => BTC_ZPUB])->assertSessionHasNoErrors();
    expect(Coinvoy::settings()->bitcoin())->toBe(['xpub' => BTC_ZPUB, 'address_type' => 'p2wpkh']);

    $this->get(route('coinvoy.dashboard.settings'))->assertOk()->assertSee(BTC_ADDRESS_0)->assertSee('Your Bitcoin wallet (set above)');
});
