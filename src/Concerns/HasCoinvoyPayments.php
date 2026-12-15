<?php

namespace Coinvoy\Laravel\Concerns;

use Coinvoy\Laravel\Models\CoinvoyPayment;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Add to your Order model together with "implements Payable":
 *
 *   class Order extends Model implements Payable
 *   {
 *       use HasCoinvoyPayments;
 *
 *       public function coinvoyPaid(CoinvoyPayment $payment): void
 *       {
 *           $this->update(['payment_status' => 'paid', 'paid_at' => now()]);
 *       }
 *   }
 *
 * The defaults read "total", "currency", "order_number" and "email" columns if you have them.
 */
trait HasCoinvoyPayments
{
    public function coinvoyPayments(): MorphMany
    {
        return $this->morphMany(CoinvoyPayment::class, 'payable')->latest('id');
    }

    public function latestCoinvoyPayment(): MorphOne
    {
        return $this->morphOne(CoinvoyPayment::class, 'payable')->latestOfMany();
    }

    public function isPaidWithCoinvoy(): bool
    {
        return $this->coinvoyPayments()->where('status', 'paid')->exists();
    }

    public function coinvoyAmount(): string
    {
        return number_format((float) $this->getAttribute('total'), 2, '.', '');
    }

    public function coinvoyCurrency(): string
    {
        return (string) ($this->getAttribute('currency') ?: config('coinvoy.checkout.currency', 'USD'));
    }

    public function coinvoyOrderId(): string
    {
        return (string) ($this->getAttribute('order_number') ?: $this->getKey());
    }

    public function coinvoyEmail(): ?string
    {
        return $this->getAttribute('email');
    }

    public function coinvoyPaid(CoinvoyPayment $payment): void
    {
        // Override in your model, or listen for Coinvoy\Laravel\Events\PaymentPaid.
    }
}
