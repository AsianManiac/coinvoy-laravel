<?php

namespace Coinvoy\Laravel\Http\Controllers;

use Coinvoy\Laravel\Bitcoin\Xpub;
use Coinvoy\Laravel\Coinvoy;
use Coinvoy\Laravel\Evm\Evm;
use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Coinvoy\Laravel\Models\CoinvoyPayment;
use Coinvoy\Laravel\Models\WebhookEvent;
use Coinvoy\Laravel\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** The Blade dashboard at /coinvoy: payments, payout wallets, coins and options. */
class DashboardController extends Controller
{
    public function __construct(private Coinvoy $coinvoy) {}

    public function overview(): View
    {
        $paid = CoinvoyPayment::query()->where('status', 'paid');
        $since = now()->subDays(30);
        [$connection, $coins] = $this->connection();

        return view('coinvoy::dashboard.overview', [
            'stats' => [
                'paid30' => (clone $paid)->where('paid_at', '>=', $since)->count(),
                'volume30' => (clone $paid)->where('paid_at', '>=', $since)->get()->groupBy('fiat_currency')->map->sum('fiat_amount'),
                'open' => CoinvoyPayment::query()->open()->where('expires_at', '>', now())->count(),
                'attention' => CoinvoyPayment::query()->where(fn ($q) => $q->where('status', 'partially_paid')->orWhere('late', true))->where('created_at', '>=', $since)->count(),
            ],
            'recent' => CoinvoyPayment::query()->latest('id')->limit(8)->get(),
            'connection' => $connection,
            'coins' => $coins,
            'walletsSet' => $this->coinvoy->settings()->wallets() !== [],
            'webhookIssues' => WebhookEvent::query()->where('created_at', '>=', now()->subDay())
                ->where(fn ($q) => $q->where('verified', false)->orWhere('result', 'like', 'failed%')->orWhere('result', 'like', 'refused%'))->count(),
        ]);
    }

    public function payments(Request $request): View
    {
        $payments = CoinvoyPayment::query()
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), function ($q, $term) {
                $q->where(fn ($w) => $w->where('public_id', 'like', "%{$term}%")->orWhere('order_id', 'like', "%{$term}%")->orWhere('address', 'like', "%{$term}%"));
            })
            ->latest('id')->paginate(25)->withQueryString();

        return view('coinvoy::dashboard.payments', ['payments' => $payments]);
    }

    public function payment(CoinvoyPayment $payment): View
    {
        return view('coinvoy::dashboard.payment', ['payment' => $payment->load('webhookEvents')]);
    }

    public function refresh(CoinvoyPayment $payment): RedirectResponse
    {
        try {
            $this->coinvoy->refresh($payment, check: true);

            return back()->with('coinvoy_status', __('Updated from the gateway.'));
        } catch (CoinvoyException $e) {
            return back()->withErrors(['refresh' => $e->getMessage()]);
        }
    }

    public function settings(): View
    {
        $settings = $this->coinvoy->settings();
        [$connection, $coins] = $this->connection();

        return view('coinvoy::dashboard.settings', [
            'settings' => $settings,
            'wallets' => $settings->wallets(),
            'enabled' => $settings->enabledAssets(),
            'coins' => collect($coins)->groupBy('chain_name'),
            'connection' => $connection,
            'webhookUrl' => $this->coinvoy->callbackUrl(),
            'bitcoin' => $settings->bitcoin(),
            'btcKey' => $this->coinvoy->bitcoinKey(),
            'btcCoin' => collect($coins)->first(fn ($c) => Coinvoy::isXpubCoin($c)),
            'btcProblem' => $this->coinvoy->bitcoinProblem(collect($coins)->first(fn ($c) => Coinvoy::isXpubCoin($c))),
            'gmp' => extension_loaded('gmp'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'wallet_evm' => ['nullable', 'string', 'max:2000'],
            'chain_wallets' => ['array'],
            'chain_wallets.*' => ['nullable', 'string', 'max:2000'],
            'asset_wallets' => ['array'],
            'asset_wallets.*' => ['nullable', 'string', 'max:2000'],
            'all_assets' => ['nullable', 'boolean'],
            'assets' => ['array'],
            'assets.*' => ['string', 'max:64'],
            'fees_paid_by' => ['required', 'in:merchant,customer'],
            'tolerance' => ['required', 'numeric', 'min:0', 'max:10'],
            'expires_in' => ['required', 'integer', 'min:15', 'max:10080'],
            'currency' => ['required', 'string', 'size:3'],
            'mail_customer' => ['nullable', 'boolean'],
            'mail_admin' => ['nullable', 'email'],
            'btc_xpub' => ['nullable', 'string', 'max:400'],
            'btc_address_type' => ['nullable', 'in:'.implode(',', array_keys(Xpub::TYPES))],
        ]);

        // Bitcoin: an extended PUBLIC key. Private keys are refused and never stored.
        $btcText = preg_replace('/\s+/', '', (string) ($data['btc_xpub'] ?? ''));
        $bitcoin = null;
        if ($btcText !== '') {
            if (! extension_loaded('gmp')) {
                throw ValidationException::withMessages(['btc_xpub' => __('Bitcoin needs the PHP GMP extension on this server.')]);
            }
            try {
                $key = Xpub::parse($btcText, $data['btc_address_type'] ?? null);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['btc_xpub' => $e->getMessage()]);
            }
            $bitcoin = ['xpub' => $btcText, 'address_type' => $key->type];
        }

        $wallets = [];
        $rules = ['evm' => $data['wallet_evm'] ?? ''];
        foreach ($data['chain_wallets'] ?? [] as $chain => $text) {
            $rules['chain:'.$chain] = $text;
        }
        foreach ($data['asset_wallets'] ?? [] as $asset => $text) {
            $rules['asset:'.$asset] = $text;
        }
        $errors = [];
        foreach ($rules as $key => $text) {
            if (trim((string) $text) === '') {
                continue;
            }
            $payees = Settings::parsePayees($text);
            $problem = $this->checkPayees($payees);
            if ($problem) {
                $field = $key === 'evm' ? 'wallet_evm' : (str_starts_with($key, 'chain:') ? 'chain_wallets.'.substr($key, 6) : 'asset_wallets.'.substr($key, 6));
                $errors[$field] = $problem;
            }
            $wallets[$key] = $payees;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $this->coinvoy->settings()->set([
            'wallets' => $wallets,
            'assets' => $request->boolean('all_assets') ? null : array_values($data['assets'] ?? []),
            'checkout' => [
                'fees_paid_by' => $data['fees_paid_by'],
                'tolerance' => (float) $data['tolerance'],
                'expires_in' => (int) $data['expires_in'],
                'currency' => strtoupper($data['currency']),
            ],
            'mail' => ['customer' => $request->boolean('mail_customer'), 'admin' => $data['mail_admin'] ?? null],
            'bitcoin' => $bitcoin,
        ]);

        return back()->with('coinvoy_status', __('Settings saved.'));
    }

    public function webhooks(): View
    {
        return view('coinvoy::dashboard.webhooks', ['events' => WebhookEvent::query()->latest('id')->paginate(40)]);
    }

    /** Create a payment link for any amount (phone orders, invoices, or a quick test). */
    public function createLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'max:10'],
            'asset' => ['required', 'string', 'max:64'],
            'order_id' => ['nullable', 'string', 'max:190'],
        ]);

        try {
            $payment = $this->coinvoy->create([
                'amount' => (string) $data['amount'],
                'currency' => strtoupper($data['currency']),
                'order_id' => $data['order_id'] ?? null,
            ], $data['asset']);
        } catch (CoinvoyException $e) {
            return back()->withInput()->withErrors(['link' => $e->getMessage()]);
        }

        return redirect()->route('coinvoy.dashboard.payment', $payment)
            ->with('coinvoy_status', __('Payment link created: :url', ['url' => $payment->url()]));
    }

    private function checkPayees(array $payees): ?string
    {
        if (count($payees) > 10) {
            return __('At most 10 wallets.');
        }
        $seen = [];
        $total = 0.0;
        foreach ($payees as $p) {
            if (! Evm::isAddress($p['address']) || Evm::same($p['address'], Evm::ZERO)) {
                return __(':address is not a valid EVM wallet address (check the capital letters).', ['address' => $p['address']]);
            }
            if (isset($seen[strtolower($p['address'])])) {
                return __('The same wallet appears twice.');
            }
            $seen[strtolower($p['address'])] = true;
            if ($p['share'] === null || $p['share'] <= 0) {
                return __('Give each wallet a share, e.g. ":address 50".', ['address' => $p['address']]);
            }
            $total += round($p['share'] * 100);
        }

        return (int) $total === 10000 ? null : __('Shares must add up to 100%.');
    }

    /** @return array{0: array{ok: bool, message: string, name?: string}, 1: array} */
    private function connection(): array
    {
        try {
            $health = $this->coinvoy->client()->health();
            $coins = $this->coinvoy->client()->assets();

            return [['ok' => true, 'message' => $health['status'] ?? 'ok', 'name' => $health['name'] ?? null, 'keyless' => $health['keyless'] ?? null], $coins];
        } catch (CoinvoyException $e) {
            return [['ok' => false, 'message' => $e->getMessage()], []];
        }
    }
}
