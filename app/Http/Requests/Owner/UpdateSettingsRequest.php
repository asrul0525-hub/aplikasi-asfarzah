<?php

namespace App\Http\Requests\Owner;

use App\Services\SettingsService;
use Illuminate\Validation\Validator;

class UpdateSettingsRequest extends OwnerFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_name' => ['sometimes', 'required', 'string', 'max:120'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:255'],
            'unpaid_expiry_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:180'],
            'warning_yellow_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:180'],
            'warning_red_minutes' => ['sometimes', 'required', 'integer', 'min:2', 'max:240'],
            'midtrans_is_production' => ['sometimes', 'required', 'boolean'],
            'midtrans_server_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'midtrans_client_key' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Ensure red warning threshold stays strictly greater than yellow warning threshold.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['warning_yellow_minutes', 'warning_red_minutes'])) {
                    return;
                }

                $current = app(SettingsService::class)->allForStore();
                $yellow = $this->input('warning_yellow_minutes') ?? $current['warning_yellow_minutes'];
                $red = $this->input('warning_red_minutes') ?? $current['warning_red_minutes'];

                if ((int) $red <= (int) $yellow) {
                    $validator->errors()->add(
                        'warning_red_minutes',
                        'Ambang peringatan merah harus lebih besar daripada ambang peringatan kuning.'
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'store_name.required' => 'Nama warung/toko wajib diisi.',
            'store_name.max' => 'Nama warung/toko maksimal 120 karakter.',
            'receipt_footer.max' => 'Catatan kaki struk maksimal 255 karakter.',
            'unpaid_expiry_minutes.required' => 'Batas kedaluwarsa pesanan belum dibayar wajib diisi.',
            'unpaid_expiry_minutes.integer' => 'Batas kedaluwarsa harus berupa angka menit bulat.',
            'unpaid_expiry_minutes.min' => 'Batas kedaluwarsa minimal 1 menit.',
            'unpaid_expiry_minutes.max' => 'Batas kedaluwarsa maksimal 180 menit.',
            'warning_yellow_minutes.required' => 'Ambang peringatan kuning wajib diisi.',
            'warning_yellow_minutes.integer' => 'Ambang peringatan kuning harus berupa angka menit bulat.',
            'warning_yellow_minutes.min' => 'Ambang peringatan kuning minimal 1 menit.',
            'warning_yellow_minutes.max' => 'Ambang peringatan kuning maksimal 180 menit.',
            'warning_red_minutes.required' => 'Ambang peringatan merah wajib diisi.',
            'warning_red_minutes.integer' => 'Ambang peringatan merah harus berupa angka menit bulat.',
            'warning_red_minutes.min' => 'Ambang peringatan merah minimal 2 menit.',
            'warning_red_minutes.max' => 'Ambang peringatan merah maksimal 240 menit.',
            'midtrans_is_production.boolean' => 'Mode Midtrans tidak valid.',
            'midtrans_server_key.max' => 'Server Key Midtrans maksimal 255 karakter.',
            'midtrans_client_key.max' => 'Client Key Midtrans maksimal 255 karakter.',
        ];
    }
}
