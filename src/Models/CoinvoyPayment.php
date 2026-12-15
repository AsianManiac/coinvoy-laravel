<?php

namespace Coinvoy\Laravel\Models;

use Coinvoy\Laravel\Support\Amount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Local copy of a gateway payment, linked to your order through "payable".
 *
 * @property string $public_id
 * @property string $status awaiting_payment|confirming|paid|partially_paid|expired
 * @property array $data the last payment object from the gateway
 */
class CoinvoyPayment extends Model
{
    public const OPEN = ['awaiting_payment', 'confirming'];

    public const LABELS = [
        'awaiting_payment' => 'Waiting for payment',
        'confirming' => 'Confirming',
        'paid' => 'Paid',
        'partially_paid' => 'Partly paid',
        'expired' => 'Expired',
    ];

    protected $guarded = [];

    protected $casts = [
        'payees' => 'array',
        'data' => 'array',
        'late' => 'boolean',
        'fiat_amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'settled_at' => 'datetime',
        'fulfilled_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('coinvoy.table_prefix', 'coinvoy_').'payments';
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function webhookEvents()
    {
        return $this->hasMany(WebhookEvent::class, 'payment_id', 'public_id')->latest('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true) && (! $this->expires_at || $this->expires_at->isFuture());
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** Funds seen but not yet enough (or not yet confirmed). */
    public function hasPartial(): bool
    {
        return Amount::cmp($this->seen(), '0') > 0 && Amount::cmp($this->seen(), $this->amount) < 0;
    }

    /** Confirmed + pending (unconfirmed) coin amount. */
    public function seen(): string
    {
        return (string) ($this->data['amount_received_total'] ?? $this->addDecimals($this->amount_received, $this->amount_pending));
    }

    public function remaining(): string
    {
        return (string) ($this->data['amount_remaining'] ?? $this->amount);
    }

    public function progress(): int
    {
        $amount = (float) $this->amount;

        return $amount > 0 ? (int) min(100, floor((float) $this->seen() / $amount * 100)) : 0;
    }

    public function statusLabel(): string
    {
        return __(self::LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status)));
    }

    public function url(): string
    {
        return route('coinvoy.pay', $this);
    }

    public function decimals(): int
    {
        return (int) ($this->data['asset']['decimals'] ?? 18);
    }

    public function displayDecimals(): int
    {
        return (int) ($this->data['asset']['display_decimals'] ?? 6);
    }

    public function logo(): ?string
    {
        return $this->data['asset']['logo'] ?? null;
    }

    /** Bitcoin: paid to an address of the shop's own wallet (no forwarding step). */
    public function isBitcoin(): bool
    {
        return ($this->data['terms']['scheme'] ?? null) === 'xpub';
    }

    public function chainName(): string
    {
        return (string) ($this->data['asset']['chain_name'] ?? $this->network);
    }

    /**
     * Link for wallets: EIP-681 (token transfer or native send) or BIP21 for Bitcoin, for
     * $amount, or for the amount still to pay when funds were already seen.
     */
    public function walletUri(?string $amount = null): string
    {
        $amount ??= $this->hasPartial() ? $this->remaining() : $this->amount;
        if ($this->isBitcoin()) {
            $btc = str_contains((string) $amount, '.') ? rtrim(rtrim((string) $amount, '0'), '.') : (string) $amount;

            return "bitcoin:{$this->address}".($btc !== '' && $btc !== '0' ? "?amount={$btc}" : '');
        }
        $atomic = Amount::toAtomic($amount, $this->decimals());
        $chainId = $this->data['asset']['chain_id'] ?? 1;
        $contract = $this->data['asset']['contract'] ?? null;

        return $contract
            ? "ethereum:{$contract}@{$chainId}/transfer?address={$this->address}&uint256={$atomic}"
            : "ethereum:{$this->address}@{$chainId}?value={$atomic}";
    }

    public function transactions(): array
    {
        return $this->data['transactions'] ?? [];
    }

    public function settlements(): array
    {
        return $this->data['settlements'] ?? [];
    }

    private function addDecimals(string $a, string $b): string
    {
        $d = $this->decimals();

        // Atomic integers fit in a float only up to 2^53, so add digit strings instead.
        $x = Amount::toAtomic($a, $d);
        $y = Amount::toAtomic($b, $d);
        $sum = '';
        $carry = 0;
        for ($i = strlen($x) - 1, $j = strlen($y) - 1; $i >= 0 || $j >= 0 || $carry; $i--, $j--) {
            $s = ($i >= 0 ? (int) $x[$i] : 0) + ($j >= 0 ? (int) $y[$j] : 0) + $carry;
            $sum = ($s % 10).$sum;
            $carry = intdiv($s, 10);
        }
        $sum = str_pad(ltrim($sum, '0'), $d + 1, '0', STR_PAD_LEFT);

        return Amount::short(substr($sum, 0, -$d ?: null).($d ? '.'.substr($sum, -$d) : ''), $d);
    }
}
