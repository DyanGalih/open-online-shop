<?php

namespace App\Services;

use App\Models\Discount;
use Illuminate\Validation\ValidationException;

class DiscountService
{
    /**
     * Validate a discount code against the given subtotal without mutating usage counters.
     *
     * @return array{discount: Discount, amount: int}
     *
     * @throws ValidationException
     */
    public function validateAndCalculate(string $code, int $subtotal): array
    {
        $normalized = strtoupper(trim($code));
        $discount = Discount::query()->where('code', $normalized)->first();

        return $this->evaluateDiscount($discount, $subtotal);
    }

    /**
     * Lock the discount row inside an active database transaction, validate eligibility,
     * and atomically increment used_count to prevent concurrent over-redemption.
     *
     * @return array{discount: Discount, amount: int}
     *
     * @throws ValidationException
     */
    public function redeemLocked(string $code, int $subtotal): array
    {
        $normalized = strtoupper(trim($code));
        $discount = Discount::query()
            ->where('code', $normalized)
            ->lockForUpdate()
            ->first();

        $result = $this->evaluateDiscount($discount, $subtotal);
        $result['discount']->increment('used_count');

        return $result;
    }

    /**
     * @return array{discount: Discount, amount: int}
     *
     * @throws ValidationException
     */
    private function evaluateDiscount(?Discount $discount, int $subtotal): array
    {
        if (! $discount || ! $discount->is_active) {
            throw ValidationException::withMessages([
                'discountCode' => 'Invalid or inactive discount code.',
            ]);
        }

        $now = now();

        if ($discount->starts_at !== null && $discount->starts_at->isFuture()) {
            throw ValidationException::withMessages([
                'discountCode' => 'This discount code is not active yet.',
            ]);
        }

        if ($discount->expires_at !== null && $discount->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'discountCode' => 'This discount code has expired.',
            ]);
        }

        if ($discount->usage_limit !== null && $discount->used_count >= $discount->usage_limit) {
            throw ValidationException::withMessages([
                'discountCode' => 'This discount code has reached its usage limit.',
            ]);
        }

        if ($subtotal < $discount->min_order_amount) {
            throw ValidationException::withMessages([
                'discountCode' => 'Order subtotal does not meet the minimum amount for this discount code.',
            ]);
        }

        $amount = match ($discount->type) {
            'percentage' => intdiv($subtotal * min(100, max(0, $discount->value)) + 50, 100),
            default => min($subtotal, max(0, $discount->value)),
        };

        return [
            'discount' => $discount,
            'amount' => min($subtotal, max(0, $amount)),
        ];
    }
}
