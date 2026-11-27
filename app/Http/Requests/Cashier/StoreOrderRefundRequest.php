<?php

namespace App\Http\Requests\Cashier;

use App\Enums\RefundMethod;
use Illuminate\Validation\Rule;

class StoreOrderRefundRequest extends CashierFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge([
                'reason' => trim($this->input('reason')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer', 'distinct', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'refund_method' => ['required', Rule::enum(RefundMethod::class)],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu item pesanan untuk dibatalkan.',
            'items.array' => 'Format daftar item pembatalan tidak valid.',
            'items.min' => 'Pilih minimal satu item pesanan untuk dibatalkan.',
            'items.*.order_item_id.required' => 'ID item pesanan wajib diisi.',
            'items.*.order_item_id.integer' => 'ID item pesanan harus berupa bilangan bulat.',
            'items.*.order_item_id.distinct' => 'Setiap item hanya boleh dipilih satu kali per pengajuan refund.',
            'items.*.order_item_id.min' => 'ID item pesanan tidak valid.',
            'items.*.quantity.required' => 'Jumlah porsi yang dibatalkan wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah porsi pembatalan harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah porsi yang dibatalkan minimal 1.',
            'refund_method.required' => 'Pilih metode pengembalian dana.',
            'refund_method.enum' => 'Metode pengembalian dana tidak dikenali.',
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.string' => 'Alasan pembatalan harus berupa teks.',
            'reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ];
    }
}
