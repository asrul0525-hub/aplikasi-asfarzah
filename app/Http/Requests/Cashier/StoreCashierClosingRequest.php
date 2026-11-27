<?php

namespace App\Http\Requests\Cashier;

class StoreCashierClosingRequest extends CashierFormRequest
{
    protected function prepareForValidation(): void
    {
        $openingCash = $this->input('opening_cash');
        if ($openingCash === null || $openingCash === '') {
            $this->merge(['opening_cash' => 0]);
        }

        $notes = $this->input('notes');
        if (is_string($notes)) {
            $trimmedNotes = trim($notes);
            $this->merge([
                'notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'opening_cash' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'actual_cash_counted' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'opening_cash.integer' => 'Modal awal laci harus berupa bilangan bulat.',
            'opening_cash.min' => 'Modal awal laci tidak boleh negatif.',
            'opening_cash.max' => 'Modal awal laci terlalu besar.',
            'actual_cash_counted.required' => 'Uang fisik di laci wajib diisi.',
            'actual_cash_counted.integer' => 'Uang fisik di laci harus berupa bilangan bulat.',
            'actual_cash_counted.min' => 'Uang fisik di laci tidak boleh negatif.',
            'actual_cash_counted.max' => 'Uang fisik di laci terlalu besar.',
            'notes.string' => 'Catatan tutup kasir harus berupa teks.',
            'notes.max' => 'Catatan tutup kasir maksimal 1000 karakter.',
        ];
    }
}
