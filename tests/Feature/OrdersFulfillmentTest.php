<?php

use App\Data\CheckoutData;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Support\Facades\Mail;

it('stores immutable order snapshots and handles idempotent checkout retries (OOS-18)', function () {
    Mail::fake();

    $product = Product::factory()->create([
        'name' => 'Snapshot Shirt',
        'price' => 50000,
        'status' => 'active',
        'stock' => 10,
        'is_digital' => false,
    ]);

    $product->variants()->create([
        'sku' => 'SHIRT-DEFAULT-01',
        'name' => 'Default',
        'price' => 50000,
        'stock' => 10,
        'is_default' => true,
    ]);

    $data = new CheckoutData(
        email: 'snap@example.com',
        name: 'Snap Buyer',
        shippingAddress: 'Jl. Merdeka 1',
        paymentMethod: 'manual',
        idempotencyKey: 'idem-snap-001',
    );

    $service = app(CheckoutService::class);
    $first = $service->processCheckout($data, [$product->id => 2]);
    $second = $service->processCheckout($data, [$product->id => 2]);

    expect($second['order']->id)->toBe($first['order']->id)
        ->and(Order::count())->toBe(1);

    // Mutate catalog product after order creation
    $product->update(['name' => 'Renamed Shirt', 'price' => 99999]);

    $item = $first['order']->items()->firstOrFail();

    expect($first['order']->payment_status)->toBe('pending')
        ->and($first['order']->fulfillment_status)->toBe('unfulfilled')
        ->and($first['order']->currency)->toBe('IDR')
        ->and($item->product_name)->toBe('Snapshot Shirt')
        ->and($item->sku)->toBe('SHIRT-DEFAULT-01')
        ->and($item->price)->toBe(50000)
        ->and($item->currency)->toBe('IDR')
        ->and($item->line_total)->toBe(100000);
});

it('enforces fulfillment transitions, tracking updates, and stock-restoring cancellation (OOS-21, OOS-30)', function () {
    Mail::fake();

    $admin = User::factory()->create(['is_admin' => true]);
    $customer = User::factory()->create(['is_admin' => false]);
    $product = Product::factory()->create([
        'price' => 25000,
        'status' => 'active',
        'stock' => 5,
        'is_digital' => false,
    ]);

    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => 'paid',
        'payment_status' => 'paid',
        'fulfillment_status' => 'unfulfilled',
    ]);
    $order->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'price' => 25000,
        'currency' => 'IDR',
        'quantity' => 2,
        'line_total' => 50000,
    ]);

    // Unauthorized customer rejected
    $this->actingAs($customer)
        ->post(route('admin.orders.fulfillment', $order), ['status' => 'packed'])
        ->assertForbidden();

    // Invalid jump unfulfilled -> delivered rejected
    $this->actingAs($admin)
        ->post(route('admin.orders.fulfillment', $order), ['status' => 'delivered'])
        ->assertSessionHasErrors('status');

    // Valid packed -> shipped (with tracking) -> delivered
    $this->actingAs($admin)
        ->post(route('admin.orders.fulfillment', $order), ['status' => 'packed'])
        ->assertRedirect();
    expect($order->fresh()->fulfillment_status)->toBe('packed');

    $this->actingAs($admin)
        ->post(route('admin.orders.fulfillment', $order), [
            'status' => 'shipped',
            'trackingNumber' => 'JNE123456',
            'carrier' => 'JNE',
        ])
        ->assertRedirect();
    expect($order->fresh()->tracking_number)->toBe('JNE123456')
        ->and($order->fresh()->carrier)->toBe('JNE');

    $this->actingAs($admin)
        ->post(route('admin.orders.fulfillment', $order), ['status' => 'delivered'])
        ->assertRedirect();
    expect($order->fresh()->fulfillment_status)->toBe('delivered');

    // Cannot cancel delivered order
    $this->actingAs($admin)
        ->post(route('admin.orders.fulfillment', $order), ['status' => 'cancelled'])
        ->assertSessionHasErrors('status');

    // Cancelling unfulfilled order restores stock
    $cancellable = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => 'pending',
        'payment_status' => 'pending',
        'fulfillment_status' => 'unfulfilled',
    ]);
    $cancellable->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'price' => 25000,
        'currency' => 'IDR',
        'quantity' => 3,
        'line_total' => 75000,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.orders.fulfillment', $cancellable), ['status' => 'cancelled'])
        ->assertRedirect();

    expect($cancellable->fresh()->fulfillment_status)->toBe('cancelled')
        ->and($product->fresh()->stock)->toBe(8);
});

it('manages eligible return requests, admin approval, and optional restock (OOS-39)', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $customer = User::factory()->create(['is_admin' => false]);
    $product = Product::factory()->create([
        'price' => 40000,
        'status' => 'active',
        'stock' => 4,
        'is_digital' => false,
    ]);

    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => 'delivered',
        'payment_status' => 'paid',
        'fulfillment_status' => 'delivered',
    ]);
    $order->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'price' => 40000,
        'currency' => 'IDR',
        'quantity' => 2,
        'line_total' => 80000,
    ]);

    $this->actingAs($customer)
        ->post(route('orders.returns.store', $order), [
            'reason' => 'Damaged packaging',
            'resolution' => 'refund',
        ])
        ->assertRedirect();

    $return = OrderReturn::query()->where('order_id', $order->id)->firstOrFail();
    expect($return->status)->toBe('requested');

    // Duplicate active return rejected
    $this->actingAs($customer)
        ->post(route('orders.returns.store', $order), [
            'reason' => 'Duplicate request',
            'resolution' => 'refund',
        ])
        ->assertSessionHasErrors('order');

    // Admin approves then completes with restock
    $this->actingAs($admin)
        ->post(route('admin.returns.review', $return), [
            'status' => 'approved',
            'restockItems' => true,
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.returns.review', $return), [
            'status' => 'completed',
            'restockItems' => true,
            'returnTrackingNumber' => 'RET999',
        ])
        ->assertRedirect();

    expect($return->fresh()->status)->toBe('completed')
        ->and($order->fresh()->fulfillment_status)->toBe('returned')
        ->and($product->fresh()->stock)->toBe(6);
});
