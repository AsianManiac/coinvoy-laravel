<?php

use Coinvoy\Laravel\Events\PaymentDetected;
use Coinvoy\Laravel\Events\PaymentPaid;
use Coinvoy\Laravel\Exceptions\UntrustedPayment;
use Coinvoy\Laravel\Facades\Coinvoy;
use Coinvoy\Laravel\Mail\PaymentReceived;
use Coinvoy\Laravel\Models\CoinvoyPayment;
use Coinvoy\Laravel\Models\WebhookEvent;
use Coinvoy\Laravel\Tests\Fixtures\Order;
use Coinvoy\Laravel\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('orders', function (Blueprint $t) {
        $t->id();
        $t->string('order_number');
        $t->string('email')->nullable();
        $t->decimal('total', 10, 2);
        $t->string('currency')->default('USD');
        $t->string('status')->default('pending');
        $t->timestamps();
    });
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email');
        $t->string('password');
        $t->timestamps();
    });
    Order::$paidCalls = 0;
    $this->order = Order::create(['order_number' => 'A-100', 'email' => 'ada@example.test', 'total' => 25]);
    $this->keys = sodium_crypto_sign_keypair();
});

function signed(array $event, string $secret, ?int $t = null): array
{
    $t ??= time();
    $body = json_encode($event);
    $sig = base64_encode(sodium_crypto_sign_detached($t.'.'.$body, $secret));

    return [$body, ['X-Coinvoy-Signature' => "t={$t},v1={$sig}", 'X-Coinvoy-Key-Id' => 'key_test', 'Content-Type' => 'application/json']];
}

function keysFor(string $keypair): array
{
    return [['kid' => 'key_test', 'alg' => 'Ed25519', 'public_key' => base64_encode(sodium_crypto_sign_publickey($keypair)), 'active' => true]];
}

it('creates a verified payment for an order and sends the right request', function () {
    fakeGateway();

    $payment = Coinvoy::create($this->order, 'usdt_polygon', ['return_url' => 'https://shop.test/thanks']);

    expect($payment->public_id)->toBe('pay_TEST0000000000000000001')
        ->and($payment->payable->is($this->order))->toBeTrue()
        ->and($payment->status)->toBe('awaiting_payment')
        ->and($this->order->latestCoinvoyPayment->id)->toBe($payment->id);

    Http::assertSent(fn ($r) => $r->url() === 'https://gateway.test/v1/payments'
        && $r['asset'] === 'usdt_polygon' && $r['amount'] === '25.00' && $r['currency'] === 'USD'
        && $r['payees'] === [['address' => MERCHANT_WALLET, 'share' => 100]]
        && $r['order_id'] === 'A-100' && $r['metadata']['return_url'] === 'https://shop.test/thanks'
        && str_ends_with($r['callback_url'], '/coinvoy/webhook') && $r->hasHeader('Idempotency-Key'));
});

it('reuses an open payment instead of creating a new address on every refresh', function () {
    fakeGateway();
    $first = Coinvoy::create($this->order, 'usdt_polygon');
    $again = Coinvoy::create($this->order, 'usdt_polygon');

    expect($again->id)->toBe($first->id);
    Http::assertSentCount(2); // assets + one create
});

it('never stores or shows an address that does not pay your wallet', function () {
    fakeGateway(gatewayPayment([], [ATTACKER]));

    expect(fn () => Coinvoy::create($this->order, 'usdt_polygon'))->toThrow(UntrustedPayment::class)
        ->and(CoinvoyPayment::count())->toBe(0);
});

it('uses the most specific wallet rule and hides coins without a wallet', function () {
    config(['coinvoy.wallets.evm' => null]);
    fakeGateway();
    expect(Coinvoy::coins())->toHaveCount(0);

    Coinvoy::settings()->set(['wallets' => ['chain:polygon' => [['address' => SECOND_WALLET, 'share' => 100]], 'asset:usdt_polygon' => [['address' => MERCHANT_WALLET, 'share' => 100]]]]);
    expect(Coinvoy::coins('25', 'USD')->first())->toMatchArray(['id' => 'usdt_polygon', 'estimate' => '25'])
        ->and(Coinvoy::payeesFor(usdtAsset())[0]['address'])->toBe(MERCHANT_WALLET);
});

it('marks the order paid exactly once from a signed webhook', function () {
    Mail::fake();
    Event::fake([PaymentPaid::class, PaymentDetected::class]);
    fakeGateway(keys: keysFor($this->keys));
    Coinvoy::create($this->order, 'usdt_polygon');

    $paid = gatewayPayment(['status' => 'paid', 'amount_received' => '25', 'amount_remaining' => '0', 'paid_at' => now()->toIso8601String(),
        'transactions' => [['txid' => '0x'.str_repeat('1', 64), 'amount' => '25', 'asset' => 'usdt_polygon', 'from' => ATTACKER, 'block' => 1, 'url' => null]]]);
    [$body, $headers] = signed(['id' => 'evt_1', 'object' => 'event', 'type' => 'payment.paid', 'data' => $paid], sodium_crypto_sign_secretkey($this->keys));

    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk()->assertJson(['duplicate' => true]);
    [$body2, $headers2] = signed(['id' => 'evt_2', 'object' => 'event', 'type' => 'payment.settled', 'data' => array_merge($paid, ['settled_at' => now()->toIso8601String()])], sodium_crypto_sign_secretkey($this->keys));
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers2), $body2)->assertOk();

    expect(Order::$paidCalls)->toBe(1)
        ->and($this->order->fresh()->status)->toBe('paid')
        ->and(CoinvoyPayment::first())->status->toBe('paid')->fulfilled_at->not->toBeNull()->settled_at->not->toBeNull();
    Event::assertDispatchedTimes(PaymentPaid::class, 1);
    Mail::assertSent(PaymentReceived::class, fn ($m) => $m->hasTo('ada@example.test'));
});

it('does not go back to an older state when webhook retries arrive out of order', function () {
    Mail::fake();
    $paid = gatewayPayment(['status' => 'paid', 'amount_received' => '25', 'amount_remaining' => '0', 'paid_at' => now()->toIso8601String()]);
    fakeGateway(payment: $paid, keys: keysFor($this->keys));
    Coinvoy::create($this->order, 'usdt_polygon');

    [$body, $headers] = signed(['id' => 'evt_new', 'object' => 'event', 'type' => 'payment.paid', 'created_at' => now()->toIso8601String(), 'data' => $paid], sodium_crypto_sign_secretkey($this->keys));
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();

    // A "confirming" event from ten minutes ago, retried only now.
    $old = gatewayPayment(['status' => 'confirming', 'amount_received' => '0', 'amount_pending' => '25']);
    [$body, $headers] = signed(['id' => 'evt_old', 'object' => 'event', 'type' => 'payment.detected', 'created_at' => now()->subMinutes(10)->toIso8601String(), 'data' => $old], sodium_crypto_sign_secretkey($this->keys));
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();

    expect(CoinvoyPayment::first()->status)->toBe('paid')
        ->and(Order::$paidCalls)->toBe(1);
});

it('rejects webhooks with a bad, old or missing signature', function () {
    fakeGateway(keys: keysFor($this->keys));
    Coinvoy::create($this->order, 'usdt_polygon');
    $event = ['id' => 'evt_9', 'object' => 'event', 'type' => 'payment.paid', 'data' => gatewayPayment(['status' => 'paid'])];

    [$body, $headers] = signed($event, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));   // someone else's key
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertStatus(401);

    [$body, $headers] = signed($event, sodium_crypto_sign_secretkey($this->keys), time() - 3600);      // replayed
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertStatus(401);

    [$body, $headers] = signed($event, sodium_crypto_sign_secretkey($this->keys));
    $this->call('POST', '/coinvoy/webhook', [], [], [], $this->transformHeadersToServerVars($headers), str_replace('"25"', '"2500"', $body))->assertStatus(401); // tampered

    $this->postJson('/coinvoy/webhook', $event)->assertStatus(401);

    expect(CoinvoyPayment::first()->status)->toBe('awaiting_payment')
        ->and(Order::$paidCalls)->toBe(0)
        ->and(WebhookEvent::where('verified', false)->count())->toBe(4);
});

it('ignores a signed update whose terms no longer pay you', function () {
    fakeGateway(keys: keysFor($this->keys));
    $payment = Coinvoy::create($this->order, 'usdt_polygon');

    expect(fn () => Coinvoy::apply($payment, array_merge(gatewayPayment([], [ATTACKER]), ['status' => 'paid'])))->toThrow(UntrustedPayment::class)
        ->and($payment->fresh()->status)->toBe('awaiting_payment');
});

it('shows the customer page and a status endpoint', function () {
    fakeGateway();
    $payment = Coinvoy::create($this->order, 'usdt_polygon');

    $this->get("/coinvoy/pay/{$payment->public_id}")->assertOk()
        ->assertSee($payment->address)->assertSee('Send only USDT on Polygon')->assertSee('25 USDT');
    $this->getJson("/coinvoy/pay/{$payment->public_id}/status")->assertOk()->assertJson(['status' => 'awaiting_payment', 'remaining' => '25']);
    $this->get('/coinvoy/pay/pay_nope')->assertNotFound();
});

it('shows the paid state and the amount still due on partial payments', function () {
    fakeGateway(gatewayPayment(['status' => 'confirming', 'amount_received' => '10', 'amount_remaining' => '15']));
    $payment = Coinvoy::create($this->order, 'usdt_polygon');

    $this->get($payment->url())->assertOk()->assertSee('Still to send')->assertSee('15 USDT');
});

it('protects the dashboard and saves wallet settings', function () {
    fakeGateway();
    $payment = Coinvoy::create($this->order, 'usdt_polygon');
    $this->get('/coinvoy')->assertRedirect('/login');

    $user = User::create(['name' => 'Owner', 'email' => 'owner@shop.test', 'password' => 'x']);
    $this->actingAs($user)->get('/coinvoy')->assertForbidden();                       // not listed, not local

    config(['coinvoy.dashboard.emails' => ['owner@shop.test']]);
    $this->actingAs($user)->get('/coinvoy')->assertOk()->assertSee('Recent payments');
    $this->get('/coinvoy/settings')->assertOk()->assertSee('USDT');
    $this->get('/coinvoy/payments')->assertOk();
    $this->get('/coinvoy/webhooks')->assertOk();

    $this->post('/coinvoy/settings', ['wallet_evm' => MERCHANT_WALLET." 60\n".SECOND_WALLET.' 30', 'fees_paid_by' => 'merchant', 'tolerance' => 0.5, 'expires_in' => 60, 'currency' => 'USD'])
        ->assertSessionHasErrors('wallet_evm');                                        // 90%
    $this->post('/coinvoy/settings', ['wallet_evm' => '0x15d34AAf54267DB7D7c367839AAf71A00a2C6A6b', 'fees_paid_by' => 'merchant', 'tolerance' => 0.5, 'expires_in' => 60, 'currency' => 'USD'])
        ->assertSessionHasErrors('wallet_evm');                                        // bad checksum
    $this->post('/coinvoy/settings', ['wallet_evm' => MERCHANT_WALLET." 60\n".SECOND_WALLET.' 40', 'fees_paid_by' => 'customer', 'tolerance' => 1, 'expires_in' => 30, 'currency' => 'eur', 'all_assets' => 1])
        ->assertSessionHasNoErrors();

    expect(Coinvoy::settings()->wallets()['evm'])->toHaveCount(2)
        ->and(Coinvoy::settings()->checkout('fees_paid_by'))->toBe('customer')
        ->and(Coinvoy::settings()->checkout('currency'))->toBe('EUR');

    $this->get("/coinvoy/payments/{$payment->public_id}")->assertOk()->assertSee('Verified')->assertSee(MERCHANT_WALLET);
});

it('renders the coin picker', function () {
    fakeGateway();
    $html = Blade::render('<x-coinvoy::coin-picker :amount="25" currency="USD" />');

    expect($html)->toContain('value="usdt_polygon"')->toContain('≈ 25')->toContain('name="coinvoy_asset"');
});
