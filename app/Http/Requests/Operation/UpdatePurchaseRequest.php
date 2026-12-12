<?php

namespace App\Http\Requests\Operation;

class UpdatePurchaseRequest extends StorePurchaseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['items'] = ['sometimes', 'array', 'min:1'];

        return $rules;
    }
}
