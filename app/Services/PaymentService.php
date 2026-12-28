<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;

class PaymentService
{
    public function __construct(private PaymentGateway $gateway) {}

    public function createPayment(Order $order): string
    {
        $session = $this->gateway->createPaymentSession($order);

        Payment::create([
            'order_id' => $order->id,
            'provider' => $this->gateway->name(),
            'provider_reference' => $session['reference'],
            'status' => 'pending',
            'amount' => $order->total_amount,
            'currency' => $order->currency ?: 'IDR',
            'payment_url' => $session['paymentUrl'],
            'expires_at' => $order->payment_due_at ?? now()->addHour(),
        ]);

        return $session['paymentUrl'];
    }
}
