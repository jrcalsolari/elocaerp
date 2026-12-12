<?php

namespace App\Http\Requests\ProductLabels;

use App\Support\ProductLabels\ProductLabelFieldCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductLabelPrintConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $config = $this->route('printConfig');
        $sourceType = $this->input('source_type', $config?->source_type ?? 'product');

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('product_label_print_configs', 'name')->ignore($config?->id)],
            'product_label_id' => ['required', 'uuid', 'exists:product_labels,id'],
            'source_type' => ['required', 'string', Rule::in(['product', 'asset'])],
            'placeholder_mappings' => ['required', 'array', 'min:1'],
            'placeholder_mappings.*' => [
                'required',
                'string',
                'max:128',
                function (string $attribute, mixed $value, \Closure $fail) use ($sourceType): void {
                    if (! is_string($value) || ! ProductLabelFieldCatalog::isAllowedFieldPath($value, $sourceType)) {
                        $fail('Selecione um campo válido para o mapeamento.');
                    }
                },
            ],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $mappings = $this->input('placeholder_mappings');

        if (! is_array($mappings)) {
            return;
        }

        $normalized = [];
        foreach ($mappings as $token => $field) {
            if (! is_string($token) || ! is_string($field)) {
                continue;
            }

            $normalizedKey = str_starts_with($token, '{{') ? $token : '{{'.$token.'}}';
            $normalized[$normalizedKey] = $field;
        }

        $this->merge(['placeholder_mappings' => $normalized]);
    }
}
