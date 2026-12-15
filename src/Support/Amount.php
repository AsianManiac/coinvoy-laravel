<?php

namespace Coinvoy\Laravel\Support;

use InvalidArgumentException;

/** String-only amount helpers: money never goes through floats. */
final class Amount
{
    /** "12.5", 6 decimals -> "12500000" */
    public static function toAtomic(string $decimal, int $decimals): string
    {
        if (! preg_match('/^\d+(\.\d+)?$/', $decimal)) {
            throw new InvalidArgumentException("Invalid amount {$decimal}");
        }
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
        $fraction = substr(str_pad($fraction, $decimals, '0'), 0, $decimals);
        $atomic = ltrim($whole.$fraction, '0');

        return $atomic === '' ? '0' : $atomic;
    }

    /** Display: at most $places decimals, no trailing zeros, thousands kept plain. */
    public static function short(?string $decimal, int $places = 8): string
    {
        if ($decimal === null || $decimal === '') {
            return '0';
        }
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
        $fraction = rtrim(substr($fraction, 0, $places), '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    /** Compare two non-negative decimal strings: -1, 0 or 1. */
    public static function cmp(string $a, string $b): int
    {
        [$aw, $af] = array_pad(explode('.', $a, 2), 2, '');
        [$bw, $bf] = array_pad(explode('.', $b, 2), 2, '');
        $aw = ltrim($aw, '0');
        $bw = ltrim($bw, '0');
        if (strlen($aw) !== strlen($bw)) {
            return strlen($aw) <=> strlen($bw);
        }
        $len = max(strlen($af), strlen($bf));

        return strcmp($aw.str_pad($af, $len, '0'), $bw.str_pad($bf, $len, '0')) <=> 0;
    }
}
