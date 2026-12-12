<?php

namespace App\Http\Requests\PrintLayouts;

use App\Enums\PrintDocumentType;
use App\Support\PrintLayouts\PrintLayoutStyleMap;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePrintLayoutRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'document_type' => ['required', 'string', Rule::enum(PrintDocumentType::class)],
            'active' => ['boolean'],
            'is_default' => ['boolean'],
            'paper_preset' => ['required', 'string', Rule::in(array_keys(PrintLayoutStyleMap::paperPresets()))],
            'page_width_mm' => ['nullable', 'numeric', 'min:50', 'max:500'],
            'page_height_mm' => ['nullable', 'numeric', 'min:50', 'max:500'],
            'orientation' => ['nullable', 'string', Rule::in(['portrait', 'landscape'])],
        ];
    }
}
