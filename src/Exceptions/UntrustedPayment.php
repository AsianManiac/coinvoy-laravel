<?php

namespace Coinvoy\Laravel\Exceptions;

/**
 * The gateway returned a payment that does not pay your wallets on the expected terms.
 * Never show such an address to a customer. Logged at "critical".
 */
class UntrustedPayment extends CoinvoyException
{
    public function __construct(string $reason, public readonly ?string $paymentId = null)
    {
        parent::__construct("Deposit address refused: {$reason}", 'untrusted_payment');
    }

    public function customerMessage(): string
    {
        return __('Crypto payments are temporarily unavailable. Please choose another payment method.');
    }
}
