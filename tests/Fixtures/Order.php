<?php

namespace Coinvoy\Laravel\Tests\Fixtures;

use Coinvoy\Laravel\Concerns\HasCoinvoyPayments;
use Coinvoy\Laravel\Contracts\Payable;
use Coinvoy\Laravel\Models\CoinvoyPayment;
use Illuminate\Database\Eloquent\Model;

class Order extends Model implements Payable
{
    use HasCoinvoyPayments;

    protected $guarded = [];

    public static int $paidCalls = 0;

    public function coinvoyPaid(CoinvoyPayment $payment): void
    {
        static::$paidCalls++;
        $this->update(['status' => 'paid']);
    }
}
