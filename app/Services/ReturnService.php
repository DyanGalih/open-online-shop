<?php

namespace App\Services;

use App\Data\ReturnRequestData;
use App\Data\ReturnReviewData;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    /**
     * @var array<string, list<string>>
     */
    private const array ALLOWED_RETURN_TRANSITIONS = [
        'requested' => ['approved', 'rejected'],
        'approved' => ['completed'],
        'rejected' => [],
        'completed' => [],
    ];

    /**
     * @throws ValidationException
     */
    public function requestReturn(Order $order, User $user, ReturnRequestData $data): OrderReturn
    {
        Gate::authorize('view', $order);

        if ($order->fulfillment_status !== 'delivered' && $order->status !== 'delivered') {
            throw ValidationException::withMessages([
                'order' => 'Only delivered orders are eligible for return.',
            ]);
        }

        $hasActiveReturn = $order->returns()
            ->whereIn('status', ['requested', 'approved'])
            ->exists();

        if ($hasActiveReturn) {
            throw ValidationException::withMessages([
                'order' => 'An active return request already exists for this order.',
            ]);
        }

        return OrderReturn::create([
            'order_id' => $order->id,
            'user_id' => $user->id,
            'status' => 'requested',
            'reason' => $data->reason,
            'resolution' => $data->resolution,
            'restock_items' => false,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function reviewReturn(OrderReturn $orderReturn, User $admin, ReturnReviewData $data): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $admin, $data) {
            $locked = OrderReturn::query()
                ->with('order.items')
                ->whereKey($orderReturn->id)
                ->lockForUpdate()
                ->firstOrFail();

            $allowed = self::ALLOWED_RETURN_TRANSITIONS[$locked->status] ?? [];
            if (! in_array($data->status, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition return status from '{$locked->status}' to '{$data->status}'.",
                ]);
            }

            $locked->update([
                'status' => $data->status,
                'restock_items' => $data->restockItems,
                'return_tracking_number' => $data->returnTrackingNumber ?? $locked->return_tracking_number,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            if ($data->status === 'completed') {
                $locked->order->update([
                    'fulfillment_status' => 'returned',
                ]);

                if ($data->restockItems) {
                    foreach ($locked->order->items as $item) {
                        $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                        if ($product && ! $product->is_digital) {
                            $product->increment('stock', $item->quantity);
                        }
                    }
                }
            }

            return $locked->fresh();
        });
    }
}
