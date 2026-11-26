<?php

namespace App\Http\Requests\Owner;

class UpdateMenuItemRequest extends StoreMenuItemRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }
}
