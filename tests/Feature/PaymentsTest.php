<?php

use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Mail;

it('persists payment session via PaymentGateway adapter (OOS-19, OOS-40)', function () {
    $order = Order::factory()->create([
        'total_amount' => 150000,
        'currency' => 'IDR',
        'payment_method' => 'midtrans',
    ]);

    $url = app(PaymentService::class)->createPayment($order);

    expect($url)->toContain($order->id);

    $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
    expect($payment->provider)->toBe('midtrans')
        ->and($payment->provider_reference)->toBe('midtrans-'.$order->id)
        ->and($payment->status)->toBe('pending')
        ->and($payment->amount)->toBe(150000)
        ->and($payment->currency)->toBe('IDR');
});

it('rejects invalid signatures, deduplicates settlements, and prevents out-of-order regression (OOS-20)', function () {
    Mail::fake();
    config(['services.midtrans.server_key' => 'test-secret-key']);

    $order = Order::factory()->create([
        'total_amount' => 200000,
        'status' => 'pending',
        'payment_status' => 'pending',
    ]);

    // Invalid signature rejected
    $this->postJson(route('webhooks.midtrans'), [
        'order_id' => $order->id,
        'transaction_status' => 'settlement',
        'status_code' => '200',
        'gross_amount' => '200000',
        'signature_key' => 'invalid-signature',
    ])->assertStatus(400);

    expect($order->fresh()->payment_status)->toBe('pending');

    $validSig = hash('sha512', $order->id.'200'.'200000'.'test-secret-key');

    // First settlement succeeds
    $this->postJson(route('webhooks.midtrans'), [
        'order_id' => $order->id,
        'transaction_status' => 'settlement',
        'status_code' => '200',
        'gross_amount' => '200000',
        'signature_key' => $validSig,
    ])->assertOk();

    expect($order->fresh()->payment_status)->toBe('paid');

    // Duplicate settlement is idempotent and observed
    $this->postJson(route('webhooks.midtrans'), [
        'order_id' => $order->id,
        'transaction_status' => 'settlement',
        'status_code' => '200',
        'gross_amount' => '200000',
        'signature_key' => $validSig,
    ])->assertOk();

    // Late out-of-order expire notification must NOT regress paid order
    $this->postJson(route('webhooks.midtrans'), [
        'order_id' => $order->id,
        'transaction_status' => 'expire',
        'status_code' => '200',
        'gross_amount' => '200000',
        'signature_key' => $validSig,
    ])->assertOk();

    $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->status)->toBe('paid')
        ->and($payment->status)->toBe('paid')
        ->and($payment->webhook_events_count)->toBe(3);
});

it('supports authorized idempotent partial and full refunds (OOS-31)', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $customer = User::factory()->create(['is_admin' => false]);

    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'total_amount' => 100000,
        'status' => 'paid',
        'payment_status' => 'paid',
        'currency' => 'IDR',
    ]);

    // Unauthorized customer rejected
    $this->actingAs($customer)
        ->post(route('admin.orders.refund', $order), [
            'amount' => 40000,
            'reason' => 'Unauthorized attempt',
            'idempotencyKey' => 'refund-unauth',
        ])
        ->assertForbidden();

    // Partial refund
    $this->actingAs($admin)
        ->post(route('admin.orders.refund', $order), [
            'amount' => 40000,
            'reason' => 'Partial return',
            'idempotencyKey' => 'refund-part-1',
        ])
        ->assertRedirect();

    // Idempotent retry with same key creates no duplicate
    $this->actingAs($admin)
        ->post(route('admin.orders.refund', $order), [
            'amount' => 40000,
            'reason' => 'Partial return',
            'idempotencyKey' => 'refund-part-1',
        ])
        ->assertRedirect();

    expect(Refund::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and($order->fresh()->payment_status)->toBe('paid');

    // Over-refund rejected
    $this->actingAs($admin)
        ->post(route('admin.orders.refund', $order), [
            'amount' => 70000,
            'reason' => 'Too much',
            'idempotencyKey' => 'refund-over',
        ])
        ->assertSessionHasErrors('amount');

    // Remaining refund transitions order to refunded
    $this->actingAs($admin)
        ->post(route('admin.orders.refund', $order), [
            'amount' => 60000,
            'reason' => 'Final refund',
            'idempotencyKey' => 'refund-part-2',
        ])
        ->assertRedirect();

    expect($order->fresh()->payment_status)->toBe('refunded')
        ->and(Payment::query()->where('order_id', $order->id)->firstOrFail()->status)->toBe('refunded');
});
