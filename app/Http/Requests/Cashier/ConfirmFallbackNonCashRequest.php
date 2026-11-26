<?php

namespace App\Http\Requests\Cashier;

class ConfirmFallbackNonCashRequest extends CashierFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fallback_channel' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fallback_channel.required' => 'Kanal Non-Tunai Cadangan wajib diisi.',
            'fallback_channel.string' => 'Kanal Non-Tunai Cadangan harus berupa teks.',
            'fallback_channel.min' => 'Kanal Non-Tunai Cadangan minimal 2 karakter.',
            'fallback_channel.max' => 'Kanal Non-Tunai Cadangan maksimal 100 karakter.',
        ];
    }
}
