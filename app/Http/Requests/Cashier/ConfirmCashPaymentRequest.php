<?php

namespace App\Http\Requests\Cashier;

class ConfirmCashPaymentRequest extends CashierFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cash_received' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cash_received.required' => 'Nominal uang tunai diterima wajib diisi.',
            'cash_received.integer' => 'Nominal uang tunai harus berupa bilangan bulat Rupiah.',
            'cash_received.min' => 'Nominal uang tunai minimal Rp 1.',
            'cash_received.max' => 'Nominal uang tunai melebihi batas maksimal.',
        ];
    }
}
