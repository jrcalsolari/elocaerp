<?php

namespace App\Http\Requests\ProductLabels;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductLabelDesignRequest extends FormRequest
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
            'design' => ['required', 'array'],
            'design.version' => ['required', 'integer', Rule::in([1])],
            'design.elements' => ['required', 'array', 'max:50'],
            'design.elements.*.id' => ['required', 'string', 'max:64'],
            'design.elements.*.type' => ['required', 'string', Rule::in(['text', 'barcode', 'qr', 'image', 'shape'])],
            'design.elements.*.x' => ['required', 'numeric', 'min:0', 'max:300'],
            'design.elements.*.y' => ['required', 'numeric', 'min:0', 'max:300'],
            'design.elements.*.w' => ['required', 'numeric', 'min:1', 'max:300'],
            'design.elements.*.h' => ['required', 'numeric', 'min:1', 'max:300'],
            'design.elements.*.content' => ['nullable', 'string', 'max:500'],
            'design.elements.*.style' => ['nullable', 'array'],
        ];
    }
}
