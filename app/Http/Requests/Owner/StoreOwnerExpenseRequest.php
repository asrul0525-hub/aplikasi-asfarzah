<?php

namespace App\Http\Requests\Owner;

class StoreOwnerExpenseRequest extends OwnerFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('description') && is_string($this->input('description'))) {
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
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'receipt_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expense_category_id.required' => 'Kategori pengeluaran wajib dipilih.',
            'expense_category_id.exists' => 'Kategori pengeluaran tidak ditemukan.',
            'amount.required' => 'Nominal pengeluaran wajib diisi.',
            'amount.integer' => 'Nominal pengeluaran harus berupa angka bulat.',
            'amount.min' => 'Nominal pengeluaran minimal Rp 1.',
            'amount.max' => 'Nominal pengeluaran maksimal Rp 1.000.000.000.',
            'description.required' => 'Keterangan pengeluaran wajib diisi.',
            'description.max' => 'Keterangan pengeluaran maksimal 255 karakter.',
            'expense_date.required' => 'Tanggal pengeluaran wajib diisi.',
            'expense_date.date_format' => 'Format tanggal pengeluaran harus YYYY-MM-DD.',
            'receipt_image.image' => 'Lampiran nota harus berupa gambar.',
            'receipt_image.mimes' => 'Format foto nota harus JPG, JPEG, PNG, atau WEBP.',
            'receipt_image.max' => 'Ukuran foto nota maksimal 3 MB.',
        ];
    }
}
