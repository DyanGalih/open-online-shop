<?php

use App\Data\CheckoutData;
use App\Models\Discount;
use App\Models\Product;
use App\Services\CheckoutService;
use App\Services\DiscountService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

it('updates and clears cart items with server-side stock validation (OOS-16)', function () {
    $product = Product::factory()->create([
        'status' => 'active',
        'stock' => 5,
        'is_digital' => false,
    ]);

    $this->withSession(['cart' => [$product->id => 1]])
        ->patch(route('cart.update'), [
            'productId' => $product->id,
            'quantity' => 3,
        ])
        ->assertRedirect()
        ->assertSessionHas('cart', [$product->id => 3]);

    $this->withSession(['cart' => [$product->id => 3]])
        ->patch(route('cart.update'), [
            'productId' => $product->id,
            'quantity' => 10,
        ])
        ->assertSessionHasErrors('quantity');

    $this->withSession(['cart' => [$product->id => 3]])
        ->delete(route('cart.clear'))
        ->assertRedirect()
        ->assertSessionHas('cart', []);
});

it('calculates zero shipping for digital-only orders and rejects stale totals (OOS-17)', function () {
    Mail::fake();

    $digital = Product::factory()->create([
        'price' => 100000,
        'status' => 'active',
        'stock' => 0,
        'is_digital' => true,
    ]);

    $checkoutService = app(CheckoutService::class);
    $details = $checkoutService->getCheckoutDetails([$digital->id => 1]);

    expect($details->requiresShipping)->toBeFalse()
        ->and($details->subtotal)->toBe(100000)
        ->and($details->shipping)->toBe(0)
        ->and($details->tax)->toBe(11000)
        ->and($details->total)->toBe(111000);

    $staleData = new CheckoutData(
        email: 'buyer@example.com',
        name: 'Buyer',
        shippingAddress: null,
        paymentMethod: 'manual',
        expectedTotal: 99999,
    );

    expect(fn () => $checkoutService->processCheckout($staleData, [$digital->id => 1]))
        ->toThrow(ValidationException::class);
});

it('validates discount eligibility, expiration, and atomic usage limits (OOS-29)', function () {
    Mail::fake();

    $product = Product::factory()->create([
        'price' => 100000,
        'status' => 'active',
        'stock' => 10,
        'is_digital' => true,
    ]);

    $discount = Discount::factory()->create([
        'code' => 'ONCE10',
        'type' => 'percentage',
        'value' => 10,
        'min_order_amount' => 50000,
        'usage_limit' => 1,
        'used_count' => 0,
        'starts_at' => now()->subHour(),
        'expires_at' => now()->addHour(),
        'is_active' => true,
    ]);

    $this->withSession(['cart' => [$product->id => 1]])
        ->postJson(route('checkout.discount'), ['code' => 'once10'])
        ->assertOk()
        ->assertJson([
            'discountCode' => 'ONCE10',
            'subtotal' => 100000,
            'discount' => 10000,
            'shipping' => 0,
            'tax' => 9900,
            'total' => 99900,
        ]);

    $checkoutData = new CheckoutData(
        email: 'coupon@example.com',
        name: 'Coupon Buyer',
        shippingAddress: null,
        paymentMethod: 'manual',
        discountCode: 'ONCE10',
        expectedTotal: 99900,
    );

    $result = app(CheckoutService::class)->processCheckout($checkoutData, [$product->id => 1]);
    $order = $result['order'];

    expect($order->subtotal_amount)->toBe(100000)
        ->and($order->discount_amount)->toBe(10000)
        ->and($order->discount_code)->toBe('ONCE10')
        ->and($order->tax_amount)->toBe(9900)
        ->and($order->shipping_amount)->toBe(0)
        ->and($order->total_amount)->toBe(99900)
        ->and($discount->fresh()->used_count)->toBe(1);

    // Second redemption must fail because usage_limit is exhausted
    expect(fn () => app(DiscountService::class)->validateAndCalculate('ONCE10', 100000))
        ->toThrow(ValidationException::class);

    // Expired discount must fail
    Discount::factory()->create([
        'code' => 'EXPIRED',
        'expires_at' => now()->subMinute(),
    ]);
    expect(fn () => app(DiscountService::class)->validateAndCalculate('EXPIRED', 100000))
        ->toThrow(ValidationException::class);
});
