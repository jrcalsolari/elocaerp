<?php

namespace App\Http\Requests\Asset;

use App\Enums\ControlMode;
use Illuminate\Validation\Rule;

class CatalogStoreAssetRequest extends StoreAssetRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'product_id' => [
                'required',
                'uuid',
                Rule::exists('products', 'id')
                    ->where('control_mode', ControlMode::Serialized->value)
                    ->where('is_service', false)
                    ->whereNull('deleted_at'),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'product_id.required' => 'Selecione o produto do equipamento.',
            'product_id.exists' => 'O produto precisa ser um bem serializado (controle por número de série) para ter equipamentos.',
        ]);
    }
}
