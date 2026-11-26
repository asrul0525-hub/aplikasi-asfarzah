<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function hasActiveRole(UserRole ...$roles): bool
    {
        return $this->is_active && in_array($this->role, $roles, true);
    }

    public function dashboardPath(): string
    {
        return $this->role === UserRole::Owner ? '/owner/dashboard' : '/kasir';
    }

    public function cashierDutyLogs(): HasMany
    {
        return $this->hasMany(CashierDutyLog::class);
    }

    public function createdOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'created_by_user_id');
    }

    public function cashierClosings(): HasMany
    {
        return $this->hasMany(CashierClosing::class);
    }

    public function createdExpenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'created_by_user_id');
    }

    public function transferredRefunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class, 'transferred_by_user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(OrderAuditLog::class, 'actor_user_id');
    }
}
