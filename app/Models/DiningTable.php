<?php

namespace App\Models;

use App\Enums\TableType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningTable extends Model
{
    protected $fillable = [
        'kode_unik',
        'nama',
        'tipe',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tipe' => TableType::class,
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
