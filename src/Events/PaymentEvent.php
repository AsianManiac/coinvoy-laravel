<?php

namespace Coinvoy\Laravel\Events;

use Coinvoy\Laravel\Models\CoinvoyPayment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Base class: every payment event carries the updated local payment. */
abstract class PaymentEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(public CoinvoyPayment $payment, public ?string $previousStatus = null) {}
}
