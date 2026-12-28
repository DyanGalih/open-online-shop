<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Mail\OrderStatusUpdate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class OrderManagementService
{
    /**
     * Allowed fulfillment state transitions.
     *
     * @var array<string, list<string>>
     */
    private const array ALLOWED_FULFILLMENT_TRANSITIONS = [
        'unfulfilled' => ['packed', 'shipped', 'cancelled'],
        'packed' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered' => ['returned'],
        'returned' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private InvoiceService $invoiceService,
        private PaymentGateway $paymentGateway,
    ) {}

    public function markAsPaid(Order $order): void
    {
        if ($order->status === 'paid' && $order->payment_status === 'paid') {
            return;
        }

        $order->update([
            'status' => 'paid',
            'payment_status' => 'paid',
        ]);
        $this->invoiceService->generateAndSend($order);
    }

    public function markAsFailed(Order $order): void
    {
        $order->update([
            'status' => 'failed',
            'payment_status' => 'failed',
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function markAsPacked(Order $order): void
    {
        $this->assertFulfillmentTransitionAllowed($order, 'packed');

        $order->update([
            'fulfillment_status' => 'packed',
            'packed_at' => now(),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function markAsShipped(Order $order, ?string $trackingNumber = null, ?string $carrier = null): void
    {
        $this->assertFulfillmentTransitionAllowed($order, 'shipped');

        $order->update([
            'status' => 'shipped',
            'fulfillment_status' => 'shipped',
            'tracking_number' => $trackingNumber ?? $order->tracking_number,
            'carrier' => $carrier ?? $order->carrier,
            'shipped_at' => now(),
        ]);

        Mail::to($order->user->email)->queue(new OrderStatusUpdate($order, 'shipped'));
    }

    /**
     * @throws ValidationException
     */
    public function markAsDelivered(Order $order): void
    {
        $this->assertFulfillmentTransitionAllowed($order, 'delivered');

        $order->update([
            'status' => 'delivered',
            'fulfillment_status' => 'delivered',
            'delivered_at' => now(),
        ]);

        Mail::to($order->user->email)->queue(new OrderStatusUpdate($order, 'delivered'));
    }

    /**
     * Cancel an unshipped order and restore physical product stock atomically.
     *
     * @throws ValidationException
     */
    public function cancelOrder(Order $order): void
    {
        $this->assertFulfillmentTransitionAllowed($order, 'cancelled');

        DB::transaction(function () use ($order) {
            $lockedOrder = Order::query()
                ->with('items')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertFulfillmentTransitionAllowed($lockedOrder, 'cancelled');

            foreach ($lockedOrder->items as $item) {
                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if ($product && ! $product->is_digital) {
                    $product->increment('stock', $item->quantity);
                }
            }

            $lockedOrder->update([
                'status' => 'cancelled',
                'fulfillment_status' => 'cancelled',
                'cancelled_at' => now(),
            ]);
        });
    }

    public function processWebhookPayment(string $orderId, string $status, string|int|null $grossAmount = null, ?string $signatureKey = null, ?string $statusCode = null): bool
    {
        if (! $statusCode || ! $this->paymentGateway->verifyWebhookSignature($orderId, $statusCode, $grossAmount, $signatureKey)) {
            Log::warning('Payment webhook rejected: invalid signature', [
                'order_id' => $orderId,
                'provider' => $this->paymentGateway->name(),
            ]);

            return false;
        }

        return DB::transaction(function () use ($orderId, $status, $grossAmount, $statusCode) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
            if (! $order) {
                return false;
            }

            if ((float) $grossAmount !== (float) $order->total_amount) {
                return false;
            }

            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->where('provider', $this->paymentGateway->name())
                ->latest()
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'provider' => $this->paymentGateway->name(),
                    'provider_reference' => $this->paymentGateway->name().'-'.$order->id,
                    'status' => $order->payment_status ?: 'pending',
                    'amount' => $order->total_amount,
                    'currency' => $order->currency ?: 'IDR',
                ]);
            }

            $payment->webhook_events_count += 1;
            $payment->last_webhook_payload = [
                'status' => $status,
                'status_code' => $statusCode,
                'gross_amount' => $grossAmount,
            ];

            if ($status === 'capture' || $status === 'settlement') {
                if (! in_array($order->payment_status, ['paid', 'refunded'], true)) {
                    $payment->status = 'paid';
                    $payment->paid_at = now();
                    $payment->save();
                    $this->markAsPaid($order);

                    return true;
                }

                $payment->save();

                return true;
            }

            if ($status === 'cancel' || $status === 'deny' || $status === 'expire') {
                // Prevent out-of-order failure/expiry webhooks from regressing paid or refunded orders (OOS-20)
                if (! in_array($order->payment_status, ['paid', 'refunded'], true)) {
                    $payment->status = $status === 'expire' ? 'expired' : 'failed';
                    $payment->save();
                    $this->markAsFailed($order);

                    return true;
                }
            }

            $payment->save();

            return true;
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertFulfillmentTransitionAllowed(Order $order, string $target): void
    {
        $current = $order->fulfillment_status ?: 'unfulfilled';
        $allowed = self::ALLOWED_FULFILLMENT_TRANSITIONS[$current] ?? [];

        if (! in_array($target, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Cannot transition fulfillment status from '{$current}' to '{$target}'.",
            ]);
        }
    }
}
