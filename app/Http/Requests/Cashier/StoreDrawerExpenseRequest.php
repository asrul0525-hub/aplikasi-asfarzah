<?php

namespace App\Http\Requests\Cashier;

class StoreDrawerExpenseRequest extends CashierFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge([
                'description' => trim($this->input('description')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'description' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expense_category_id.required' => 'Kategori pengeluaran wajib dipilih.',
            'expense_category_id.integer' => 'Kategori pengeluaran tidak valid.',
            'expense_category_id.exists' => 'Kategori pengeluaran tidak ditemukan.',
            'amount.required' => 'Nominal pengeluaran wajib diisi.',
            'amount.integer' => 'Nominal pengeluaran harus berupa bilangan bulat.',
            'amount.min' => 'Nominal pengeluaran minimal Rp 1.',
            'amount.max' => 'Nominal pengeluaran terlalu besar.',
            'description.required' => 'Keterangan pengeluaran wajib diisi.',
            'description.string' => 'Keterangan pengeluaran harus berupa teks.',
            'description.max' => 'Keterangan pengeluaran maksimal 255 karakter.',
        ];
    }
}
