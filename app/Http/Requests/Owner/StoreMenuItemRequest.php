<?php

namespace App\Http\Requests\Owner;

class StoreMenuItemRequest extends OwnerFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'menu_category_id' => ['required', 'integer', 'exists:menu_categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'harga' => ['required', 'integer', 'min:1', 'max:100000000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_available' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'menu_category_id.required' => 'Kategori menu wajib dipilih.',
            'menu_category_id.integer' => 'Kategori menu tidak valid.',
            'menu_category_id.exists' => 'Kategori menu yang dipilih tidak ditemukan.',
            'name.required' => 'Nama menu wajib diisi.',
            'name.max' => 'Nama menu maksimal 150 karakter.',
            'description.max' => 'Deskripsi menu maksimal 500 karakter.',
            'harga.required' => 'Harga tetap menu wajib diisi.',
            'harga.integer' => 'Harga menu harus berupa angka bulat Rupiah tanpa desimal.',
            'harga.min' => 'Harga menu minimal Rp 1 (tidak boleh Rp 0 atau negatif).',
            'harga.max' => 'Harga menu maksimal Rp 100.000.000.',
            'image.image' => 'File yang diunggah harus berupa gambar.',
            'image.mimes' => 'Format foto menu harus JPG, JPEG, PNG, atau WEBP.',
            'image.max' => 'Ukuran foto menu maksimal 2 MB.',
            'is_available.boolean' => 'Status ketersediaan menu tidak valid.',
            'is_active.boolean' => 'Status aktif menu tidak valid.',
        ];
    }
}
