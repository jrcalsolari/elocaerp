<?php

namespace App\Http\Requests\ProductLabels;

use App\Support\ProductLabels\PaperPresets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductLabelRequest extends FormRequest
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
        $label = $this->route('productLabel');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('product_labels', 'name')->ignore($label?->id)],
            'active' => ['boolean'],
            'is_default' => ['boolean'],
            'paper_preset' => ['sometimes', 'required', 'string', Rule::in(PaperPresets::keys())],
            'page_width_mm' => ['nullable', 'numeric', 'min:10', 'max:500'],
            'page_height_mm' => ['nullable', 'numeric', 'min:10', 'max:500'],
            'orientation' => ['nullable', 'string', Rule::in(['portrait', 'landscape'])],
            'label_width_mm' => ['nullable', 'numeric', 'min:5', 'max:300'],
            'label_height_mm' => ['nullable', 'numeric', 'min:5', 'max:300'],
            'columns' => ['nullable', 'integer', 'min:1', 'max:10'],
            'rows' => ['nullable', 'integer', 'min:1', 'max:20'],
            'gap_x_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'gap_y_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'margin_top_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin_right_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin_bottom_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin_left_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
