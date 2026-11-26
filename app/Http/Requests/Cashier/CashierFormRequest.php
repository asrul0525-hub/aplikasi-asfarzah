<?php

namespace App\Http\Requests\Cashier;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

abstract class CashierFormRequest extends FormRequest
{
    /**
     * Allow only active Cashier or Owner accounts to submit cashier operational requests.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasActiveRole(UserRole::Cashier, UserRole::Owner);
    }
}
