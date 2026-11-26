<?php

namespace App\Http\Requests\Owner;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

abstract class OwnerFormRequest extends FormRequest
{
    /**
     * Allow only active Owner accounts to submit Owner master requests.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasActiveRole(UserRole::Owner);
    }
}
