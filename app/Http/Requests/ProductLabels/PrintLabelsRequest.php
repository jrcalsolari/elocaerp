<?php

namespace App\Http\Requests\ProductLabels;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrintLabelsRequest extends FormRequest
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
        return [
            'product_label_id' => ['required_without:print_config_id', 'uuid', 'exists:product_labels,id'],
            'print_config_id' => ['nullable', 'uuid', 'exists:product_label_print_configs,id'],
            'source_type' => ['required_without:print_config_id', 'string', Rule::in(['product', 'asset'])],
            'placeholder_mappings' => ['nullable', 'array'],
            'placeholder_mappings.*' => ['string', 'max:128'],
            'product_ids' => ['required_if:source_type,product', 'array', 'min:1'],
            'product_ids.*' => ['uuid', 'exists:products,id'],
            'asset_ids' => ['required_if:source_type,asset', 'array', 'min:1'],
            'asset_ids.*' => ['uuid', 'exists:assets,id'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:999'],
            'skip_cells' => ['nullable', 'integer', 'min:0', 'max:200'],
            'format' => ['nullable', 'string', Rule::in(['pdf'])],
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
