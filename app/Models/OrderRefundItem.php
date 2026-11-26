<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderRefundItem extends Model
{
    protected $fillable = [
        'order_refund_id',
        'order_item_id',
        'cancelled_quantity',
        'refund_amount',
    ];

    protected function casts(): array
    {
        return [
            'cancelled_quantity' => 'integer',
            'refund_amount' => 'integer',
        ];
    }

    public function orderRefund(): BelongsTo
    {
        return $this->belongsTo(OrderRefund::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
