{{--
    The payment box: amount, verified deposit address, QR, live status.

    <x-coinvoy::payment :payment="$order->latestCoinvoyPayment" />

    Drop it into your own order page, or link customers to $payment->url() (the stand-alone page).
    Set :poll="false" to stop the automatic status updates.
--}}
@props(['payment', 'poll' => true])
@php
    use Coinvoy\Laravel\Support\Amount;

    $client = app(\Coinvoy\Laravel\Client::class);
    $places = $payment->displayDecimals() + 2;
    $open = $payment->isOpen();
    $partial = $payment->hasPartial();
    $needMore = $open && Amount::cmp($payment->seen(), $payment->amount) < 0;
    $sendAmount = Amount::short($partial ? $payment->remaining() : $payment->amount, 18);
    $step = match (true) { $payment->isPaid() => 3, $payment->status === 'confirming' && ! $needMore => 2, default => 1 };
    $explorer = fn ($tx) => $tx['url'] ?? null;
@endphp

@once
    @include('coinvoy::partials.styles')
@endonce

<div {{ $attributes->class(['cv', 'cv-pay']) }}
     data-cv-payment
     @if ($poll && ($open || ($payment->isPaid() && ! $payment->settled_at)))
         data-cv-status-url="{{ route('coinvoy.pay.status', $payment) }}"
         data-cv-fingerprint="{{ md5($payment->status.'|'.$payment->seen().'|'.count($payment->transactions()).'|'.$payment->settled_at) }}"
     @endif>
    <div class="cv-pay-head">
        @if ($payment->logo())<img src="{{ $payment->logo() }}" alt="">@endif
        <div style="flex:1;min-width:0">
            <div class="cv-strong">{{ __('Pay with :symbol', ['symbol' => $payment->symbol]) }}</div>
            <div class="cv-muted cv-small">{{ __('on :network', ['network' => $payment->chainName()]) }}@if ($payment->order_id) · {{ __('Order :order', ['order' => $payment->order_id]) }}@endif</div>
        </div>
        <x-coinvoy::status :payment="$payment" />
    </div>

    <div class="cv-pay-body">
        <div class="cv-steps" aria-hidden="true">
            @foreach ([1, 2, 3] as $s)
                <span class="cv-step {{ $step > $s || $step === 3 ? 'done' : ($step === $s ? 'on' : '') }}"></span>
            @endforeach
        </div>

        @if ($payment->isPaid())
            <div class="cv-done">
                <div class="cv-done-icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></div>
                <div class="cv-strong" style="font-size:18px">{{ __('Payment received') }}</div>
                <div class="cv-muted">{{ Amount::short($payment->amount_received, $places) }} {{ $payment->symbol }} · {{ $payment->paid_at?->format('M j, Y H:i') }}</div>
                @if ($payment->settled_at)
                    <div class="cv-muted cv-small" style="margin-top:4px">{{ __('Forwarded to the merchant.') }}</div>
                @endif
            </div>
        @elseif ($open)
            <div class="cv-field">
                <span class="cv-field-label">{{ $partial ? __('Still to send') : __('Send exactly') }}</span>
                <div class="cv-amount">
                    <span>{{ $sendAmount }} {{ $payment->symbol }}</span>
                    <button type="button" class="cv-btn cv-btn-sm" data-cv-copy="{{ $sendAmount }}">{{ __('Copy') }}</button>
                </div>
                @if ($payment->fiat_amount && ! $partial)
                    <span class="cv-muted cv-small">≈ {{ number_format((float) $payment->fiat_amount, 2) }} {{ $payment->fiat_currency }}</span>
                @endif
            </div>

            @if ($partial)
                <div class="cv-note cv-note-warn">
                    {{ __('We have seen :seen of :total :symbol. Send the rest to the same address to complete your payment.', ['seen' => Amount::short($payment->seen(), $places), 'total' => Amount::short($payment->amount, $places), 'symbol' => $payment->symbol]) }}
                    <div class="cv-progress" style="margin-top:8px"><span style="width: {{ $payment->progress() }}%"></span></div>
                </div>
            @elseif ($payment->status === 'confirming')
                <div class="cv-note cv-note-ok">{{ __('Payment seen. Waiting for network confirmations, this usually takes a minute or two. You can close this page.') }}</div>
            @endif

            @if ($needMore)
                <div class="cv-grid">
                    <div class="cv-qr">
                        <div class="cv-tabs" role="tablist">
                            <button type="button" class="cv-tab" role="tab" aria-selected="true" data-cv-tab="wallet">{{ __('Wallet app') }}</button>
                            <button type="button" class="cv-tab" role="tab" aria-selected="false" data-cv-tab="address">{{ __('Address') }}</button>
                        </div>
                        <img data-cv-pane="wallet" src="{{ $client->qrUrl($payment->walletUri($partial ? $payment->remaining() : null)) }}" alt="{{ __('QR code with the amount and address') }}">
                        <img data-cv-pane="address" hidden src="{{ $client->qrUrl($payment->address) }}" alt="{{ __('QR code with the address only') }}">
                    </div>
                    <div style="display:grid;gap:12px;min-width:0">
                        <div class="cv-field">
                            <span class="cv-field-label">{{ __('To this :symbol address', ['symbol' => $payment->symbol]) }}</span>
                            <div class="cv-copy-row">
                                <span class="cv-mono">{{ $payment->address }}</span>
                                <button type="button" class="cv-btn cv-btn-sm" data-cv-copy="{{ $payment->address }}">{{ __('Copy') }}</button>
                            </div>
                        </div>
                        <div class="cv-note cv-note-warn cv-small">
                            <strong>{{ __('Send only :symbol on :network.', ['symbol' => $payment->symbol, 'network' => $payment->chainName()]) }}</strong>
                            {{ __('Other coins or networks may be lost.') }}
                            @if (! empty($payment->data['asset']['contract']))
                                <div class="cv-mono" style="margin-top:4px;opacity:.8">{{ __('Token contract') }}: {{ $payment->data['asset']['contract'] }}</div>
                            @endif
                        </div>
                        @if ($payment->expires_at)
                            <div class="cv-row cv-small">
                                <span class="cv-muted">{{ __('Time left') }}</span>
                                <span class="cv-strong" data-cv-countdown="{{ $payment->expires_at->getTimestamp() }}">{{ $payment->expires_at->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</span>
                            </div>
                        @endif
                        @if ($poll)
                            <button type="button" class="cv-btn" data-cv-check>{{ __('I have sent it') }}</button>
                        @endif
                    </div>
                </div>
            @endif
        @else
            <div class="cv-note {{ $payment->status === 'partially_paid' ? 'cv-note-warn' : '' }}">
                @if ($payment->status === 'partially_paid')
                    {{ __('This payment closed with :seen of :total :symbol received. Please contact the shop to complete your order.', ['seen' => Amount::short($payment->seen(), $places), 'total' => Amount::short($payment->amount, $places), 'symbol' => $payment->symbol]) }}
                @else
                    {{ __('This payment request has expired. Do not send funds to this address; start a new payment instead.') }}
                @endif
            </div>
        @endif

        @if ($payment->transactions())
            <div>
                <div class="cv-field-label" style="margin-bottom:4px">{{ __('Transactions') }}</div>
                @foreach ($payment->transactions() as $tx)
                    <div class="cv-tx">
                        <span class="cv-mono cv-muted">
                            @if ($explorer($tx))<a href="{{ $explorer($tx) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($tx['txid'], 18) }}</a>@else{{ \Illuminate\Support\Str::limit($tx['txid'], 18) }}@endif
                        </span>
                        <span class="cv-strong">{{ Amount::short($tx['amount'], $places) }} {{ $payment->symbol }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

@once
<script>
(function () {
    function copy(btn) {
        var text = btn.getAttribute('data-cv-copy'), label = btn.textContent;
        var done = function () { btn.textContent = @json(__('Copied')); setTimeout(function () { btn.textContent = label; }, 1500); };
        if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done); return; }
        var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done();
    }
    document.addEventListener('click', function (e) {
        var c = e.target.closest('[data-cv-copy]'); if (c) { copy(c); return; }
        var tab = e.target.closest('[data-cv-tab]');
        if (tab) {
            var box = tab.closest('.cv-qr');
            box.querySelectorAll('[data-cv-tab]').forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
            box.querySelectorAll('[data-cv-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-cv-pane') !== tab.getAttribute('data-cv-tab'); });
            return;
        }
        var check = e.target.closest('[data-cv-check]');
        if (check) { poll(check.closest('[data-cv-payment]'), true, check); }
    });

    function poll(box, manual, btn) {
        var url = box && box.getAttribute('data-cv-status-url'); if (!url) return;
        if (btn) { btn.disabled = true; btn.textContent = @json(__('Checking…')); }
        fetch(url + (manual ? '?check=1' : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (s) {
                if (s && s.fingerprint !== box.getAttribute('data-cv-fingerprint')) { location.reload(); return; }
                if (btn) { btn.textContent = @json(__('Not seen yet, we keep checking')); setTimeout(function () { btn.disabled = false; btn.textContent = @json(__('I have sent it')); }, 20000); }
            })
            .catch(function () { if (btn) { btn.disabled = false; btn.textContent = @json(__('I have sent it')); } });
    }
    document.querySelectorAll('[data-cv-status-url]').forEach(function (box) {
        setInterval(function () { if (!document.hidden) poll(box, false); }, 8000);
    });

    function tick() {
        document.querySelectorAll('[data-cv-countdown]').forEach(function (el) {
            var left = Math.max(0, parseInt(el.getAttribute('data-cv-countdown'), 10) - Math.floor(Date.now() / 1000));
            var h = Math.floor(left / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
            el.textContent = (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
            if (left === 0 && !el.dataset.cvDone) { el.dataset.cvDone = 1; setTimeout(function () { location.reload(); }, 3000); }
        });
    }
    tick(); setInterval(tick, 1000);
})();
</script>
@endonce
