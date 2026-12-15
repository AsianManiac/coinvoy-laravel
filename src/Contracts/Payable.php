<?php

namespace Coinvoy\Laravel\Contracts;

use Coinvoy\Laravel\Models\CoinvoyPayment;

/**
 * Something a customer can pay for, usually your Order model. Use the HasCoinvoyPayments
 * trait for sensible defaults and override what differs in your app.
 */
interface Payable
{
    /** Price in your shop currency, e.g. "129.00". */
    public function coinvoyAmount(): string;

    /** ISO code of that price (USD, EUR, ...). */
    public function coinvoyCurrency(): string;

    /** Your order reference, shown in the gateway and in webhooks. */
    public function coinvoyOrderId(): string;

    /** Customer email for the "payment received" mail, or null. */
    public function coinvoyEmail(): ?string;

    /** Called exactly once, when the payment is confirmed in full. Mark the order paid here. */
    public function coinvoyPaid(CoinvoyPayment $payment): void;
}
