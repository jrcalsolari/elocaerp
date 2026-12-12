<?php

namespace App\Http\Requests\PrintLayouts;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePrintLayoutDesignRequest extends FormRequest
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
            'design.version' => ['required', 'integer'],
            'design.page' => ['required', 'array'],
            'design.header' => ['required', 'array'],
            'design.footer' => ['required', 'array'],
            'design.body' => ['required', 'array'],
            'paper_preset' => ['nullable', 'string'],
        ];
    }
}
