<span class="cvd-coin">
    @if ($payment->logo())<img src="{{ $payment->logo() }}" alt="">@endif
    <span><strong>{{ $payment->symbol }}</strong> <span class="cv-muted cv-small">{{ $payment->chainName() }}</span></span>
</span>
