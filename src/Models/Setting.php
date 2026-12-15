<?php

namespace Coinvoy\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'json'];

    public function getTable(): string
    {
        return config('coinvoy.table_prefix', 'coinvoy_').'settings';
    }
}
