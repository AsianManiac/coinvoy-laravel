<?php

namespace Coinvoy\Laravel\Console;

use Coinvoy\Laravel\Coinvoy;
use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Illuminate\Console\Command;

class StatusCommand extends Command
{
    protected $signature = 'coinvoy:status';

    protected $description = 'Show the gateway connection, payout wallets and the coins customers can pay with';

    public function handle(Coinvoy $coinvoy): int
    {
        try {
            $health = $coinvoy->client()->health();
            $this->components->twoColumnDetail('Gateway', $coinvoy->client()->baseUrl().' <info>'.$health['status'].'</info>');
        } catch (CoinvoyException $e) {
            $this->components->error('Gateway unreachable: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->components->twoColumnDetail('API key', config('coinvoy.api_key') ? 'set' : 'none (keyless)');
        $this->components->twoColumnDetail('Webhook URL', (string) $coinvoy->callbackUrl());

        $rows = $coinvoy->coins()->map(fn ($a) => [
            $a['symbol'], $a['chain_name'], collect($coinvoy->payeesFor($a))->map(fn ($p) => $p['address'].' ('.$p['share'].'%)')->implode(', '),
        ]);
        $this->table(['Coin', 'Network', 'Paid out to'], $rows);
        if ($rows->isEmpty()) {
            $this->components->warn('No coins available: add a payout wallet in the dashboard (Settings).');
        }

        return self::SUCCESS;
    }
}
