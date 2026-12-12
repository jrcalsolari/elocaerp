<?php

namespace App\Http\Requests\Construtor;

use Illuminate\Foundation\Http\FormRequest;

class StoreConstrutorPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('construtor.use') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da tela.',
        ];
    }
}
