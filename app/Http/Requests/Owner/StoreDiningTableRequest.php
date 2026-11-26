<?php

namespace App\Http\Requests\Owner;

use App\Enums\TableType;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreDiningTableRequest extends OwnerFormRequest
{
    protected function prepareForValidation(): void
    {
        $rawCode = $this->input('kode_unik');
        $normalized = is_string($rawCode) && trim($rawCode) !== ''
            ? strtolower(trim($rawCode))
            : Str::slug((string) $this->input('nama', ''));

        $this->merge([
            'kode_unik' => $normalized,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],
            'kode_unik' => self::dineInCodeRules(),
            'tipe' => ['sometimes', Rule::in([TableType::DineIn->value])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::sharedMessages();
    }

    /**
     * @return array<int, mixed>
     */
    public static function dineInCodeRules(?int $ignoreId = null): array
    {
        $uniqueRule = Rule::unique('dining_tables', 'kode_unik');

        if ($ignoreId !== null) {
            $uniqueRule->ignore($ignoreId);
        }

        return [
            'required',
            'string',
            'max:64',
            'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            Rule::notIn(['takeaway']),
            $uniqueRule,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sharedMessages(): array
    {
        return [
            'nama.required' => 'Nama meja wajib diisi.',
            'nama.max' => 'Nama meja maksimal 100 karakter.',
            'kode_unik.required' => 'Kode unik meja wajib diisi.',
            'kode_unik.max' => 'Kode unik meja maksimal 64 karakter.',
            'kode_unik.regex' => 'Kode unik hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'kode_unik.not_in' => 'Kode "takeaway" dicadangkan khusus untuk meja kasir bungkus.',
            'kode_unik.unique' => 'Kode unik meja tersebut sudah digunakan.',
            'tipe.in' => 'Tipe meja tidak valid.',
            'is_active.boolean' => 'Status aktif meja tidak valid.',
        ];
    }
}
