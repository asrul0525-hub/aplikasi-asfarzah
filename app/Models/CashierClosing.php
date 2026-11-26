<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashierClosing extends Model
{
    protected $fillable = [
        'closing_date',
        'user_id',
        'cashier_name_snapshot',
        'opening_cash',
        'expected_cash_sales',
        'expected_qris_midtrans_total',
        'expected_manual_non_cash_total',
        'total_cash_drawer_refunds',
        'total_cash_drawer_expenses',
        'expected_cash_total',
        'actual_cash_counted',
        'difference_amount',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'closing_date' => 'date',
            'opening_cash' => 'integer',
            'expected_cash_sales' => 'integer',
            'expected_qris_midtrans_total' => 'integer',
            'expected_manual_non_cash_total' => 'integer',
            'total_cash_drawer_refunds' => 'integer',
            'total_cash_drawer_expenses' => 'integer',
            'expected_cash_total' => 'integer',
            'actual_cash_counted' => 'integer',
            'difference_amount' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
