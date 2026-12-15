<?php

namespace Coinvoy\Laravel\Bitcoin;

use GMP;
use InvalidArgumentException;

/**
 * The secp256k1 curve, only what public-key derivation needs: point addition, scalar
 * multiplication and (de)compression. Uses GMP. Points are [x, y] arrays; null is infinity.
 * Nothing here touches private keys.
 */
final class Secp256k1
{
    private static ?array $c = null;

    /** @return array{p: GMP, n: GMP, g: array{0: GMP, 1: GMP}} */
    private static function c(): array
    {
        return self::$c ??= [
            'p' => gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEFFFFFC2F', 16),
            'n' => gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16),
            'g' => [
                gmp_init('79BE667EF9DCBBAC55A06295CE870B07029BFCDB2DCE28D959F2815B16F81798', 16),
                gmp_init('483ADA7726A3C4655DA4FBFC0E1108A8FD17B448A68554199C47D08FFB10D4B8', 16),
            ],
        ];
    }

    public static function order(): GMP
    {
        return self::c()['n'];
    }

    /** k·G, or k·P when a point is given. */
    public static function mul(GMP $k, ?array $point = null): ?array
    {
        $point ??= self::c()['g'];
        $k = gmp_mod($k, self::c()['n']);
        $result = null;
        $addend = $point;
        $bits = gmp_strval($k, 2);
        for ($i = strlen($bits) - 1; $i >= 0; $i--) {
            if ($bits[$i] === '1') {
                $result = self::add($result, $addend);
            }
            $addend = self::double($addend);
        }

        return $result;
    }

    public static function add(?array $a, ?array $b): ?array
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }
        $p = self::c()['p'];
        if (gmp_cmp($a[0], $b[0]) === 0) {
            return gmp_cmp(gmp_mod(gmp_add($a[1], $b[1]), $p), 0) === 0 ? null : self::double($a);
        }
        $lambda = gmp_mod(gmp_mul(gmp_sub($b[1], $a[1]), gmp_invert(gmp_mod(gmp_sub($b[0], $a[0]), $p), $p)), $p);
        $x = gmp_mod(gmp_sub(gmp_sub(gmp_mul($lambda, $lambda), $a[0]), $b[0]), $p);
        $y = gmp_mod(gmp_sub(gmp_mul($lambda, gmp_sub($a[0], $x)), $a[1]), $p);

        return [$x, $y];
    }

    public static function double(?array $a): ?array
    {
        if ($a === null || gmp_cmp($a[1], 0) === 0) {
            return null;
        }
        $p = self::c()['p'];
        $lambda = gmp_mod(gmp_mul(gmp_mul(3, gmp_mul($a[0], $a[0])), gmp_invert(gmp_mod(gmp_mul(2, $a[1]), $p), $p)), $p);
        $x = gmp_mod(gmp_sub(gmp_mul($lambda, $lambda), gmp_mul(2, $a[0])), $p);
        $y = gmp_mod(gmp_sub(gmp_mul($lambda, gmp_sub($a[0], $x)), $a[1]), $p);

        return [$x, $y];
    }

    /** 33-byte compressed public key to a point (checks that it is on the curve). */
    public static function decompress(string $key): array
    {
        if (strlen($key) !== 33 || ! in_array($key[0], ["\x02", "\x03"], true)) {
            throw new InvalidArgumentException('Not a compressed public key.');
        }
        $x = self::int(substr($key, 1));
        $y = self::liftY($x);
        if ((gmp_intval(gmp_mod($y, 2)) === 1) !== ($key[0] === "\x03")) {
            $y = gmp_sub(self::c()['p'], $y);
        }

        return [$x, $y];
    }

    /** The point with this x and an even y (BIP340 lift_x). */
    public static function liftX(GMP $x): array
    {
        $y = self::liftY($x);
        if (gmp_intval(gmp_mod($y, 2)) === 1) {
            $y = gmp_sub(self::c()['p'], $y);
        }

        return [$x, $y];
    }

    public static function compress(array $point): string
    {
        return (gmp_intval(gmp_mod($point[1], 2)) === 0 ? "\x02" : "\x03").self::bytes($point[0]);
    }

    /** 32-byte big-endian encoding. */
    public static function bytes(GMP $n): string
    {
        return hex2bin(str_pad(gmp_strval($n, 16), 64, '0', STR_PAD_LEFT));
    }

    public static function int(string $bytes): GMP
    {
        return gmp_init(bin2hex($bytes), 16);
    }

    private static function liftY(GMP $x): GMP
    {
        $p = self::c()['p'];
        if (gmp_cmp($x, $p) >= 0) {
            throw new InvalidArgumentException('Point is not on the curve.');
        }
        $rhs = gmp_mod(gmp_add(gmp_powm($x, 3, $p), 7), $p);
        $y = gmp_powm($rhs, gmp_div_q(gmp_add($p, 1), 4), $p);
        if (gmp_cmp(gmp_powm($y, 2, $p), $rhs) !== 0) {
            throw new InvalidArgumentException('Point is not on the curve.');
        }

        return $y;
    }
}
