<?php

namespace Coinvoy\Laravel\Bitcoin;

use InvalidArgumentException;

/**
 * Base58Check (legacy addresses and extended keys) and Bech32 / Bech32m (SegWit and
 * Taproot addresses), plus the hashes Bitcoin uses.
 */
final class Encoding
{
    private const B58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    private const B32 = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';

    public static function hash160(string $data): string
    {
        return hash('ripemd160', hash('sha256', $data, true), true);
    }

    public static function sha256d(string $data): string
    {
        return hash('sha256', hash('sha256', $data, true), true);
    }

    /** BIP340 tagged hash. */
    public static function taggedHash(string $tag, string $data): string
    {
        $t = hash('sha256', $tag, true);

        return hash('sha256', $t.$t.$data, true);
    }

    public static function base58CheckEncode(string $payload): string
    {
        return self::base58Encode($payload.substr(self::sha256d($payload), 0, 4));
    }

    public static function base58CheckDecode(string $text): string
    {
        $raw = self::base58Decode($text);
        if (strlen($raw) < 5) {
            throw new InvalidArgumentException('Too short.');
        }
        $payload = substr($raw, 0, -4);
        if (! hash_equals(substr(self::sha256d($payload), 0, 4), substr($raw, -4))) {
            throw new InvalidArgumentException('Checksum does not match (a character is wrong or missing).');
        }

        return $payload;
    }

    public static function base58Encode(string $bytes): string
    {
        $n = gmp_init('0'.bin2hex($bytes), 16);
        $out = '';
        while (gmp_cmp($n, 0) > 0) {
            [$n, $r] = gmp_div_qr($n, 58);
            $out = self::B58[gmp_intval($r)].$out;
        }
        $zeros = strlen($bytes) - strlen(ltrim($bytes, "\0"));

        return str_repeat('1', $zeros).$out;
    }

    public static function base58Decode(string $text): string
    {
        if ($text === '' || strspn($text, self::B58) !== strlen($text)) {
            throw new InvalidArgumentException('Not Base58.');
        }
        $n = gmp_init(0);
        foreach (str_split($text) as $ch) {
            $n = gmp_add(gmp_mul($n, 58), strpos(self::B58, $ch));
        }
        $hex = gmp_cmp($n, 0) > 0 ? gmp_strval($n, 16) : '';
        $hex = strlen($hex) % 2 ? '0'.$hex : $hex;
        $zeros = strlen($text) - strlen(ltrim($text, '1'));

        return str_repeat("\0", $zeros).hex2bin($hex);
    }

    /** SegWit address: version 0 uses Bech32, version 1+ (Taproot) uses Bech32m. */
    public static function segwitAddress(string $hrp, int $version, string $program): string
    {
        $data = [$version, ...self::convertBits(array_values(unpack('C*', $program)), 8, 5, true)];
        $const = $version === 0 ? 1 : 0x2BC830A3;
        $polymod = self::polymod([...self::hrpExpand($hrp), ...$data, 0, 0, 0, 0, 0, 0]) ^ $const;
        $checksum = [];
        for ($i = 0; $i < 6; $i++) {
            $checksum[] = ($polymod >> (5 * (5 - $i))) & 31;
        }

        return $hrp.'1'.implode('', array_map(fn ($v) => self::B32[$v], [...$data, ...$checksum]));
    }

    /**
     * Decode a SegWit address, or null when it is not one for this prefix.
     *
     * @return array{version: int, program: string}|null
     */
    public static function segwitDecode(string $hrp, string $address): ?array
    {
        $address = strtolower($address);
        $pos = strrpos($address, '1');
        if ($pos === false || substr($address, 0, $pos) !== $hrp || strlen($address) - $pos < 8) {
            return null;
        }
        $values = [];
        foreach (str_split(substr($address, $pos + 1)) as $ch) {
            $v = strpos(self::B32, $ch);
            if ($v === false) {
                return null;
            }
            $values[] = $v;
        }
        $check = self::polymod([...self::hrpExpand($hrp), ...$values]);
        $version = $values[0];
        if ($check !== ($version === 0 ? 1 : 0x2BC830A3)) {
            return null;
        }
        $bytes = self::convertBits(array_slice($values, 1, -6), 5, 8, false);
        if ($bytes === null || count($bytes) < 2 || count($bytes) > 40 || $version > 16) {
            return null;
        }

        return ['version' => $version, 'program' => pack('C*', ...$bytes)];
    }

    private static function polymod(array $values): int
    {
        $gen = [0x3B6A57B2, 0x26508E6D, 0x1EA119FA, 0x3D4233DD, 0x2A1462B3];
        $chk = 1;
        foreach ($values as $v) {
            $top = $chk >> 25;
            $chk = (($chk & 0x1FFFFFF) << 5) ^ $v;
            for ($i = 0; $i < 5; $i++) {
                if (($top >> $i) & 1) {
                    $chk ^= $gen[$i];
                }
            }
        }

        return $chk;
    }

    private static function hrpExpand(string $hrp): array
    {
        $chars = array_map('ord', str_split($hrp));

        return [...array_map(fn ($c) => $c >> 5, $chars), 0, ...array_map(fn ($c) => $c & 31, $chars)];
    }

    private static function convertBits(array $data, int $from, int $to, bool $pad): ?array
    {
        $acc = 0;
        $bits = 0;
        $out = [];
        $max = (1 << $to) - 1;
        $maxAcc = (1 << ($from + $to - 1)) - 1;
        foreach ($data as $value) {
            $acc = (($acc << $from) | $value) & $maxAcc;
            $bits += $from;
            while ($bits >= $to) {
                $bits -= $to;
                $out[] = ($acc >> $bits) & $max;
            }
        }
        if ($pad) {
            if ($bits) {
                $out[] = ($acc << ($to - $bits)) & $max;
            }
        } elseif ($bits >= $from || (($acc << ($to - $bits)) & $max)) {
            return null;
        }

        return $out;
    }
}
