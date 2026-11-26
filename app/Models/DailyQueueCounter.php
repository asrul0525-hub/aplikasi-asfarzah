<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyQueueCounter extends Model
{
    protected $primaryKey = 'queue_date';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'queue_date',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
