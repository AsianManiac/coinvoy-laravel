<?php

namespace Coinvoy\Laravel\Mail;

use Coinvoy\Laravel\Models\CoinvoyPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "We received your payment" (customer) or "New crypto payment" (shop owner). */
class PaymentReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CoinvoyPayment $payment, public bool $forAdmin = false) {}

    public function envelope(): Envelope
    {
        $order = $this->payment->order_id ? ' #'.$this->payment->order_id : '';

        return new Envelope(subject: $this->forAdmin
            ? __('New crypto payment:order — :amount :symbol', ['order' => $order, 'amount' => $this->payment->amount, 'symbol' => $this->payment->symbol])
            : __('Payment received for your order:order', ['order' => $order]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'coinvoy::mail.payment-received', with: [
            'payment' => $this->payment,
            'forAdmin' => $this->forAdmin,
        ]);
    }
}
