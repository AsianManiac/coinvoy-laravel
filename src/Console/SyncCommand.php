<?php

namespace Coinvoy\Laravel\Console;

use Coinvoy\Laravel\Coinvoy;
use Coinvoy\Laravel\Models\CoinvoyPayment;
use Illuminate\Console\Command;
use Throwable;

/**
 * Safety net if webhooks cannot reach you (firewall, downtime): pulls open and recently
 * finished payments from the gateway. Schedule it every few minutes:
 *
 *   Schedule::command('coinvoy:sync')->everyFiveMinutes();
 */
class SyncCommand extends Command
{
    protected $signature = 'coinvoy:sync {--all : Also re-read payments finished in the last 30 days}';

    protected $description = 'Refresh open Coinvoy payments from the gateway';

    public function handle(Coinvoy $coinvoy): int
    {
        $query = CoinvoyPayment::query()->where(function ($q) {
            $q->whereIn('status', CoinvoyPayment::OPEN)
                ->orWhere(fn ($w) => $w->where('status', 'paid')->whereNull('settled_at')->where('created_at', '>', now()->subDays(2)))
                ->orWhere(fn ($w) => $w->whereIn('status', ['expired', 'partially_paid'])->where('expires_at', '>', now()->subDay()));
            if ($this->option('all')) {
                $q->orWhere('created_at', '>', now()->subDays(30));
            }
        });

        $done = 0;
        foreach ($query->lazyById(100) as $payment) {
            try {
                $before = $payment->status;
                $coinvoy->refresh($payment);
                $done++;
                if ($payment->status !== $before) {
                    $this->line("{$payment->public_id}: {$before} -> {$payment->status}");
                }
            } catch (Throwable $e) {
                $this->components->warn("{$payment->public_id}: ".$e->getMessage());
            }
        }
        $this->components->info("Checked {$done} payment(s).");

        return self::SUCCESS;
    }
}
