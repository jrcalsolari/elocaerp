<?php

namespace App\Http\Requests\ProductLabels;

use Illuminate\Foundation\Http\FormRequest;

class PrintProductLabelsRequest extends FormRequest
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
            'product_label_id' => ['required', 'uuid', 'exists:product_labels,id'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['uuid', 'exists:products,id'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:999'],
            'skip_cells' => ['nullable', 'integer', 'min:0', 'max:200'],
        ];
    }
}
