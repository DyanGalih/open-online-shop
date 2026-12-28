<?php

use App\Models\Product;
use App\Services\CheckoutService;

it('builds checkout details for products with ULID identifiers and server-side shipping and tax', function () {
    $product = Product::factory()->create([
        'price' => 2500,
        'status' => 'active',
        'stock' => 10,
        'is_digital' => false,
    ]);

    $details = app(CheckoutService::class)->getCheckoutDetails([
        $product->id => 2,
    ]);

    $item = $details->cartItems->first();

    expect($item->id)->toBe($product->id)
        ->and($item->quantity)->toBe(2)
        ->and($details->subtotal)->toBe(5000)
        ->and($details->shipping)->toBe(15000)
        ->and($details->tax)->toBe(550)
        ->and($details->discount)->toBe(0)
        ->and($details->total)->toBe(20550)
        ->and($details->requiresShipping)->toBeTrue();
});
