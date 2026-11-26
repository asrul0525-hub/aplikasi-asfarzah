<?php

namespace App\Http\Requests\Owner;

use Illuminate\Validation\Rule;

class StoreMenuCategoryRequest extends OwnerFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('menu_categories', 'name')->ignore($this->categoryId()),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori menu wajib diisi.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'name.unique' => 'Nama kategori tersebut sudah terdaftar.',
            'sort_order.integer' => 'Urutan kategori harus berupa angka bulat.',
            'sort_order.min' => 'Urutan kategori minimal 0.',
            'sort_order.max' => 'Urutan kategori maksimal 9999.',
            'is_active.boolean' => 'Status aktif kategori tidak valid.',
        ];
    }

    protected function categoryId(): ?int
    {
        return null;
    }
}
