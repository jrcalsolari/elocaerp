<?php

namespace App\Http\Requests\Settings;

use App\Enums\EntityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStatusDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A coluna sort_order não aceita nulo: campo enviado vazio vira 0, o padrão da coluna.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('sort_order') && $this->input('sort_order') === null) {
            $this->merge(['sort_order' => 0]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entity_type' => ['required', Rule::enum(EntityType::class)],
            'key' => [
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('status_definitions', 'key')->where('entity_type', $this->input('entity_type')),
            ],
            'label' => ['required', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:20'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'affects_stock' => ['boolean'],
            'affects_financial' => ['boolean'],
            'blocks_editing' => ['boolean'],
            'show_in_listing' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
