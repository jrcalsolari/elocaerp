<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesStatusSituation;
use App\Models\StatusDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStatusDefinitionRequest extends FormRequest
{
    use ValidatesStatusSituation;

    /** Situação editada fora de uma rota (tools de IA). */
    public ?StatusDefinition $definition = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->mergeLegacyBehaviorFlags();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $definition = $this->definition ?? $this->route('statusDefinition');
        $module = $definition instanceof StatusDefinition ? $definition->module() : null;

        return [
            'base_status' => ['sometimes', 'nullable', 'string', Rule::in(array_map(fn ($base) => $base->key, $module?->baseStates() ?? []))],
            ...$this->situationRules($module),
        ];
    }
}
