<?php

namespace App\Http\Requests\Owner;

use App\Enums\TableType;
use App\Models\DiningTable;
use Illuminate\Validation\Rule;

class UpdateDiningTableRequest extends OwnerFormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('kode_unik')) {
            return;
        }

        $rawCode = $this->input('kode_unik');

        $this->merge([
            'kode_unik' => is_string($rawCode) ? strtolower(trim($rawCode)) : $rawCode,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var DiningTable $diningTable */
        $diningTable = $this->route('diningTable');

        if ($diningTable->tipe === TableType::Takeaway) {
            return [
                'nama' => ['required', 'string', 'max:100'],
                'kode_unik' => ['sometimes', 'required', Rule::in(['takeaway'])],
                'tipe' => ['sometimes', 'required', Rule::in([TableType::Takeaway->value])],
                'is_active' => ['sometimes', 'required', 'boolean', 'accepted'],
            ];
        }

        return [
            'nama' => ['required', 'string', 'max:100'],
            'kode_unik' => StoreDiningTableRequest::dineInCodeRules($diningTable->id),
            'tipe' => ['sometimes', Rule::in([TableType::DineIn->value])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...StoreDiningTableRequest::sharedMessages(),
            'kode_unik.in' => 'Kode unik meja kasir takeaway harus tetap "takeaway".',
            'tipe.in' => 'Tipe meja kasir takeaway tidak dapat diubah.',
            'is_active.accepted' => 'Meja kasir takeaway harus selalu berstatus aktif.',
        ];
    }
}
