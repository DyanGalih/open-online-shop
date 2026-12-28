<?php

namespace App\Services;

use App\Mail\OrderStatusUpdate;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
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

    public function __construct(private InvoiceService $invoiceService) {}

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
        $serverKey = config('services.midtrans.server_key');
        if (! $serverKey || ! $signatureKey || ! $statusCode || $grossAmount === null) {
            return false;
        }

        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
        if (! hash_equals($expectedSignature, $signatureKey)) {
            return false;
        }

        $order = Order::find($orderId);
        if (! $order) {
            return false;
        }

        if ((float) $grossAmount !== (float) $order->total_amount) {
            return false;
        }

        if ($status === 'capture' || $status === 'settlement') {
            $this->markAsPaid($order);
        } elseif ($status === 'cancel' || $status === 'deny' || $status === 'expire') {
            $this->markAsFailed($order);
        }

        return true;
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
