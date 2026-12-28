<?php

namespace App\Http\Controllers\Checkout;

use App\Data\ApplyDiscountData;
use App\Http\Controllers\Controller;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplyDiscountController extends Controller
{
    public function __invoke(ApplyDiscountData $data, Request $request, CheckoutService $checkoutService): JsonResponse
    {
        /** @var array<int|string, int> $cart */
        $cart = $request->session()->get('cart', []);

        if (empty($cart)) {
            return response()->json(['message' => 'Cart is empty.'], 422);
        }

        $details = $checkoutService->getCheckoutDetails($cart, $data->code);

        return response()->json([
            'discountCode' => $details->discountCode,
            'subtotal' => $details->subtotal,
            'discount' => $details->discount,
            'shipping' => $details->shipping,
            'tax' => $details->tax,
            'total' => $details->total,
        ]);
    }
}
