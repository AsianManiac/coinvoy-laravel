<x-mail::message>
@if ($forAdmin)
# {{ __('New crypto payment') }}

{{ __('Order :order was paid in full.', ['order' => $payment->order_id ?? $payment->public_id]) }}
@else
# {{ __('Thank you, we received your payment') }}

{{ __('Your payment for order :order is confirmed on the blockchain.', ['order' => $payment->order_id ?? $payment->public_id]) }}
@endif

<x-mail::table>
| | |
|:--|--:|
| {{ __('Amount') }} | **{{ \Coinvoy\Laravel\Support\Amount::short($payment->amount_received, 8) }} {{ $payment->symbol }}** |
| {{ __('Network') }} | {{ $payment->chainName() }} |
@if ($payment->fiat_amount)
| {{ __('Order total') }} | {{ number_format((float) $payment->fiat_amount, 2) }} {{ $payment->fiat_currency }} |
@endif
| {{ __('Paid at') }} | {{ $payment->paid_at?->format('M j, Y H:i') }} UTC |
@foreach ($payment->transactions() as $tx)
| {{ __('Transaction') }} | {{ \Illuminate\Support\Str::limit($tx['txid'], 22) }} |
@endforeach
</x-mail::table>

@if ($forAdmin && \Illuminate\Support\Facades\Route::has('coinvoy.dashboard.payment'))
<x-mail::button :url="route('coinvoy.dashboard.payment', $payment)">
{{ __('View payment') }}
</x-mail::button>

@endif
@if ($forAdmin)
{{ __('The money goes straight to your payout wallet(s) once confirmed; there is nothing to withdraw.') }}
@else
<x-mail::button :url="$payment->url()">
{{ __('View payment') }}
</x-mail::button>
@endif

{{ config('app.name') }}
</x-mail::message>
