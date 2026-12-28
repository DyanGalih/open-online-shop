<?php

namespace App\Contracts;

use App\Models\Order;

interface PaymentGateway
{
    public function name(): string;

    /**
     * Create a payment session for the given order.
     *
     * @return array{reference: string, paymentUrl: string}
     */
    public function createPaymentSession(Order $order): array;

    /**
     * Verify webhook authenticity according to the provider specification.
     */
    public function verifyWebhookSignature(
        string $orderId,
        string $statusCode,
        string|int|null $grossAmount,
        ?string $signatureKey
    ): bool;
}
