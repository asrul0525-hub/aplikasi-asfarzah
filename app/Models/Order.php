<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\TableType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = [
        'order_code',
        'public_token',
        'order_type',
        'dining_table_id',
        'customer_name',
        'queue_date',
        'queue_number',
        'status',
        'total_amount',
        'refunded_amount',
        'cashier_name_snapshot',
        'created_by_user_id',
        'customer_confirmed_at',
        'customer_delayed_flag_at',
        'paid_at',
        'printed_at',
        'served_at',
    ];

    protected function casts(): array
    {
        return [
            'order_type' => TableType::class,
            'queue_date' => 'date',
            'queue_number' => 'integer',
            'status' => OrderStatus::class,
            'total_amount' => 'integer',
            'refunded_amount' => 'integer',
            'customer_confirmed_at' => 'datetime',
            'customer_delayed_flag_at' => 'datetime',
            'paid_at' => 'datetime',
            'printed_at' => 'datetime',
            'served_at' => 'datetime',
        ];
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(OrderAuditLog::class);
    }
}
