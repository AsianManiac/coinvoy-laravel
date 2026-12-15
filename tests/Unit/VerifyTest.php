<?php

use Coinvoy\Laravel\Evm\DepositVerifier;
use Coinvoy\Laravel\Evm\Evm;
use Coinvoy\Laravel\Exceptions\UntrustedPayment;
use Coinvoy\Laravel\Support\Amount;
use Coinvoy\Laravel\Support\Settings;

// Same vectors as the API and the PaymentRouter contract (api/tests/Unit/EvmTest.php).
$sample = fn () => [
    'payees' => [MERCHANT_WALLET, SECOND_WALLET], 'shares' => [7000, 3000], 'fee_recipient' => FEE_WALLET,
    'fee_bps' => 50, 'fee_token' => USDT_CONTRACT, 'network_fee' => '50000', 'ref' => '0x'.str_repeat('11', 32),
];

it('computes the same salt and address as the contract', function () use ($sample) {
    expect(Evm::salt($sample()))->toBe('0x25d493cebc72e0d06696e3d453552a78460eff4109683c402e4ba9561659ffae')
        ->and(Evm::create2(ROUTER, Evm::salt($sample()), VAULT_INIT_HASH))->toBe('0x06E498ff20731855a1762070aBC21855eD853181');
});

it('encodes big numbers without GMP', function () {
    expect(Evm::word('115792089237316195423570985008687907853269984665640564039457584007913129639935'))->toBe(str_repeat('f', 64))
        ->and(Evm::word('255'))->toBe(str_pad('ff', 64, '0', STR_PAD_LEFT))
        ->and(fn () => Evm::word('115792089237316195423570985008687907853269984665640564039457584007913129639936'))->toThrow(InvalidArgumentException::class);
});

it('checks EIP-55 checksums', function () {
    expect(Evm::isAddress(MERCHANT_WALLET))->toBeTrue()
        ->and(Evm::isAddress(strtolower(MERCHANT_WALLET)))->toBeTrue()
        ->and(Evm::isAddress(substr_replace(MERCHANT_WALLET, 'a', 5, 1)))->toBeFalse()
        ->and(Evm::isAddress('0x123'))->toBeFalse();
});

it('accepts an honest payment', function () {
    $verifier = new DepositVerifier(config('coinvoy.verify'));
    $verifier->verify(gatewayPayment(), [['address' => MERCHANT_WALLET, 'share' => 100]]);
    $verifier->verify(
        gatewayPayment([], [MERCHANT_WALLET, SECOND_WALLET], [6667, 3333]),
        [['address' => SECOND_WALLET, 'share' => 33.33], ['address' => strtolower(MERCHANT_WALLET), 'share' => 66.67]],
    );
})->throwsNoExceptions();

it('refuses a payment that would not pay you as asked', function (array $payment, string $reason) {
    (new DepositVerifier(config('coinvoy.verify')))->verify($payment, [['address' => MERCHANT_WALLET, 'share' => 100]]);
})->throws(UntrustedPayment::class)->with([
    'someone else\'s wallet' => fn () => [gatewayPayment([], [ATTACKER]), 'wallets'],
    'extra payee' => fn () => [gatewayPayment([], [MERCHANT_WALLET, ATTACKER], [9000, 1000]), 'wallets'],
    'fee above your limit' => fn () => [gatewayPayment(['terms' => ['fee_bps' => 150]]), 'fee'],
    'huge network fee' => fn () => [gatewayPayment(['terms' => ['network_fee' => '5000000']]), 'network'],
    'fee in another token' => fn () => [gatewayPayment(['terms' => ['fee_token' => SECOND_WALLET]]), 'token'],
    'address not from terms' => fn () => [array_merge(gatewayPayment(), ['address' => ATTACKER]), 'address'],
    'different router' => fn () => [array_replace_recursive(gatewayPayment(), ['terms' => ['router' => ATTACKER]]), 'router'],
    'different vault code' => fn () => [array_replace_recursive(gatewayPayment(), ['terms' => ['vault_init_code_hash' => '0x'.str_repeat('00', 32)]]), 'vault'],
    'wrong chain' => fn () => [array_replace_recursive(gatewayPayment(), ['terms' => ['chain_id' => 1]]), 'chain'],
]);

it('parses wallet lists the way people type them', function () {
    expect(Settings::parsePayees(MERCHANT_WALLET))->toBe([['address' => MERCHANT_WALLET, 'share' => 100]])
        ->and(Settings::parsePayees(MERCHANT_WALLET.":70,\n".SECOND_WALLET.' 30%'))->toBe([
            ['address' => MERCHANT_WALLET, 'share' => 70.0], ['address' => SECOND_WALLET, 'share' => 30.0],
        ]);
});

it('handles amounts as strings', function () {
    expect(Amount::toAtomic('12.5', 6))->toBe('12500000')
        ->and(Amount::toAtomic('0.000000000000000001', 18))->toBe('1')
        ->and(Amount::short('1.23456789012', 4))->toBe('1.2345')
        ->and(Amount::short('25.000000'))->toBe('25')
        ->and(Amount::cmp('10.5', '9.99'))->toBe(1)
        ->and(Amount::cmp('0.10', '0.1'))->toBe(0);
});
