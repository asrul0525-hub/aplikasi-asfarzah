<?php

namespace App\Models;

use App\Enums\OwnerTransferStatus;
use App\Enums\RefundMethod;
use App\Enums\RefundType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderRefund extends Model
{
    /**
     * Transient flag signaling that the order had already been printed to the kitchen prior to refund.
     */
    public bool $requiresKitchenCorrection = false;

    protected $fillable = [
        'order_id',
        'refund_type',
        'refund_method',
        'refund_amount',
        'reason',
        'cashier_name_snapshot',
        'owner_transfer_status',
        'transferred_at',
        'transferred_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'refund_type' => RefundType::class,
            'refund_method' => RefundMethod::class,
            'refund_amount' => 'integer',
            'owner_transfer_status' => OwnerTransferStatus::class,
            'transferred_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderRefundItem::class);
    }
}
