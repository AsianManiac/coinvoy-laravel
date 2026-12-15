{{--
    Coin picker for your checkout form.

    <x-coinvoy::coin-picker :amount="$cart->total" currency="USD" />
    <x-coinvoy::coin-picker name="asset" :selected="old('asset')" />

    Posts the chosen coin id (e.g. "usdt_polygon") as "coinvoy_asset" (or your :name).
    Then: Coinvoy::create($order, $request->input('coinvoy_asset')).
--}}
@props([
    'name' => 'coinvoy_asset',
    'amount' => null,
    'currency' => null,
    'selected' => null,
    'coins' => null,
    'required' => true,
])
@php
    $error = null;
    try {
        $coins ??= \Coinvoy\Laravel\Facades\Coinvoy::coins($amount, $currency);
    } catch (\Coinvoy\Laravel\Exceptions\CoinvoyException $e) {
        report($e);
        $coins = collect();
        $error = $e->customerMessage();
    }
    $selected = old($name, $selected) ?? $coins->first()['id'] ?? null;
    $uid = 'cv'.substr(md5($name.microtime()), 0, 6);
@endphp

@once
    @include('coinvoy::partials.styles')
@endonce

<div {{ $attributes->class(['cv', 'cv-picker']) }} id="{{ $uid }}">
    @if ($coins->isEmpty())
        <div class="cv-note cv-note-warn">{{ $error ?? __('Crypto payments are not available right now.') }}</div>
    @else
        @if ($coins->count() > 8)
            <input type="search" class="cv-picker-search" placeholder="{{ __('Search coin or network') }}" aria-label="{{ __('Search coin or network') }}" data-cv-filter>
        @endif
        <div class="cv-coins" role="radiogroup" aria-label="{{ __('Pay with') }}">
            @foreach ($coins as $coin)
                <label class="cv-coin" data-cv-search="{{ strtolower($coin['symbol'].' '.$coin['name'].' '.$coin['chain_name']) }}">
                    <input type="radio" name="{{ $name }}" value="{{ $coin['id'] }}" @checked($selected === $coin['id']) @required($required)>
                    <img src="{{ $coin['logo'] }}" alt="" loading="lazy" onerror="this.style.visibility='hidden'">
                    <span class="cv-coin-body">
                        <span class="cv-coin-name">{{ $coin['symbol'] }}</span>
                        <span class="cv-coin-net" title="{{ $coin['chain_name'] }}">{{ $coin['chain_name'] }}</span>
                    </span>
                    @if (! empty($coin['estimate']))
                        <span class="cv-coin-est">≈ {{ $coin['estimate'] }}</span>
                    @endif
                    <span class="cv-coin-check" aria-hidden="true"></span>
                </label>
            @endforeach
        </div>
        @if ($amount !== null)
            <p class="cv-muted cv-small" style="margin:0">{{ __('Amounts are estimates. The exact amount is fixed when you place the order.') }}</p>
        @endif
    @endif
    @if (isset($errors) && $errors->has($name))
        <p class="cv-error" style="margin:0">{{ $errors->first($name) }}</p>
    @endif
</div>

@once
<script>
document.addEventListener('input', function (e) {
    if (!e.target.matches('[data-cv-filter]')) return;
    var q = e.target.value.trim().toLowerCase();
    e.target.closest('.cv-picker').querySelectorAll('[data-cv-search]').forEach(function (el) {
        el.style.display = !q || el.dataset.cvSearch.indexOf(q) !== -1 ? '' : 'none';
    });
});
</script>
@endonce
