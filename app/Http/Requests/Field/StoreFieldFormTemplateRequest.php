<?php

namespace App\Http\Requests\Field;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFieldFormTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'schema' => ['required', 'array', 'min:1'],
            'schema.*.key' => ['required', 'string', 'max:80'],
            'schema.*.label' => ['required', 'string', 'max:200'],
            'schema.*.type' => ['required', 'string', Rule::in(['text', 'number', 'boolean', 'photo', 'signature'])],
            'schema.*.required' => ['sometimes', 'boolean'],
        ];
    }
}
