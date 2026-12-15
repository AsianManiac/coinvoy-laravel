<x-coinvoy::dashboard.layout :title="__('Webhooks')">
    <div class="cvd-head">
        <div>
            <h1>{{ __('Webhooks') }}</h1>
            <div class="cv-muted">{{ __('Signed notifications from the gateway. Each one is checked against the gateway\'s Ed25519 public key before anything changes.') }}</div>
        </div>
    </div>

    <div class="cvd-card">
        <div class="cvd-scroll">
            <table class="cvd-table">
                <thead><tr><th>{{ __('Event') }}</th><th>{{ __('Payment') }}</th><th>{{ __('Signature') }}</th><th>{{ __('Result') }}</th><th>{{ __('Received') }}</th></tr></thead>
                <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td><span class="cv-mono cv-small">{{ $event->type }}</span><div class="cv-muted cv-small cv-mono">{{ $event->event_id }}</div></td>
                        <td class="cv-mono cv-small">
                            @if ($event->payment)<a href="{{ route('coinvoy.dashboard.payment', $event->payment) }}">{{ $event->payment->order_id ?? $event->payment_id }}</a>@else{{ $event->payment_id ?? '—' }}@endif
                        </td>
                        <td><span class="cv-badge {{ $event->verified ? 'cv-badge-paid' : 'cv-badge-expired' }}" @style(['color: var(--cv-bad)' => ! $event->verified])>{{ $event->verified ? __('Valid') : __('Rejected') }}</span></td>
                        <td class="cv-small" @style(['color: var(--cv-bad)' => str_starts_with((string) $event->result, 'failed') || str_starts_with((string) $event->result, 'refused')])>{{ $event->result }}</td>
                        <td class="cv-muted" style="white-space:nowrap" title="{{ $event->created_at }}">{{ $event->created_at->diffForHumans(short: true) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="cvd-empty">{{ __('No webhooks received yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($events->hasPages())
            <div class="cvd-pages">{{ $events->links() }}</div>
        @endif
    </div>
</x-coinvoy::dashboard.layout>
