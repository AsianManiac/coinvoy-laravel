<?php

namespace Coinvoy\Laravel\Evm;

use InvalidArgumentException;
use kornrunner\Keccak;

/**
 * The few EVM primitives needed to recompute a deposit address on your own server:
 * keccak256, abi.encode for the payment terms, CREATE2 and EIP-55 checksums.
 * Pure PHP (no GMP/BCMath needed).
 */
final class Evm
{
    public const ZERO = '0x0000000000000000000000000000000000000000';

    /** keccak256(abi.encode(payees, shares, feeRecipient, feeBps, feeToken, networkFee, ref)) */
    public static function salt(array $terms): string
    {
        $payees = array_values($terms['payees']);
        $shares = array_values($terms['shares']);
        if (count($payees) !== count($shares) || $payees === []) {
            throw new InvalidArgumentException('Payout wallets and shares do not match.');
        }

        // 7 head words; two dynamic arrays come after them.
        $headSize = 7 * 32;
        $payeesTail = self::word(count($payees)).implode('', array_map(self::addressWord(...), $payees));
        $sharesTail = self::word(count($shares)).implode('', array_map(fn ($s) => self::word((string) $s), $shares));

        $encoded = self::word($headSize)
            .self::word($headSize + strlen($payeesTail) / 2)
            .self::addressWord($terms['fee_recipient'])
            .self::word((string) $terms['fee_bps'])
            .self::addressWord($terms['fee_token'])
            .self::word((string) $terms['network_fee'])
            .self::bytes32($terms['ref'])
            .$payeesTail
            .$sharesTail;

        return '0x'.Keccak::hash(hex2bin($encoded), 256);
    }

    public static function create2(string $deployer, string $salt, string $initCodeHash): string
    {
        $data = 'ff'.self::hex40($deployer).self::hex64($salt).self::hex64($initCodeHash);

        return self::checksum('0x'.substr(Keccak::hash(hex2bin($data), 256), 24));
    }

    public static function isAddress(?string $address): bool
    {
        if (! is_string($address) || ! preg_match('/^0x[0-9a-fA-F]{40}$/', $address)) {
            return false;
        }
        $body = substr($address, 2);
        if (strtolower($body) === $body || strtoupper($body) === $body) {
            return true; // no checksum to check
        }

        return self::checksum($address) === $address;
    }

    public static function checksum(string $address): string
    {
        $lower = self::hex40($address);
        $hash = Keccak::hash($lower, 256);
        $out = '0x';
        for ($i = 0; $i < 40; $i++) {
            $out .= hexdec($hash[$i]) >= 8 ? strtoupper($lower[$i]) : $lower[$i];
        }

        return $out;
    }

    public static function same(?string $a, ?string $b): bool
    {
        return is_string($a) && is_string($b) && strtolower($a) === strtolower($b);
    }

    /** Decimal integer string to a 32-byte big-endian word (hex). */
    public static function word(string|int $dec): string
    {
        $dec = ltrim((string) $dec, '0');
        if ($dec === '') {
            return str_repeat('0', 64);
        }
        if (! ctype_digit($dec)) {
            throw new InvalidArgumentException("Not a whole number: {$dec}");
        }
        $hex = '';
        while ($dec !== '' && $dec !== '0') {
            [$dec, $rem] = self::divmod($dec, 16);
            $hex = dechex($rem).$hex;
        }
        if (strlen($hex) > 64) {
            throw new InvalidArgumentException('Number does not fit in 256 bits.');
        }

        return str_pad($hex, 64, '0', STR_PAD_LEFT);
    }

    /** Long division of a decimal string by a small integer. */
    private static function divmod(string $dec, int $by): array
    {
        $quotient = '';
        $rem = 0;
        foreach (str_split($dec) as $digit) {
            $rem = $rem * 10 + (int) $digit;
            $quotient .= intdiv($rem, $by);
            $rem %= $by;
        }

        return [ltrim($quotient, '0'), $rem];
    }

    private static function addressWord(string $address): string
    {
        return str_pad(self::hex40($address), 64, '0', STR_PAD_LEFT);
    }

    private static function hex40(string $address): string
    {
        $hex = strtolower(preg_replace('/^0x/i', '', $address));
        if (! preg_match('/^[0-9a-f]{40}$/', $hex)) {
            throw new InvalidArgumentException("Invalid address {$address}");
        }

        return $hex;
    }

    private static function hex64(string $value): string
    {
        $hex = strtolower(preg_replace('/^0x/i', '', $value));
        if (! preg_match('/^[0-9a-f]{64}$/', $hex)) {
            throw new InvalidArgumentException('Expected 32 bytes of hex.');
        }

        return $hex;
    }

    private static function bytes32(string $value): string
    {
        return self::hex64($value);
    }
}
