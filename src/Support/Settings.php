<?php

namespace Coinvoy\Laravel\Support;

use Coinvoy\Laravel\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Options saved in the dashboard, falling back to config/coinvoy.php.
 *
 *   wallets   ['evm' => [[address, share]], 'chain:polygon' => [...], 'asset:usdt_bsc' => [...]]
 *   bitcoin   ['xpub' => 'zpub…', 'address_type' => 'p2wpkh']
 *   assets    enabled asset ids (null = all)
 *   checkout  fees_paid_by, tolerance, expires_in, currency
 *   mail      customer (bool), admin (email)
 */
class Settings
{
    private const CACHE = 'coinvoy:settings';

    private ?array $values = null;

    public function all(): array
    {
        return $this->values ??= Cache::rememberForever(self::CACHE, function () {
            try {
                return Setting::query()->pluck('value', 'key')->all();
            } catch (Throwable) {
                return []; // not migrated yet
            }
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) && $all[$key] !== null ? $all[$key] : $default;
    }

    public function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget(self::CACHE);
        $this->values = null;
    }

    /** The wallet rules: dashboard first, then COINVOY_EVM_WALLET. */
    public function wallets(): array
    {
        $saved = $this->get('wallets');
        if (is_array($saved) && $saved !== []) {
            return $saved;
        }
        $env = config('coinvoy.wallets.evm');

        return $env ? ['evm' => self::parsePayees($env)] : [];
    }

    /**
     * The Bitcoin wallet key: dashboard first, then COINVOY_BTC_XPUB.
     *
     * @return array{xpub: string, address_type: string}|null
     */
    public function bitcoin(): ?array
    {
        $saved = $this->get('bitcoin');
        $xpub = trim((string) (is_array($saved) ? ($saved['xpub'] ?? '') : config('coinvoy.bitcoin.xpub')));
        if ($xpub === '') {
            return null;
        }
        $type = (string) (is_array($saved) ? ($saved['address_type'] ?? '') : config('coinvoy.bitcoin.address_type'));

        return ['xpub' => $xpub, 'address_type' => $type ?: 'p2wpkh'];
    }

    public function checkout(string $key): mixed
    {
        return Arr::get($this->get('checkout', []), $key, config("coinvoy.checkout.{$key}"));
    }

    public function enabledAssets(): ?array
    {
        $saved = $this->get('assets');

        return is_array($saved) ? $saved : config('coinvoy.checkout.assets');
    }

    public function mail(string $key): mixed
    {
        return Arr::get($this->get('mail', []), $key, config("coinvoy.mail.{$key}"));
    }

    /**
     * "0xAAA" | "0xAAA:70,0xBBB:30" | "0xAAA 70\n0xBBB 30" -> [['address' => ..., 'share' => ...]]
     */
    public static function parsePayees(string $text): array
    {
        $rows = preg_split('/[\r\n,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($rows as $row) {
            $parts = preg_split('/[\s:=]+/', trim($row), -1, PREG_SPLIT_NO_EMPTY);
            if (! $parts) {
                continue;
            }
            $out[] = ['address' => $parts[0], 'share' => isset($parts[1]) ? (float) rtrim($parts[1], '%') : null];
        }
        if (count($out) === 1 && $out[0]['share'] === null) {
            $out[0]['share'] = 100;
        }

        return $out;
    }

    public static function formatPayees(?array $payees): string
    {
        if (! $payees) {
            return '';
        }
        if (count($payees) === 1 && (float) $payees[0]['share'] === 100.0) {
            return $payees[0]['address'];
        }

        return collect($payees)->map(fn ($p) => $p['address'].' '.rtrim(rtrim(number_format((float) $p['share'], 2, '.', ''), '0'), '.'))->implode("\n");
    }

    public function tableExists(): bool
    {
        try {
            return Schema::hasTable(config('coinvoy.table_prefix', 'coinvoy_').'settings');
        } catch (Throwable) {
            return false;
        }
    }
}
