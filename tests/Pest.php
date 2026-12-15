<?php

use Coinvoy\Laravel\Evm\Evm;
use Coinvoy\Laravel\Tests\TestCase;
use Illuminate\Support\Facades\Http;

uses(TestCase::class)->in('Feature', 'Unit');

const ROUTER = '0x3D29C2e32827C9B62dde20B56320C75B5A626300';
const VAULT_INIT_HASH = '0xf04fb1fc9be6d495c5966668c4c833a0773588b995c89d9083342ddd8e2e28f6';
const FEE_WALLET = '0x90F79bf6EB2c4f870365E785982E1f101E93b906';
const MERCHANT_WALLET = '0x15d34AAf54267DB7D7c367839AAf71A00a2C6A65';
const SECOND_WALLET = '0x976EA74026E726554dB657fA54763abd0C3a0aa9';
const USDT_CONTRACT = '0xe7f1725E7734CE288F8367e1Bb143E90bb3F0512';
const ATTACKER = '0x70997970C51812dc3A010C7d01b50e0d17dc79C8';

function usdtAsset(): array
{
    return [
        'id' => 'usdt_polygon', 'symbol' => 'USDT', 'name' => 'Tether USD', 'chain' => 'polygon', 'chain_name' => 'Polygon',
        'chain_id' => 137, 'family' => 'evm', 'contract' => USDT_CONTRACT, 'decimals' => 6, 'display_decimals' => 2,
        'stablecoin' => true, 'min_amount_usd' => '1.00', 'confirmations' => 64, 'logo' => 'https://gateway.test/images/coins/usdt.svg',
    ];
}

/** A payment object exactly as the gateway builds it, with a correct CREATE2 address. */
function gatewayPayment(array $override = [], array $payees = [MERCHANT_WALLET], array $shares = [10000]): array
{
    $terms = array_merge([
        'payees' => $payees, 'shares' => $shares, 'fee_recipient' => FEE_WALLET, 'fee_bps' => 50,
        'fee_token' => USDT_CONTRACT, 'network_fee' => '50000', 'ref' => '0x'.str_repeat('ab', 32),
    ], $override['terms'] ?? []);
    $address = Evm::create2(ROUTER, Evm::salt($terms), VAULT_INIT_HASH);
    unset($override['terms']);

    return array_merge([
        'id' => 'pay_TEST0000000000000000001', 'object' => 'payment', 'status' => 'awaiting_payment', 'late' => false,
        'order_id' => 'A-100', 'metadata' => [], 'asset' => usdtAsset(), 'address' => $address,
        'amount' => '25', 'amount_atomic' => '25000000', 'amount_received' => '0', 'amount_pending' => '0',
        'amount_remaining' => '25', 'amount_forwarded' => '0', 'tolerance_bps' => 50,
        'fiat' => ['amount' => '25.00', 'currency' => 'USD', 'rate' => '1'],
        'fees' => ['paid_by' => 'merchant', 'platform_bps' => 50, 'network_fee' => '0.05', 'estimated_total' => '0.175', 'estimated_merchant_amount' => '24.825'],
        'terms' => $terms + ['router' => ROUTER, 'vault_init_code_hash' => VAULT_INIT_HASH, 'chain_id' => 137],
        'payment_uri' => 'ethereum:x', 'qr_url' => 'https://gateway.test/v1/qr', 'pay_url' => 'https://gateway.test/pay/x',
        'transactions' => [], 'settlements' => [], 'extra_assets' => [],
        'expires_at' => now()->addHour()->toIso8601String(), 'detected_at' => null, 'paid_at' => null, 'settled_at' => null,
        'created_at' => now()->toIso8601String(),
    ], $override);
}

/** Fake the gateway: assets, rates and payment creation returning $payment. */
function fakeGateway(?array $payment = null, ?array $keys = null): void
{
    $payment ??= gatewayPayment();
    Http::fake([
        'gateway.test/v1/assets' => Http::response(['object' => 'list', 'data' => [usdtAsset()]]),
        'gateway.test/v1/rates*' => Http::response(['object' => 'rates', 'currency' => 'USD', 'rates' => ['usdt_polygon' => '1.0']]),
        'gateway.test/v1/health' => Http::response(['status' => 'ok', 'name' => 'Coinvoy']),
        'gateway.test/v1/keys' => Http::response(['object' => 'list', 'data' => $keys ?? []]),
        'gateway.test/v1/payments' => Http::response($payment, 201),
        'gateway.test/v1/payments/*' => Http::response($payment),
    ]);
}
