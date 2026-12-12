<?php

namespace App\Http\Requests\Field;

use App\Support\Field\FieldActivityColor;
use Illuminate\Foundation\Http\FormRequest;

class StoreFieldActivityTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('color');

        if (is_string($raw) && FieldActivityColor::isValid($raw)) {
            $this->merge(['color' => FieldActivityColor::hex($raw)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'default_duration_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'rules' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'color.regex' => 'Informe uma cor hexadecimal no formato #RRGGBB.',
        ];
    }
}
