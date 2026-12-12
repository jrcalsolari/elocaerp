<?php

namespace App\Http\Requests\Automation;

use App\Support\Automation\AutomationFilterScopeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAutomationFilterShortcutRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:500'],
            'scope' => ['required', Rule::in(AutomationFilterScopeRegistry::validKeys())],
            'kind' => ['required', Rule::in(['fields', 'flags'])],
            'tql' => ['nullable', 'string', 'max:2000'],
            'filter' => ['nullable', 'array'],
            'preset_match' => ['nullable', Rule::in(['any', 'all'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome do atalho',
            'tql' => 'filtro por campos',
            'filter' => 'critérios',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $kind = (string) $this->input('kind');

            if ($kind === 'fields' && ! filled(trim((string) $this->input('tql')))) {
                $validator->errors()->add('tql', 'Monte ao menos uma condição por campos.');
            }

            if ($kind === 'flags' && ! is_array($this->input('filter'))) {
                $validator->errors()->add('filter', 'Selecione ao menos um critério.');
            }
        });
    }
}
