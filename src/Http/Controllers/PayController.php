<?php

namespace Coinvoy\Laravel\Http\Controllers;

use Coinvoy\Laravel\Coinvoy;
use Coinvoy\Laravel\Models\CoinvoyPayment;
use Coinvoy\Laravel\Support\Amount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/** The customer's payment page on your own domain: /coinvoy/pay/{pay_…}. */
class PayController extends Controller
{
    public function show(CoinvoyPayment $payment, Coinvoy $coinvoy): View
    {
        $payment = $coinvoy->refreshIfStale($payment, 10);

        return view('coinvoy::pay', ['payment' => $payment]);
    }

    /** Polled by the page every few seconds. */
    public function status(Request $request, CoinvoyPayment $payment, Coinvoy $coinvoy): JsonResponse
    {
        $payment = $request->boolean('check')
            ? $coinvoy->refresh($payment, check: true)
            : $coinvoy->refreshIfStale($payment, 10);

        return response()->json([
            'status' => $payment->status,
            'label' => $payment->statusLabel(),
            'received' => Amount::short($payment->seen(), $payment->displayDecimals() + 2),
            'remaining' => Amount::short($payment->remaining(), $payment->displayDecimals() + 2),
            'transactions' => count($payment->transactions()),
            'settled' => (bool) $payment->settled_at,
            'fingerprint' => md5($payment->status.'|'.$payment->seen().'|'.count($payment->transactions()).'|'.$payment->settled_at),
        ]);
    }
}
