<?php

namespace App\Http\Requests\Cashier;

use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

class StoreManualOrderRequest extends CashierFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dining_table_id' => ['required', 'integer', 'exists:dining_tables,id'],
            'payment_method' => ['required', Rule::in([
                PaymentMethod::Cash->value,
                PaymentMethod::QrisMidtrans->value,
                PaymentMethod::ManualNonCash->value,
            ])],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'cash_received' => ['nullable', 'integer', 'min:1', 'max:1000000000', 'required_if:payment_method,cash'],
            'fallback_channel' => ['nullable', 'string', 'min:2', 'max:100', 'required_if:payment_method,manual_non_cash'],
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
            'dining_table_id.required' => 'Pilih meja atau lokasi pesanan terlebih dahulu.',
            'dining_table_id.integer' => 'Identitas meja tidak valid.',
            'dining_table_id.exists' => 'Meja atau lokasi pesanan tidak ditemukan.',
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran manual hanya mendukung Tunai, QRIS Midtrans, atau Non-Tunai Cadangan.',
            'customer_name.max' => 'Nama pelanggan maksimal 100 karakter.',
            'cash_received.required_if' => 'Nominal uang tunai diterima wajib diisi untuk pembayaran Tunai.',
            'cash_received.integer' => 'Nominal uang tunai harus berupa bilangan bulat Rupiah.',
            'cash_received.min' => 'Nominal uang tunai minimal Rp 1.',
            'cash_received.max' => 'Nominal uang tunai melebihi batas maksimal.',
            'fallback_channel.required_if' => 'Kanal Non-Tunai Cadangan wajib diisi.',
            'fallback_channel.min' => 'Kanal Non-Tunai Cadangan minimal 2 karakter.',
            'fallback_channel.max' => 'Kanal Non-Tunai Cadangan maksimal 100 karakter.',
            'items.required' => 'Pilih minimal 1 menu sebelum membuat pesanan.',
            'items.array' => 'Format daftar menu tidak valid.',
            'items.min' => 'Pilih minimal 1 menu sebelum membuat pesanan.',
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
