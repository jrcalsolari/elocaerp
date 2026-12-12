<?php

namespace App\Http\Requests\Service;

use App\Enums\ControlMode;
use App\Rules\UniqueProductSku;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceRequest extends FormRequest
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
        return [
            'sku' => ['nullable', 'string', 'max:50', new UniqueProductSku(true)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'control_mode' => ['required', Rule::in([ControlMode::Service->value])],
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'service_activity_id' => ['nullable', 'exists:service_activities,id'],
            'status' => ['nullable', 'string', 'max:50'],
            'unit' => ['nullable', 'string', 'max:10', Rule::exists('product_units', 'code')->where('active', true)],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'accessory_cost' => ['nullable', 'numeric', 'min:0'],
            'other_costs' => ['nullable', 'numeric', 'min:0'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_service' => ['boolean'],
            'tracks_stock' => ['boolean'],
            'civil_construction' => ['boolean'],
            'iss_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pis_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cofins_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'csll_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'ir_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'inss_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome do serviço é obrigatório.',
            'category_id.exists' => 'Categoria inválida.',
            'sale_price.min' => 'O preço de venda não pode ser negativo.',
            'cost_price.numeric' => 'O custo deve ser numérico.',
            'unit.exists' => 'Selecione uma unidade cadastrada em Configurações.',
        ];
    }
}
