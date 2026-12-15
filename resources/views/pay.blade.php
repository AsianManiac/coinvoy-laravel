{{-- Stand-alone payment page: /coinvoy/pay/{id}. Publish the views to put it inside your layout. --}}
@php
    $store = $payment->data['metadata']['store_name'] ?? config('app.name');
    $return = $payment->data['metadata']['return_url'] ?? null;
    $return = $return && preg_match('#^https?://#i', $return) ? $return : url('/');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $payment->isPaid() ? __('Payment received') : __('Pay :amount :symbol', ['amount' => \Coinvoy\Laravel\Support\Amount::short($payment->amount, 8), 'symbol' => $payment->symbol]) }} · {{ $store }}</title>
    <style>
        body{margin:0;background:#f1f5f9;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased}
        .cv-page{max-width:600px;margin:0 auto;padding:32px 16px 48px}
        .cv-page-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;color:#0f172a}
        .cv-page-top a{color:#475569;text-decoration:none;font-size:14px}
        .cv-page-top a:hover{color:#0f172a}
        .cv-page .cv-pay{box-shadow:0 1px 3px rgba(15,23,42,.06),0 8px 24px rgba(15,23,42,.06);margin:0 auto}
        .cv-page-foot{text-align:center;color:#94a3b8;font-size:12px;margin-top:20px}
    </style>
</head>
<body>
<main class="cv-page">
    <div class="cv-page-top">
        <strong>{{ $store }}</strong>
        <a href="{{ $return }}">{{ $payment->isPaid() ? __('Back to the store') : __('Cancel') }} &rarr;</a>
    </div>

    <x-coinvoy::payment :payment="$payment" />

    @if ($payment->isPaid())
        <p style="text-align:center;margin-top:20px"><a href="{{ $return }}" class="cv-btn cv-btn-primary" style="display:inline-flex;background:#2550eb;color:#fff;border-radius:8px;padding:10px 18px;text-decoration:none;font-weight:600">{{ __('Return to :store', ['store' => $store]) }}</a></p>
    @endif

    <p class="cv-page-foot">{{ __('Non-custodial payment via :brand. Funds go straight to the merchant\'s wallet.', ['brand' => config('coinvoy.brand')]) }}</p>
</main>
</body>
</html>
