<?php

namespace Coinvoy\Laravel\Evm;

use Coinvoy\Laravel\Bitcoin\Xpub;
use Coinvoy\Laravel\Exceptions\UntrustedPayment;
use Throwable;

/**
 * Checks a payment object from the gateway before its address is shown to anyone:
 *
 *  1. the payout wallets and shares are exactly the ones you asked for,
 *  2. the platform fee and network fee are within your limits,
 *  3. the router and vault code are the audited ones you pinned in config,
 *  4. the fee token is the coin being paid (or zero for the native coin) on the right chain,
 *  5. the deposit address is the CREATE2 address of those terms.
 *
 * If all hold, only those wallets can ever receive the money: the contract has no owner and
 * the address can only pay out according to these terms.
 *
 * Bitcoin is paid straight to your own wallet: the address is re-derived here from your
 * extended public key at the index the gateway used, and must match exactly.
 */
class DepositVerifier
{
    public function __construct(private array $config) {}

    /**
     * @param  array  $payment  payment object returned by the API
     * @param  array<array{address:string, share:int|float}>  $payees  what was requested (shares in %)
     */
    public function verify(array $payment, array $payees): void
    {
        $id = $payment['id'] ?? null;
        $fail = fn (string $why) => throw new UntrustedPayment($why, $id);

        // Decided by what you asked for, never by what the gateway claims.
        if (isset($payees[0]['xpub'])) {
            $this->verifyBitcoin($payment, $payees[0], $fail);

            return;
        }

        $terms = $payment['terms'] ?? null;
        $asset = $payment['asset'] ?? [];
        if (! is_array($terms) || ($asset['family'] ?? 'evm') !== 'evm') {
            $fail('no EVM payout terms in the response');
        }

        // 1. Wallets and shares.
        $expected = $this->normalise($payees);
        $got = [];
        foreach (array_values($terms['payees'] ?? []) as $i => $address) {
            $got[strtolower((string) $address)] = (int) ($terms['shares'][$i] ?? -1);
        }
        ksort($expected);
        ksort($got);
        if ($expected !== $got) {
            $fail('the payout wallets or shares differ from the ones requested');
        }

        // 2. Fees.
        $maxBps = (int) round(((float) ($this->config['max_fee_percent'] ?? 1)) * 100);
        if ((int) $terms['fee_bps'] > $maxBps) {
            $fail("the platform fee ({$terms['fee_bps']} bps) is above your limit ({$maxBps} bps)");
        }
        $amountAtomic = (string) ($payment['amount_atomic'] ?? '0');
        $maxNetwork = (float) $amountAtomic * ((float) ($this->config['max_network_fee_percent'] ?? 5)) / 100;
        if ((float) $terms['network_fee'] > $maxNetwork) {
            $fail('the network fee is too large for this amount');
        }

        // 3. Pinned contracts.
        if (! Evm::same($terms['router'] ?? null, $this->config['router'] ?? null)) {
            $fail('unexpected router contract');
        }
        if (strtolower((string) ($terms['vault_init_code_hash'] ?? '')) !== strtolower((string) ($this->config['vault_init_code_hash'] ?? ''))) {
            $fail('unexpected vault code');
        }

        // 4. Coin and chain.
        $token = $asset['contract'] ?? null ?: Evm::ZERO;
        if (! Evm::same($terms['fee_token'] ?? null, $token)) {
            $fail('the fee is not taken in the coin being paid');
        }
        if (isset($asset['chain_id'], $terms['chain_id']) && (int) $asset['chain_id'] !== (int) $terms['chain_id']) {
            $fail('chain mismatch');
        }

        // 5. Address.
        try {
            $address = Evm::create2($terms['router'], Evm::salt($terms), $terms['vault_init_code_hash']);
        } catch (Throwable $e) {
            $fail('malformed terms ('.$e->getMessage().')');
        }
        if (! Evm::same($address, $payment['address'] ?? null)) {
            $fail('the deposit address does not match its terms');
        }
    }

    /** The deposit address must be receive address #index of your own Bitcoin wallet. */
    private function verifyBitcoin(array $payment, array $mine, callable $fail): void
    {
        $terms = $payment['terms'] ?? null;
        if (! is_array($terms) || ($terms['scheme'] ?? null) !== 'xpub') {
            $fail('no Bitcoin payout terms in the response');
        }
        if (! isset($terms['index']) || ! is_numeric($terms['index']) || (int) $terms['index'] < 0) {
            $fail('malformed terms (address index)');
        }
        $maxBps = (int) round(((float) ($this->config['max_fee_percent'] ?? 1)) * 100);
        if ((int) ($terms['fee_bps'] ?? 0) > $maxBps) {
            $fail("the platform fee ({$terms['fee_bps']} bps) is above your limit ({$maxBps} bps)");
        }
        try {
            $key = Xpub::parse($mine['xpub'], $mine['address_type'] ?? null);
            $expected = $key->address((int) $terms['index'], (string) ($terms['network'] ?? 'mainnet'));
        } catch (Throwable $e) {
            $fail('could not derive the address ('.$e->getMessage().')');
        }
        if (isset($terms['address_type']) && $terms['address_type'] !== $key->type) {
            $fail('the address type differs from the one requested');
        }
        if (strtolower($expected) !== strtolower((string) ($payment['address'] ?? ''))) {
            $fail("the deposit address is not one of your wallet's addresses");
        }
    }

    /** Shares in % (any precision) to basis points keyed by lower-case address. */
    public function normalise(array $payees): array
    {
        $out = [];
        foreach (array_values($payees) as $p) {
            $key = strtolower($p['address']);
            $out[$key] = ($out[$key] ?? 0) + (int) round(((float) $p['share']) * 100); // same rounding as the API
        }

        return $out;
    }
}
