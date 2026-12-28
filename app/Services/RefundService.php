<?php

namespace App\Services;

use App\Data\RefundPaymentData;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RefundService
{
    /**
     * Issue a partial or full refund idempotently inside a database transaction.
     *
     * @throws ValidationException
     */
    public function refundOrder(Order $order, User $admin, RefundPaymentData $data): Refund
    {
        $idempotencyKey = trim($data->idempotencyKey);

        $existing = Refund::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($order, $admin, $data, $idempotencyKey) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_status !== 'paid') {
                throw ValidationException::withMessages([
                    'order' => 'Only paid orders can be refunded.',
                ]);
            }

            $payment = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', 'paid')
                ->latest()
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                $payment = Payment::create([
                    'order_id' => $lockedOrder->id,
                    'provider' => $lockedOrder->payment_method ?? 'manual',
                    'status' => 'paid',
                    'amount' => $lockedOrder->total_amount,
                    'currency' => $lockedOrder->currency ?: 'IDR',
                    'paid_at' => now(),
                ]);
            }

            $alreadyRefunded = (int) Refund::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', 'completed')
                ->sum('amount');

            $remaining = $lockedOrder->total_amount - $alreadyRefunded;

            if ($data->amount < 1 || $data->amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => "Refund amount must be between 1 and {$remaining}.",
                ]);
            }

            $refund = Refund::create([
                'payment_id' => $payment->id,
                'order_id' => $lockedOrder->id,
                'amount' => $data->amount,
                'currency' => $lockedOrder->currency ?: 'IDR',
                'status' => 'completed',
                'reason' => $data->reason,
                'idempotency_key' => $idempotencyKey,
                'requested_by' => $admin->id,
            ]);

            if ($alreadyRefunded + $data->amount >= $lockedOrder->total_amount) {
                $payment->update(['status' => 'refunded']);
                $lockedOrder->update(['payment_status' => 'refunded']);
            }

            Log::info('Payment refund completed', [
                'order_id' => $lockedOrder->id,
                'payment_id' => $payment->id,
                'refund_id' => $refund->id,
                'amount' => $refund->amount,
                'admin_id' => $admin->id,
            ]);

            return $refund;
        });
    }
}
