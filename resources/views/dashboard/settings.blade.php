@php
    use Coinvoy\Laravel\Support\Settings;
    $all = $enabled === null;
    $chains = $coins->map(fn ($list) => $list->first())->values();
@endphp
<x-coinvoy::dashboard.layout :title="__('Wallets & settings')">
    <div class="cvd-head">
        <div>
            <h1>{{ __('Wallets & settings') }}</h1>
            <div class="cv-muted">{{ __('Payments go straight from the customer to these wallets. Nothing is held by anyone in between.') }}</div>
        </div>
    </div>

    <form method="post" action="{{ route('coinvoy.dashboard.settings.save') }}">
        @csrf

        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Payout wallet') }}</h2></div>
            <div class="cvd-card-body">
                <label class="cvd-label" for="wallet_evm">{{ __('Your EVM wallet address') }}</label>
                <textarea class="cvd-input" id="wallet_evm" name="wallet_evm" rows="2" placeholder="0x…" spellcheck="false">{{ old('wallet_evm', Settings::formatPayees($wallets['evm'] ?? null)) }}</textarea>
                <div class="cvd-help">
                    {{ __('One address receives every coin on every EVM network (Ethereum, BNB Chain, Polygon, Base, Arbitrum, …). Use a wallet you control, such as MetaMask, Trust Wallet, Ledger or a Safe, not an exchange deposit address.') }}<br>
                    {{ __('To split each payment, put one wallet per line with its share, e.g.') }} <span class="cv-mono">0xAAA… 70</span> / <span class="cv-mono">0xBBB… 30</span>.
                </div>
            </div>
        </div>

        <div class="cvd-card">
            <div class="cvd-card-head">
                <h2>{{ __('Bitcoin wallet') }}</h2>
                @if ($btcKey && ! $btcProblem)
                    <span class="cv-badge cv-badge-paid">{{ __('Ready') }}</span>
                @endif
            </div>
            <div class="cvd-card-body" style="display:grid;gap:14px">
                <div>
                    <label class="cvd-label" for="btc_xpub">{{ __('Extended public key (zpub, ypub or xpub)') }}</label>
                    <textarea class="cvd-input cv-mono" id="btc_xpub" name="btc_xpub" rows="2" placeholder="zpub6r… / xpub6C… / wpkh([…]xpub…/0/*)" spellcheck="false" autocomplete="off">{{ old('btc_xpub', $bitcoin['xpub'] ?? '') }}</textarea>
                    @error('btc_xpub')<div class="cv-note cv-note-bad" style="margin-top:6px">{{ $message }}</div>@enderror
                    <div class="cvd-help">
                        {{ __('Bitcoin is paid straight into your own wallet: each payment gets the next receive address of this key. A public key can only create addresses; it cannot spend. Never paste a key that starts with xprv, yprv or zprv.') }}<br>
                        {{ __('Where to find it: Sparrow → Settings → Keystore · Electrum → Wallet → Information · Ledger Live → account → Edit account → Advanced · Trezor Suite → account → Details → Show public key · BlueWallet → wallet → Show XPUB.') }}
                    </div>
                </div>
                <div style="max-width:320px">
                    <label class="cvd-label" for="btc_address_type">{{ __('Address type (plain xpub keys only)') }}</label>
                    <select class="cvd-input" id="btc_address_type" name="btc_address_type">
                        @foreach (\Coinvoy\Laravel\Bitcoin\Xpub::TYPES as $type => $label)
                            <option value="{{ $type }}" @selected(old('btc_address_type', $bitcoin['address_type'] ?? 'p2wpkh') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($btcKey && ! $btcProblem)
                    <div class="cv-note">
                        {{ __('First receive addresses: check that your wallet shows the same ones.') }}
                        @foreach ([0, 1, 2] as $i)
                            <div class="cv-mono cv-small">#{{ $i }} {{ $btcKey->address($i, $btcCoin['network'] ?? 'mainnet') }}</div>
                        @endforeach
                    </div>
                @elseif ($btcProblem && ($bitcoin || ! $gmp))
                    <div class="cv-note cv-note-bad">{{ $btcProblem }}</div>
                @endif
                <div class="cvd-help">{{ __('Bitcoin needs COINVOY_API_KEY in .env: the gateway bills its fee to your account instead of taking it from the payment.') }}</div>
            </div>
        </div>

        <div class="cvd-card">
            <div class="cvd-card-head">
                <h2>{{ __('Coins') }}</h2>
                <label class="cvd-check"><input type="checkbox" name="all_assets" value="1" @checked(old('all_assets', $all)) data-cv-all> {{ __('Offer every coin the gateway supports') }}</label>
            </div>
            @if (! $connection['ok'])
                <div class="cvd-card-body"><div class="cv-note cv-note-bad">{{ __('Cannot load the coin list: :msg', ['msg' => $connection['message']]) }}</div></div>
            @else
                <div class="cvd-scroll">
                    <table class="cvd-table">
                        <thead><tr><th style="width:40px"></th><th>{{ __('Coin') }}</th><th>{{ __('Paid out to (optional, overrides the wallet above)') }}</th></tr></thead>
                        <tbody>
                        @foreach ($coins as $network => $list)
                            @php $chainKey = $list->first()['chain']; @endphp
                            <tr style="background:#f8fafc">
                                <td></td>
                                <td class="cv-strong">{{ $network }} <span class="cv-muted cv-small">{{ __('all coins') }}</span></td>
                                @if (\Coinvoy\Laravel\Coinvoy::isXpubCoin($list->first()))
                                <td class="cv-small cv-muted">{{ __('Paid into your own Bitcoin wallet') }}</td>
                                @else
                                <td><input class="cvd-input cv-mono" style="font-size:12px" name="chain_wallets[{{ $chainKey }}]" value="{{ old('chain_wallets.'.$chainKey, str_replace("\n", ', ', Settings::formatPayees($wallets['chain:'.$chainKey] ?? null))) }}" placeholder="{{ __('same as above') }}" spellcheck="false"></td>
                                @endif
                            </tr>
                            @foreach ($list as $coin)
                                <tr>
                                    <td><input type="checkbox" name="assets[]" value="{{ $coin['id'] }}" aria-label="{{ $coin['symbol'] }}" data-cv-coin @checked($all || in_array($coin['id'], old('assets', $enabled ?? []), true))></td>
                                    <td><span class="cvd-coin"><img src="{{ $coin['logo'] }}" alt="">{{ $coin['symbol'] }} <span class="cv-muted cv-small">{{ $coin['name'] }}</span></span></td>
                                    @if (\Coinvoy\Laravel\Coinvoy::isXpubCoin($coin))
                                    <td class="cv-small cv-muted" @style(['color: var(--cv-bad)' => $btcProblem])>{{ $btcProblem ?: __('Your Bitcoin wallet (set above)') }}</td>
                                    @else
                                    <td><input class="cvd-input cv-mono" style="font-size:12px" name="asset_wallets[{{ $coin['id'] }}]" value="{{ old('asset_wallets.'.$coin['id'], str_replace("\n", ', ', Settings::formatPayees($wallets['asset:'.$coin['id']] ?? null))) }}" placeholder="{{ __('same as network') }}" spellcheck="false"></td>
                                    @endif
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="cvd-grid2">
            <div class="cvd-card">
                <div class="cvd-card-head"><h2>{{ __('Checkout') }}</h2></div>
                <div class="cvd-card-body" style="display:grid;gap:16px">
                    <div>
                        <span class="cvd-label">{{ __('Who pays the fees') }}</span>
                        <label class="cvd-check"><input type="radio" name="fees_paid_by" value="merchant" @checked(old('fees_paid_by', $settings->checkout('fees_paid_by')) === 'merchant')> {{ __('I do (customer pays the order total)') }}</label>
                        <label class="cvd-check" style="margin-top:4px"><input type="radio" name="fees_paid_by" value="customer" @checked(old('fees_paid_by', $settings->checkout('fees_paid_by')) === 'customer')> {{ __('The customer (fees are added to the amount)') }}</label>
                    </div>
                    <div class="cvd-grid2" style="gap:12px">
                        <div>
                            <label class="cvd-label" for="currency">{{ __('Shop currency') }}</label>
                            <input class="cvd-input" id="currency" name="currency" maxlength="3" value="{{ old('currency', $settings->checkout('currency')) }}">
                        </div>
                        <div>
                            <label class="cvd-label" for="expires_in">{{ __('Time to pay (minutes)') }}</label>
                            <input class="cvd-input" id="expires_in" name="expires_in" type="number" min="15" max="10080" value="{{ old('expires_in', $settings->checkout('expires_in')) }}">
                        </div>
                    </div>
                    <div>
                        <label class="cvd-label" for="tolerance">{{ __('Accept underpayment up to (%)') }}</label>
                        <input class="cvd-input" id="tolerance" name="tolerance" type="number" step="0.1" min="0" max="10" value="{{ old('tolerance', $settings->checkout('tolerance')) }}" style="max-width:140px">
                        <div class="cvd-help">{{ __('Exchanges sometimes deduct a small withdrawal fee. 0.5% is a good default.') }}</div>
                    </div>
                </div>
            </div>
            <div class="cvd-card">
                <div class="cvd-card-head"><h2>{{ __('Emails & webhooks') }}</h2></div>
                <div class="cvd-card-body" style="display:grid;gap:16px">
                    <label class="cvd-check"><input type="checkbox" name="mail_customer" value="1" @checked(old('mail_customer', $settings->mail('customer')))> {{ __('Email the customer when their payment is confirmed') }}</label>
                    <div>
                        <label class="cvd-label" for="mail_admin">{{ __('Send me a copy at') }}</label>
                        <input class="cvd-input" id="mail_admin" name="mail_admin" type="email" value="{{ old('mail_admin', $settings->mail('admin')) }}" placeholder="you@example.com">
                    </div>
                    <div>
                        <span class="cvd-label">{{ __('Webhook URL') }}</span>
                        <div class="cv-copy-row"><span class="cv-mono">{{ $webhookUrl }}</span></div>
                        <div class="cvd-help">{{ __('Sent with every payment automatically; nothing to set up. Must be reachable from the internet in production.') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div style="position:sticky;bottom:0;background:linear-gradient(transparent,#f1f5f9 30%);padding:16px 0 4px;display:flex;justify-content:flex-end">
            <button class="cv-btn cv-btn-primary" style="padding:10px 22px">{{ __('Save settings') }}</button>
        </div>
    </form>

    <script>
        (function () {
            var all = document.querySelector('[data-cv-all]');
            function sync() { document.querySelectorAll('[data-cv-coin]').forEach(function (c) { c.disabled = all.checked; if (all.checked) c.checked = true; }); }
            if (all) { all.addEventListener('change', sync); sync(); }
        })();
    </script>
</x-coinvoy::dashboard.layout>
