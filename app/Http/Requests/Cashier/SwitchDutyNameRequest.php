<?php

namespace App\Http\Requests\Cashier;

class SwitchDutyNameRequest extends CashierFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cashier_name' => ['required', 'string', 'min:2', 'max:80'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cashier_name.required' => 'Nama Kasir Jaga wajib diisi.',
            'cashier_name.string' => 'Nama Kasir Jaga harus berupa teks.',
            'cashier_name.min' => 'Nama Kasir Jaga minimal 2 karakter.',
            'cashier_name.max' => 'Nama Kasir Jaga maksimal 80 karakter.',
        ];
    }
}
