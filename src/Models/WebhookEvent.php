<?php

namespace Coinvoy\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

/** Every webhook received, verified or not (handy when something does not add up). */
class WebhookEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'verified' => 'boolean'];

    public function getTable(): string
    {
        return config('coinvoy.table_prefix', 'coinvoy_').'webhook_events';
    }

    public function payment()
    {
        return $this->belongsTo(CoinvoyPayment::class, 'payment_id', 'public_id');
    }
}
