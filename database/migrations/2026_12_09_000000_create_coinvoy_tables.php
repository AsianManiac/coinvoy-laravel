<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $p = config('coinvoy.table_prefix', 'coinvoy_');

        Schema::create($p.'payments', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();          // the gateway's pay_… id
            $table->nullableMorphs('payable');                    // your order (any model)
            $table->string('order_id', 190)->nullable()->index();
            $table->string('asset', 64);                          // usdt_polygon
            $table->string('symbol', 16);
            $table->string('network', 64);
            $table->string('address', 100);                       // verified deposit address
            $table->string('amount', 80);                         // coin amount the customer pays
            $table->string('amount_received', 80)->default('0');
            $table->string('amount_pending', 80)->default('0');
            $table->decimal('fiat_amount', 20, 2)->nullable();
            $table->string('fiat_currency', 8)->nullable();
            $table->string('status', 32)->index();
            $table->boolean('late')->default(false);
            $table->json('payees');                                // what we asked for, re-checked on every update
            $table->json('data');                                  // last payment object from the gateway
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();        // when your order was marked paid (exactly once)
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create($p.'webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 64)->unique();
            $table->string('type', 64);
            $table->string('payment_id', 40)->nullable()->index();
            $table->boolean('verified');
            $table->string('result', 190)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create($p.'settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $p = config('coinvoy.table_prefix', 'coinvoy_');
        Schema::dropIfExists($p.'settings');
        Schema::dropIfExists($p.'webhook_events');
        Schema::dropIfExists($p.'payments');
    }
};
