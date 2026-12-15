<x-coinvoy::dashboard.layout :title="__('Payments')">
    <div class="cvd-head">
        <div>
            <h1>{{ __('Payments') }}</h1>
            <div class="cv-muted">{{ __('Every crypto payment created from this site.') }}</div>
        </div>
        <form method="get" style="display:flex;gap:8px;flex-wrap:wrap">
            <input class="cvd-input" style="width:260px" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Order, payment id or address') }}">
            <select class="cvd-input" style="width:auto" name="status" onchange="this.form.submit()">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (\Coinvoy\Laravel\Models\CoinvoyPayment::LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ __($label) }}</option>
                @endforeach
            </select>
            <button class="cv-btn">{{ __('Search') }}</button>
        </form>
    </div>

    <div class="cvd-card">
        @include('coinvoy::dashboard.partials.table', ['payments' => $payments])
        @if ($payments->hasPages())
            <div class="cvd-pages">{{ $payments->links() }}</div>
        @endif
    </div>

    <div class="cvd-card" id="new">
        <div class="cvd-card-head"><h2>{{ __('New payment link') }}</h2></div>
        <form method="post" action="{{ route('coinvoy.dashboard.link') }}" class="cvd-card-body">
            @csrf
            <p class="cv-muted" style="margin-top:0">{{ __('For invoices, phone orders or a quick test: creates a payment and gives you a link to send to the customer.') }}</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;align-items:end">
                <div>
                    <label class="cvd-label" for="cv-amount">{{ __('Amount') }}</label>
                    <input class="cvd-input" id="cv-amount" name="amount" inputmode="decimal" value="{{ old('amount', '25.00') }}" required>
                </div>
                <div>
                    <label class="cvd-label" for="cv-currency">{{ __('Currency') }}</label>
                    <input class="cvd-input" id="cv-currency" name="currency" value="{{ old('currency', \Coinvoy\Laravel\Facades\Coinvoy::settings()->checkout('currency')) }}" maxlength="10" required>
                    <div class="cvd-help">{{ __('USD, EUR… or the coin symbol') }}</div>
                </div>
                <div>
                    <label class="cvd-label" for="cv-order">{{ __('Reference') }}</label>
                    <input class="cvd-input" id="cv-order" name="order_id" value="{{ old('order_id') }}" placeholder="{{ __('optional') }}">
                </div>
            </div>
            <div style="margin-top:16px">
                <span class="cvd-label">{{ __('Coin') }}</span>
                <x-coinvoy::coin-picker name="asset" />
            </div>
            <div style="margin-top:16px"><button class="cv-btn cv-btn-primary">{{ __('Create link') }}</button></div>
        </form>
    </div>
</x-coinvoy::dashboard.layout>
