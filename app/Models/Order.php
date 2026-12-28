<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string $status
 * @property string $payment_status
 * @property string $fulfillment_status
 * @property string|null $tracking_number
 * @property string|null $carrier
 * @property Carbon|null $packed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $cancelled_at
 * @property string|null $session_key
 * @property string|null $idempotency_key
 * @property Carbon|null $link_consumed_at
 * @property Carbon|null $payment_due_at
 * @property string|null $payment_method
 * @property string|null $payment_evidence_path
 * @property string|null $shipping_address
 * @property int $subtotal_amount
 * @property int $shipping_amount
 * @property int $tax_amount
 * @property int $discount_amount
 * @property string|null $discount_code
 * @property int $total_amount
 * @property string $currency
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property User $user
 * @property Collection<int, OrderItem> $items
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'status',
        'payment_status',
        'fulfillment_status',
        'tracking_number',
        'carrier',
        'packed_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
        'session_key',
        'idempotency_key',
        'link_consumed_at',
        'payment_due_at',
        'payment_method',
        'payment_evidence_path',
        'shipping_address',
        'subtotal_amount',
        'shipping_amount',
        'tax_amount',
        'discount_amount',
        'discount_code',
        'total_amount',
        'currency',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'link_consumed_at' => 'datetime',
            'payment_due_at' => 'datetime',
            'packed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'subtotal_amount' => 'integer',
            'shipping_amount' => 'integer',
            'tax_amount' => 'integer',
            'discount_amount' => 'integer',
            'total_amount' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
