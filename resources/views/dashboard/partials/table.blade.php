@php use Coinvoy\Laravel\Support\Amount; @endphp
<div class="cvd-scroll">
    <table class="cvd-table">
        <thead>
        <tr>
            <th>{{ __('Order') }}</th>
            <th>{{ __('Coin') }}</th>
            <th style="text-align:right">{{ __('Amount') }}</th>
            <th style="text-align:right">{{ __('Received') }}</th>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Created') }}</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($payments as $payment)
            <tr data-href="{{ route('coinvoy.dashboard.payment', $payment) }}">
                <td>
                    <a href="{{ route('coinvoy.dashboard.payment', $payment) }}" class="cv-strong" style="text-decoration:none;color:inherit">{{ $payment->order_id ?? '—' }}</a>
                    <div class="cv-mono cv-muted cv-small">{{ $payment->public_id }}</div>
                </td>
                <td>@include('coinvoy::dashboard.partials.coin')</td>
                <td style="text-align:right;white-space:nowrap">
                    <span class="cv-strong">{{ Amount::short($payment->amount, $payment->displayDecimals() + 2) }}</span>
                    @if ($payment->fiat_amount)<div class="cv-muted cv-small">{{ number_format((float) $payment->fiat_amount, 2) }} {{ $payment->fiat_currency }}</div>@endif
                </td>
                <td style="text-align:right;white-space:nowrap">{{ Amount::short($payment->seen(), $payment->displayDecimals() + 2) }}</td>
                <td><x-coinvoy::status :payment="$payment" /></td>
                <td class="cv-muted" style="white-space:nowrap" title="{{ $payment->created_at }}">{{ $payment->created_at->diffForHumans(short: true) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="cvd-empty">{{ __('No payments yet.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
