<x-coinvoy::dashboard.layout :title="__('Overview')">
    <div class="cvd-head">
        <div>
            <h1>{{ __('Crypto payments') }}</h1>
            <div class="cv-muted">{{ __('Customers pay into a one-time address; the money is forwarded to your wallets automatically.') }}</div>
        </div>
        <a class="cv-btn cv-btn-primary" href="{{ route('coinvoy.dashboard.payments') }}#new">{{ __('New payment link') }}</a>
    </div>

    @if (! $connection['ok'])
        <div class="cv-note cv-note-bad cvd-flash"><strong>{{ __('Cannot reach the gateway.') }}</strong> {{ $connection['message'] }} — {{ __('check COINVOY_API_URL in .env.') }}</div>
    @elseif (! $walletsSet)
        <div class="cv-note cv-note-warn cvd-flash"><strong>{{ __('Add your payout wallet to start accepting payments.') }}</strong> <a href="{{ route('coinvoy.dashboard.settings') }}">{{ __('Open settings') }} &rarr;</a></div>
    @endif
    @if ($webhookIssues)
        <div class="cv-note cv-note-warn cvd-flash">{{ trans_choice(':count webhook in the last 24 hours could not be verified or handled.|:count webhooks in the last 24 hours could not be verified or handled.', $webhookIssues) }} <a href="{{ route('coinvoy.dashboard.webhooks') }}">{{ __('See webhooks') }} &rarr;</a></div>
    @endif

    <div class="cvd-stats">
        <div class="cvd-stat">
            <div class="cvd-stat-label">{{ __('Paid · 30 days') }}</div>
            <div class="cvd-stat-value">{{ number_format($stats['paid30']) }}</div>
        </div>
        <div class="cvd-stat">
            <div class="cvd-stat-label">{{ __('Volume · 30 days') }}</div>
            <div class="cvd-stat-value">
                @forelse ($stats['volume30'] as $cur => $sum)
                    <div>{{ number_format($sum, 2) }} <span class="cv-muted" style="font-size:14px">{{ $cur }}</span></div>
                @empty
                    0
                @endforelse
            </div>
        </div>
        <div class="cvd-stat">
            <div class="cvd-stat-label">{{ __('Waiting for payment') }}</div>
            <div class="cvd-stat-value">{{ number_format($stats['open']) }}</div>
        </div>
        <div class="cvd-stat">
            <div class="cvd-stat-label">{{ __('Need attention') }}</div>
            <div class="cvd-stat-value" @style(['color: var(--cv-warn)' => $stats['attention'] > 0])>{{ number_format($stats['attention']) }}</div>
            <div class="cv-muted cv-small">{{ __('partly paid or late') }}</div>
        </div>
    </div>

    <div class="cvd-card">
        <div class="cvd-card-head">
            <h2>{{ __('Recent payments') }}</h2>
            <a href="{{ route('coinvoy.dashboard.payments') }}" class="cv-small">{{ __('All payments') }} &rarr;</a>
        </div>
        @include('coinvoy::dashboard.partials.table', ['payments' => $recent])
    </div>

    <div class="cvd-grid2">
        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Connection') }}</h2>
                <span class="cv-badge {{ $connection['ok'] ? 'cv-badge-paid' : 'cv-badge-expired' }}">{{ $connection['ok'] ? __('Connected') : __('Offline') }}</span></div>
            <div class="cvd-card-body">
                <dl class="cvd-kv">
                    <dt>{{ __('Gateway') }}</dt><dd class="cv-mono">{{ app(\Coinvoy\Laravel\Client::class)->baseUrl() }}</dd>
                    <dt>{{ __('Mode') }}</dt><dd>{{ config('coinvoy.api_key') ? __('API key') : __('Keyless') }}</dd>
                    <dt>{{ __('Webhook URL') }}</dt><dd class="cv-mono cv-small">{{ route('coinvoy.webhook') }}</dd>
                    <dt>{{ __('Status') }}</dt><dd>{{ $connection['message'] }}</dd>
                </dl>
            </div>
        </div>
        <div class="cvd-card">
            <div class="cvd-card-head"><h2>{{ __('Coins on offer') }}</h2><a href="{{ route('coinvoy.dashboard.settings') }}" class="cv-small">{{ __('Change') }} &rarr;</a></div>
            <div class="cvd-card-body" style="display:flex;flex-wrap:wrap;gap:8px">
                @php $offered = $connection['ok'] ? \Coinvoy\Laravel\Facades\Coinvoy::coins() : collect(); @endphp
                @forelse ($offered as $coin)
                    <span class="cvd-chip"><img src="{{ $coin['logo'] }}" alt="">{{ $coin['symbol'] }} · {{ $coin['chain_name'] }}</span>
                @empty
                    <span class="cv-muted">{{ __('None yet: add a payout wallet.') }}</span>
                @endforelse
            </div>
        </div>
    </div>
</x-coinvoy::dashboard.layout>
