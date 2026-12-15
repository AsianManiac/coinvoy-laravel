<?php

namespace Coinvoy\Laravel\Console;

use Coinvoy\Laravel\Coinvoy;
use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'coinvoy:install {--force : Overwrite a published config file}';

    protected $description = 'Publish the Coinvoy config, run its migrations and check the connection';

    public function handle(Coinvoy $coinvoy): int
    {
        $this->callSilently('vendor:publish', ['--tag' => 'coinvoy-config', '--force' => $this->option('force')]);
        $this->components->info('Published config/coinvoy.php');

        $this->call('migrate', ['--force' => true]);

        try {
            $health = $coinvoy->client()->health();
            $coins = count($coinvoy->client()->assets(fresh: true));
            $this->components->info("Connected to {$coinvoy->client()->baseUrl()} ({$health['status']}, {$coins} coins).");
        } catch (CoinvoyException $e) {
            $this->components->warn('Could not reach the gateway yet: '.$e->getMessage());
            $this->line('  Set COINVOY_API_URL (and COINVOY_API_KEY if you were given one) in .env.');
        }

        $this->newLine();
        $this->line('  Next:');
        $this->line('  1. Open <info>'.url(config('coinvoy.dashboard.path', 'coinvoy')).'/settings</info> and add your payout wallet(s).');
        $this->line('  2. Add <info>implements Payable</info> + <info>use HasCoinvoyPayments</info> to your Order model.');
        $this->line('  3. Put <info><x-coinvoy::coin-picker :amount="$total" /></info> in your checkout form.');
        $this->line('  Webhooks arrive at <info>'.route('coinvoy.webhook').'</info> (no setup needed; it is sent with each payment).');

        return self::SUCCESS;
    }
}
