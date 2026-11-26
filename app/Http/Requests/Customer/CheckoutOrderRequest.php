<?php

namespace App\Http\Requests\Customer;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'table_code' => ['required', 'string', 'max:64'],
            'payment_method' => ['required', Rule::in([PaymentMethod::QrisMidtrans->value, PaymentMethod::Cash->value])],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'table_code.required' => 'Kode meja atau lokasi pesanan tidak ditemukan.',
            'table_code.max' => 'Kode meja tidak valid.',
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran hanya mendukung QRIS Otomatis atau Bayar Tunai di Kasir.',
            'customer_name.max' => 'Nama pelanggan maksimal 100 karakter.',
            'items.required' => 'Pilih minimal 1 menu sebelum melanjutkan pembayaran.',
            'items.array' => 'Format daftar menu tidak valid.',
            'items.min' => 'Pilih minimal 1 menu sebelum melanjutkan pembayaran.',
            'items.max' => 'Maksimal 50 baris menu dalam satu pesanan.',
            'items.*.menu_item_id.required' => 'Item menu wajib dipilih.',
            'items.*.menu_item_id.integer' => 'Identitas menu tidak valid.',
            'items.*.menu_item_id.exists' => 'Menu yang dipilih tidak ditemukan.',
            'items.*.quantity.required' => 'Jumlah porsi wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah porsi harus berupa angka bulat.',
            'items.*.quantity.min' => 'Jumlah porsi minimal 1.',
            'items.*.quantity.max' => 'Jumlah porsi maksimal 99 per item.',
            'items.*.notes.max' => 'Catatan item maksimal 255 karakter.',
        ];
    }
}
