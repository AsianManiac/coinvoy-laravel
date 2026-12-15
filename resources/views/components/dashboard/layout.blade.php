@props(['title' => null])
@php
    $brand = config('coinvoy.brand');
    $nav = [
        'coinvoy.dashboard' => __('Overview'),
        'coinvoy.dashboard.payments' => __('Payments'),
        'coinvoy.dashboard.settings' => __('Wallets & settings'),
        'coinvoy.dashboard.webhooks' => __('Webhooks'),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}{{ $brand }} · {{ config('app.name') }}</title>
    @include('coinvoy::partials.styles')
    <style>
        body{margin:0;background:#f1f5f9;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;color:#0f172a}
        a{color:var(--cv-accent)}
        .cvd-top{background:#0f172a;color:#e2e8f0}
        .cvd-top-in{max-width:1180px;margin:0 auto;padding:0 20px;display:flex;align-items:center;gap:24px;height:56px}
        .cvd-brand{display:flex;align-items:center;gap:10px;font-weight:700;color:#fff;text-decoration:none;white-space:nowrap}
        .cvd-mark{width:28px;height:28px;border-radius:8px;background:#2550eb;display:grid;place-items:center;font-size:13px}
        .cvd-nav{display:flex;gap:4px;overflow-x:auto}
        .cvd-nav a{color:#94a3b8;text-decoration:none;padding:6px 12px;border-radius:6px;font-size:14px;font-weight:500;white-space:nowrap}
        .cvd-nav a:hover{color:#fff;background:rgba(255,255,255,.06)}
        .cvd-nav a.on{color:#fff;background:rgba(255,255,255,.1)}
        .cvd-app{margin-left:auto;color:#94a3b8;font-size:13px;text-decoration:none;white-space:nowrap}
        .cvd-main{max-width:1180px;margin:0 auto;padding:24px 20px 60px}
        .cvd-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:20px;flex-wrap:wrap}
        .cvd-head h1{font-size:22px;margin:0;letter-spacing:-.01em}
        .cvd-card{background:#fff;border:1px solid var(--cv-line);border-radius:12px;margin-bottom:20px}
        .cvd-card-head{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 18px;border-bottom:1px solid var(--cv-line)}
        .cvd-card-head h2{font-size:15px;margin:0}
        .cvd-card-body{padding:18px}
        .cvd-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:20px}
        @media (max-width:900px){.cvd-stats{grid-template-columns:repeat(2,1fr)}}
        .cvd-stat{background:#fff;border:1px solid var(--cv-line);border-radius:12px;padding:16px 18px}
        .cvd-stat-label{font-size:12px;color:var(--cv-muted);font-weight:600;text-transform:uppercase;letter-spacing:.04em}
        .cvd-stat-value{font-size:24px;font-weight:700;margin-top:6px}
        .cvd-table{width:100%;border-collapse:collapse;font-size:14px}
        .cvd-table th{text-align:left;font-size:12px;color:var(--cv-muted);font-weight:600;text-transform:uppercase;letter-spacing:.04em;padding:10px 18px;background:#f8fafc;border-bottom:1px solid var(--cv-line);white-space:nowrap}
        .cvd-table td{padding:11px 18px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
        .cvd-table tr:last-child td{border-bottom:0}
        .cvd-table tr[data-href]{cursor:pointer}.cvd-table tr[data-href]:hover td{background:#f8fafc}
        .cvd-scroll{overflow-x:auto}
        .cvd-coin{display:flex;align-items:center;gap:8px;white-space:nowrap}.cvd-coin img{width:22px;height:22px;border-radius:50%}
        .cvd-label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
        .cvd-input{width:100%;border:1px solid #cbd5e1;border-radius:8px;padding:8px 11px;font:inherit;background:#fff;color:inherit}
        .cvd-input:focus{outline:2px solid var(--cv-accent-soft);border-color:var(--cv-accent)}
        textarea.cvd-input{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;min-height:44px}
        .cvd-help{font-size:12px;color:var(--cv-muted);margin-top:5px}
        .cvd-grid2{display:grid;grid-template-columns:1fr 1fr;gap:18px}
        @media (max-width:800px){.cvd-grid2{grid-template-columns:1fr}}
        .cvd-kv{display:grid;grid-template-columns:170px 1fr;gap:10px 16px;font-size:14px}
        .cvd-kv dt{color:var(--cv-muted)}.cvd-kv dd{margin:0;min-width:0}
        .cvd-flash{margin-bottom:16px}
        .cvd-check{display:flex;align-items:center;gap:8px;font-size:14px}
        .cvd-chip{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:3px 10px 3px 4px;font-size:12px;font-weight:600;background:#f1f5f9;white-space:nowrap}.cvd-chip img{width:18px;height:18px;border-radius:50%}
        .cvd-empty{padding:40px 18px;text-align:center;color:var(--cv-muted)}
        .cvd-pages{padding:12px 18px;display:flex;gap:8px;justify-content:flex-end}
        .cvd-pages nav{font-size:13px}
        .cvd-pages svg{width:16px;height:16px}
    </style>
</head>
<body>
<header class="cvd-top">
    <div class="cvd-top-in">
        <a class="cvd-brand" href="{{ route('coinvoy.dashboard') }}"><span class="cvd-mark">{{ mb_substr($brand, 0, 1) }}</span>{{ $brand }}</a>
        <nav class="cvd-nav">
            @foreach ($nav as $route => $label)
                <a href="{{ route($route) }}" @class(['on' => request()->routeIs($route) || ($route !== 'coinvoy.dashboard' && request()->routeIs($route.'*'))])>{{ $label }}</a>
            @endforeach
        </nav>
        <a class="cvd-app" href="{{ url('/') }}">{{ config('app.name') }} &rarr;</a>
    </div>
</header>
<main class="cvd-main cv">
    @if (session('coinvoy_status'))
        <div class="cv-note cv-note-ok cvd-flash">{{ session('coinvoy_status') }}</div>
    @endif
    @if ($errors->any())
        <div class="cv-note cv-note-bad cvd-flash">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif
    {{ $slot }}
</main>
<script>
document.addEventListener('click', function (e) {
    var row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a,button,input,form')) location.href = row.dataset.href;
});
</script>
</body>
</html>
