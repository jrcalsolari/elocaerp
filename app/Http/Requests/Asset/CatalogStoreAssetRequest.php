<?php

namespace App\Http\Requests\Asset;

class CatalogStoreAssetRequest extends StoreAssetRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'product_id' => ['required', 'uuid', 'exists:products,id'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'product_id.required' => 'Selecione o produto do equipamento.',
        ]);
    }
}
