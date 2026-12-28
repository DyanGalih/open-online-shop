<?php

namespace App\Services;

use App\Data\CartItemDetailsData;
use App\Data\CheckoutData;
use App\Data\CheckoutDetailsData;
use App\Mail\CheckoutConfirmation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\DataCollection;

class CheckoutService
{
    public function __construct(
        private GuestRegistrationService $guestRegistration,
        private SignedUrlService $signedUrlService,
        private DiscountService $discountService,
    ) {}

    /** @param array<int|string, int> $cart */
    public function getCheckoutDetails(array $cart, ?string $discountCode = null): CheckoutDetailsData
    {
        $products = Product::whereIn('id', array_keys($cart))->get();
        $this->assertProductsAvailable($products, $cart);

        $totals = $this->calculateTotals($products, $cart, $discountCode, lockDiscount: false);
        $items = [];

        foreach ($products as $product) {
            $items[] = new CartItemDetailsData(
                id: $product->id,
                name: $product->name,
                price: $product->price,
                quantity: $cart[$product->id] ?? 0
            );
        }

        return new CheckoutDetailsData(
            cartItems: new DataCollection(CartItemDetailsData::class, $items),
            total: $totals['total'],
            requiresShipping: $totals['requiresShipping'],
            subtotal: $totals['subtotal'],
            shipping: $totals['shipping'],
            tax: $totals['tax'],
            discount: $totals['discount'],
            discountCode: $totals['discountCode'],
        );
    }

    /**
     * @param  array<int|string, int>  $cart
     * @return array{order: Order, user: User, is_new_user: bool}
     *
     * @throws ValidationException
     */
    public function processCheckout(CheckoutData $data, array $cart, ?User $authenticatedUser = null): array
    {
        $user = $authenticatedUser;
        $isNewUser = false;

        if (! $user) {
            $registrationResult = $this->guestRegistration->registerGuest($data->email, $data->name);
            $user = $registrationResult['user'];
            $isNewUser = $registrationResult['is_new'];
        }

        $idempotencyKey = $data->idempotencyKey !== null && trim($data->idempotencyKey) !== ''
            ? trim($data->idempotencyKey)
            : null;

        if ($idempotencyKey !== null) {
            $existingOrder = Order::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingOrder !== null) {
                return [
                    'order' => $existingOrder,
                    'user' => $existingOrder->user,
                    'is_new_user' => false,
                ];
            }
        }

        $order = DB::transaction(function () use ($user, $data, $cart, $idempotencyKey) {
            $products = Product::query()
                ->whereIn('id', array_keys($cart))
                ->with(['variants' => fn ($query) => $query->where('is_default', true)])
                ->lockForUpdate()
                ->get();

            $this->assertProductsAvailable($products, $cart);

            $totals = $this->calculateTotals($products, $cart, $data->discountCode, lockDiscount: true);

            if ($data->expectedTotal !== null && $data->expectedTotal !== $totals['total']) {
                throw ValidationException::withMessages([
                    'expectedTotal' => 'Cart totals have changed. Please review your order summary and try again.',
                ]);
            }

            if ($totals['requiresShipping'] && empty(trim((string) $data->shippingAddress))) {
                throw ValidationException::withMessages([
                    'shippingAddress' => 'Shipping address is required for physical items.',
                ]);
            }

            $currency = (string) config('shop.currency', 'IDR');

            $order = Order::create([
                'user_id' => $user->id,
                'status' => 'pending',
                'payment_status' => 'pending',
                'fulfillment_status' => 'unfulfilled',
                'session_key' => Str::random(40),
                'idempotency_key' => $idempotencyKey,
                'payment_due_at' => now()->addHour(),
                'payment_method' => $data->paymentMethod,
                'shipping_address' => $data->shippingAddress,
                'subtotal_amount' => $totals['subtotal'],
                'shipping_amount' => $totals['shipping'],
                'tax_amount' => $totals['tax'],
                'discount_amount' => $totals['discount'],
                'discount_code' => $totals['discountCode'],
                'total_amount' => $totals['total'],
                'currency' => $currency,
            ]);

            $now = now();
            $orderItems = [];

            foreach ($products as $product) {
                $qty = $cart[$product->id];
                $defaultVariant = $product->variants->first();

                $orderItems[] = [
                    'id' => strtolower((string) Str::ulid()),
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $defaultVariant?->sku,
                    'price' => $product->price,
                    'currency' => $currency,
                    'quantity' => $qty,
                    'line_total' => $product->price * $qty,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($orderItems !== []) {
                OrderItem::insert($orderItems);
            }

            return $order;
        });

        // Dispatch queued checkout confirmation with 1-hour signed URL (FR-002, FR-008)
        $signedUrl = $this->signedUrlService->generateCheckoutLink($order);
        Mail::to($user->email)->queue(new CheckoutConfirmation($order, $signedUrl));

        return [
            'order' => $order,
            'user' => $user,
            'is_new_user' => $isNewUser,
        ];
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  array<int|string, int>  $cart
     *
     * @throws ValidationException
     */
    private function assertProductsAvailable(Collection $products, array $cart): void
    {
        if ($products->count() !== count($cart)) {
            throw ValidationException::withMessages([
                'cart' => 'One or more products in your cart are no longer available.',
            ]);
        }

        foreach ($products as $product) {
            $qty = $cart[$product->id] ?? 0;

            if ($qty < 1) {
                throw ValidationException::withMessages([
                    'cart' => "Invalid quantity for {$product->name}.",
                ]);
            }

            if ($product->status !== 'active') {
                throw ValidationException::withMessages([
                    'cart' => "{$product->name} is no longer available.",
                ]);
            }

            if (! $product->is_digital && $product->stock < $qty) {
                throw ValidationException::withMessages([
                    'cart' => "Insufficient stock for {$product->name}.",
                ]);
            }
        }
    }

    /**
     * Compute exact integer monetary totals using server-side catalog prices,
     * shipping policy, tax rate, and optional discount code.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int|string, int>  $cart
     * @return array{subtotal: int, shipping: int, tax: int, discount: int, discountCode: string|null, total: int, requiresShipping: bool}
     *
     * @throws ValidationException
     */
    private function calculateTotals(Collection $products, array $cart, ?string $discountCode, bool $lockDiscount): array
    {
        $subtotal = 0;
        $requiresShipping = false;

        foreach ($products as $product) {
            $qty = $cart[$product->id] ?? 0;
            $subtotal += $product->price * $qty;

            if (! $product->is_digital) {
                $requiresShipping = true;
            }
        }

        $discountAmount = 0;
        $appliedCode = null;

        if ($discountCode !== null && trim($discountCode) !== '') {
            $result = $lockDiscount
                ? $this->discountService->redeemLocked($discountCode, $subtotal)
                : $this->discountService->validateAndCalculate($discountCode, $subtotal);
            $discountAmount = $result['amount'];
            $appliedCode = $result['discount']->code;
        }

        $discountedSubtotal = max(0, $subtotal - $discountAmount);
        $shipping = $requiresShipping ? (int) config('shop.shipping_fee', 15000) : 0;
        $taxRatePercent = max(0, (int) config('shop.tax_rate_percent', 11));
        $tax = intdiv($discountedSubtotal * $taxRatePercent + 50, 100);
        $total = $discountedSubtotal + $shipping + $tax;

        return [
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'tax' => $tax,
            'discount' => $discountAmount,
            'discountCode' => $appliedCode,
            'total' => $total,
            'requiresShipping' => $requiresShipping,
        ];
    }
}
