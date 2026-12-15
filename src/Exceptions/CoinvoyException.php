<?php

namespace Coinvoy\Laravel\Exceptions;

use RuntimeException;

/** The gateway answered with an error, or could not be reached. */
class CoinvoyException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'error',
        public readonly int $status = 0,
        public readonly array $fields = [],
    ) {
        parent::__construct($message, $status);
    }

    /** A short message that is safe to show a customer. */
    public function customerMessage(): string
    {
        return match (true) {
            $this->errorCode === 'invalid_request' && $this->fields !== [] => (string) collect($this->fields)->flatten()->first(),
            $this->status === 429 => __('Too many attempts. Please wait a moment and try again.'),
            default => __('Crypto payments are temporarily unavailable. Please try again in a minute or choose another payment method.'),
        };
    }
}
