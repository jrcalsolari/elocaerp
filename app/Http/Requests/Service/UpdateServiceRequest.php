<?php

namespace App\Http\Requests\Service;

use App\Enums\ControlMode;
use App\Models\Product;
use App\Rules\UniqueProductSku;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_service' => true,
            'control_mode' => ControlMode::Service->value,
            'tracks_stock' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product|null $service */
        $service = $this->route('service');

        $rules = (new StoreServiceRequest)->rules();
        $rules['name'] = ['sometimes', 'required', 'string', 'max:255'];
        $rules['control_mode'] = ['sometimes', Rule::in([ControlMode::Service->value])];
        $rules['sku'] = ['nullable', 'string', 'max:50', new UniqueProductSku(true, $service?->id)];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome do serviço é obrigatório.',
        ];
    }
}
