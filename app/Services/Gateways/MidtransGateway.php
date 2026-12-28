<?php

namespace App\Services\Gateways;

use App\Contracts\PaymentGateway;
use App\Models\Order;

class MidtransGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'midtrans';
    }

    public function createPaymentSession(Order $order): array
    {
        $reference = 'midtrans-'.$order->id;
        $paymentUrl = 'https://app.sandbox.midtrans.com/snap/v2/vtweb/mocked-token-for-order-'.$order->id;

        return [
            'reference' => $reference,
            'paymentUrl' => $paymentUrl,
        ];
    }

    public function verifyWebhookSignature(
        string $orderId,
        string $statusCode,
        string|int|null $grossAmount,
        ?string $signatureKey
    ): bool {
        $serverKey = config('services.midtrans.server_key');
        if (! $serverKey || ! $signatureKey || $grossAmount === null || $statusCode === '') {
            return false;
        }

        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expectedSignature, $signatureKey);
    }
}
