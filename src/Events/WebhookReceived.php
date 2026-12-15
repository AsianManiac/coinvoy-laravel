<?php

namespace Coinvoy\Laravel\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Every verified webhook, including types this package does not handle itself. */
class WebhookReceived
{
    use Dispatchable;

    public function __construct(public array $event) {}
}
