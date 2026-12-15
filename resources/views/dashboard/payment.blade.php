@php
    use Coinvoy\Laravel\Support\Amount;
    $places = $payment->displayDecimals() + 2;
    $d = $payment->data;
    $terms = $d['terms'] ?? [];
@endphp
<x-coinvoy::dashboard.layout :title="$payment->order_id ?? $payment->public_id">
    <div class="cvd-head">
        <div>
            <div class="cv-muted cv-small"><a href="{{ route('coinvoy.dashboard.payments') }}">{{ __('Payments') }}</a> /</div>
            <h1 style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">{{ $payment->order_id ? __('Order :order', ['order' => $payment->order_id]) : $payment->public_id }} <x-coinvoy::status :payment="$payment" /></h1>
        </div>
        <div style="display:flex;gap:8px">
            <a class="cv-btn" href="{{ $payment->url() }}" target="_blank" rel="noopener">{{ __('Customer page') }} &nearr;</a>
            <form method="post" action="{{ route('coinvoy.dashboard.refresh', $payment) }}">@csrf<button class="cv-btn cv-btn-primary">{{ __('Check now') }}</button></form>
        </div>
    </div>

    <div class="cvd-grid2">
        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Payment') }}</h2></div>
            <div class="cvd-card-body">
                <dl class="cvd-kv">
                    <dt>{{ __('Coin') }}</dt><dd>@include('coinvoy::dashboard.partials.coin')</dd>
                    <dt>{{ __('Amount due') }}</dt><dd class="cv-strong">{{ Amount::short($payment->amount, $places) }} {{ $payment->symbol }}
                        @if ($payment->fiat_amount)<span class="cv-muted" style="font-weight:400">· {{ number_format((float) $payment->fiat_amount, 2) }} {{ $payment->fiat_currency }}</span>@endif</dd>
                    <dt>{{ __('Received') }}</dt><dd>{{ Amount::short($payment->amount_received, $places) }} {{ $payment->symbol }}
                        @if (Amount::cmp($payment->amount_pending, '0') > 0)<span class="cv-muted">+ {{ Amount::short($payment->amount_pending, $places) }} {{ __('confirming') }}</span>@endif
                        <div class="cv-progress" style="margin-top:6px;max-width:260px"><span style="width: {{ $payment->progress() }}%"></span></div></dd>
                    <dt>{{ __('Forwarded') }}</dt><dd>{{ Amount::short($d['amount_forwarded'] ?? '0', $places) }} {{ $payment->symbol }}</dd>
                    <dt>{{ __('Deposit address') }}</dt><dd class="cv-mono">{{ $payment->address }} <span class="cv-badge cv-badge-paid" title="{{ __('Recomputed on this server from the payout terms') }}">{{ __('Verified') }}</span></dd>
                    <dt>{{ __('Payment id') }}</dt><dd class="cv-mono">{{ $payment->public_id }}</dd>
                    @if ($payment->payable)
                        <dt>{{ __('Linked to') }}</dt><dd>{{ class_basename($payment->payable) }} #{{ $payment->payable->getKey() }}</dd>
                    @endif
                    <dt>{{ __('Created') }}</dt><dd>{{ $payment->created_at->format('M j, Y H:i') }}</dd>
                    <dt>{{ __('Expires') }}</dt><dd>{{ $payment->expires_at?->format('M j, Y H:i') }}</dd>
                    @if ($payment->paid_at)<dt>{{ __('Paid') }}</dt><dd>{{ $payment->paid_at->format('M j, Y H:i') }}</dd>@endif
                    @if ($payment->settled_at)<dt>{{ __('Settled') }}</dt><dd>{{ $payment->settled_at->format('M j, Y H:i') }}</dd>@endif
                    @if ($payment->fulfilled_at)<dt>{{ __('Order marked paid') }}</dt><dd>{{ $payment->fulfilled_at->format('M j, Y H:i') }}</dd>@endif
                    <dt>{{ __('Last checked') }}</dt><dd>{{ $payment->synced_at?->diffForHumans() }}</dd>
                </dl>
            </div>
        </div>

        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Paid out to') }}</h2><span class="cv-muted cv-small">{{ __('fixed in the address; cannot change') }}</span></div>
            <div class="cvd-card-body">
                <table class="cvd-table" style="margin:-18px -18px 0;width:calc(100% + 36px)">
                    <thead><tr><th>{{ __('Wallet') }}</th><th style="text-align:right">{{ __('Share') }}</th></tr></thead>
                    <tbody>
                    @foreach ($terms['payees'] ?? [] as $i => $wallet)
                        <tr><td class="cv-mono cv-small">{{ $wallet }}</td><td style="text-align:right">{{ rtrim(rtrim(number_format(($terms['shares'][$i] ?? 0) / 100, 2), '0'), '.') }}%</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <dl class="cvd-kv" style="margin-top:16px">
                    <dt>{{ __('Platform fee') }}</dt><dd>{{ rtrim(rtrim(number_format(($terms['fee_bps'] ?? 0) / 100, 2), '0'), '.') }}%</dd>
                    <dt>{{ __('Network fee') }}</dt><dd>{{ $d['fees']['network_fee'] ?? '0' }} {{ $payment->symbol }}</dd>
                    <dt>{{ __('Fees paid by') }}</dt><dd>{{ ($d['fees']['paid_by'] ?? 'merchant') === 'customer' ? __('Customer') : __('You') }}</dd>
                    <dt>{{ __('You receive (est.)') }}</dt><dd class="cv-strong">{{ Amount::short($d['fees']['estimated_merchant_amount'] ?? '0', $places) }} {{ $payment->symbol }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="cvd-grid2">
        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Customer transactions') }}</h2></div>
            <table class="cvd-table">
                <tbody>
                @forelse ($payment->transactions() as $tx)
                    <tr>
                        <td class="cv-mono cv-small">@if ($tx['url'] ?? null)<a href="{{ $tx['url'] }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($tx['txid'], 24) }}</a>@else{{ \Illuminate\Support\Str::limit($tx['txid'], 24) }}@endif
                            <div class="cv-muted">{{ __('from') }} {{ \Illuminate\Support\Str::limit($tx['from'] ?? '', 14) }}</div></td>
                        <td style="text-align:right" class="cv-strong">{{ Amount::short($tx['amount'], $places) }} {{ $payment->symbol }}</td>
                    </tr>
                @empty
                    <tr><td class="cvd-empty">{{ __('Nothing received yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Settlements') }}</h2></div>
            <table class="cvd-table">
                <tbody>
                @forelse ($payment->settlements() as $s)
                    <tr>
                        <td class="cv-mono cv-small">@if ($s['url'] ?? null)<a href="{{ $s['url'] }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($s['txid'], 24) }}</a>@else{{ \Illuminate\Support\Str::limit($s['txid'], 24) }}@endif
                            <div class="cv-muted">{{ __('fees') }} {{ Amount::short($s['platform_fee'], $places) }} + {{ Amount::short($s['network_fee'], $places) }}</div></td>
                        <td style="text-align:right"><span class="cv-strong">{{ Amount::short($s['merchant_amount'], $places) }}</span> <span class="cv-muted">{{ __('to you') }}</span></td>
                    </tr>
                @empty
                    <tr><td class="cvd-empty">{{ __('Forwarded automatically once confirmed.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="cvd-card">
        <div class="cvd-card-head"><h2>{{ __('Webhooks for this payment') }}</h2></div>
        <table class="cvd-table">
            <tbody>
            @forelse ($payment->webhookEvents as $event)
                <tr>
                    <td class="cv-mono cv-small">{{ $event->type }}</td>
                    <td>{{ $event->result }}</td>
                    <td class="cv-muted" style="text-align:right;white-space:nowrap">{{ $event->created_at->diffForHumans(short: true) }}</td>
                </tr>
            @empty
                <tr><td class="cvd-empty">{{ __('None received yet. Status is also refreshed when the customer page is open and by "Check now".') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-coinvoy::dashboard.layout>
