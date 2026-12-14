<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesStatusSituation;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStatusDefinitionRequest extends FormRequest
{
    use ValidatesStatusSituation;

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
        $registry = app(StatusModuleRegistry::class);
        $module = $this->statusModule($this->input('entity_type'));
        $configurable = array_map(fn ($definition) => $definition->entityType()->value, $registry->configurable());

        return [
            'entity_type' => ['required', 'string', Rule::in($configurable)],
            'base_status' => ['required', 'string', Rule::in(array_map(fn ($base) => $base->key, $module?->baseStates() ?? []))],
            'key' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            ...$this->situationRules($module),
        ];
    }
}
