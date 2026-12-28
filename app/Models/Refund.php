<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $payment_id
 * @property string $order_id
 * @property int $amount
 * @property string $currency
 * @property string $status
 * @property string $reason
 * @property string $idempotency_key
 * @property int|null $requested_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Payment $payment
 * @property Order $order
 */
class Refund extends Model
{
    use HasUlids;

    protected $fillable = [
        'payment_id',
        'order_id',
        'amount',
        'currency',
        'status',
        'reason',
        'idempotency_key',
        'requested_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
