<?php

namespace App\Http\Requests\Fiscal;

use Illuminate\Foundation\Http\FormRequest;

class InutilizeFiscalDocumentRequest extends FormRequest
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
            'justification' => ['required', 'string', 'min:15', 'max:255'],
            'series' => ['nullable', 'string', 'max:5'],
            'n_ini' => ['nullable', 'integer', 'min:1'],
            'n_fin' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'justification' => 'justificativa da inutilização',
            'series' => 'série',
            'n_ini' => 'número inicial',
            'n_fin' => 'número final',
        ];
    }
}
