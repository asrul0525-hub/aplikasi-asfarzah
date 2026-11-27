<?php

namespace App\Http\Requests\Owner;

class StoreExpenseCategoryRequest extends OwnerFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('name') && is_string($this->input('name'))) {
            $this->merge([
                'name' => trim($this->input('name')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80', 'unique:expense_categories,name'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori pengeluaran wajib diisi.',
            'name.max' => 'Nama kategori pengeluaran maksimal 80 karakter.',
            'name.unique' => 'Nama kategori pengeluaran sudah terdaftar.',
        ];
    }
}
