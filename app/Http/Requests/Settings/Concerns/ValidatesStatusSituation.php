<?php

namespace App\Http\Requests\Settings\Concerns;

use App\Support\Status\StatusBehavior;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;

/**
 * Regras compartilhadas do cadastro de situação: cor (hex ou token), ícone e comportamentos
 * validados pelo schema do módulo (cada módulo tem os seus).
 */
trait ValidatesStatusSituation
{
    /** Tokens de cor legados ainda aceitos (mapeados em resources/js/utils/statusTones.js). */
    public const COLOR_TOKENS = ['green', 'amber', 'blue', 'indigo', 'red', 'emerald', 'purple', 'gray'];

    /**
     * Converte as flags antigas (bloqueia edição / exibe na listagem) em comportamentos,
     * para clientes antigos (API, IA) que ainda as enviam.
     */
    protected function mergeLegacyBehaviorFlags(): void
    {
        $behaviors = (array) $this->input('behaviors', []);

        foreach (['blocks_editing', 'show_in_listing'] as $flag) {
            if ($this->has($flag) && ! array_key_exists($flag, $behaviors)) {
                $behaviors[$flag] = $this->boolean($flag);
            }
        }

        if ($behaviors !== [] || $this->has('behaviors')) {
            $this->merge(['behaviors' => $behaviors]);
        }

        if ($this->has('is_default') && ! $this->has('is_initial')) {
            $this->merge(['is_initial' => $this->boolean('is_default')]);
        }

        if (is_string($this->input('color'))) {
            $this->merge(['color' => strtolower(trim((string) $this->input('color')))]);
        }
    }

    /**
     * Normalização usada fora do ciclo HTTP (tools de IA reaproveitam as regras).
     */
    public function prepareForValidationPublic(): void
    {
        $this->prepareForValidation();
    }

    /**
     * @return array<string, mixed>
     */
    protected function situationRules(?StatusModuleDefinition $module): array
    {
        $rules = [
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['nullable', 'string', 'regex:/^(#[0-9a-f]{6}|'.implode('|', self::COLOR_TOKENS).')$/'],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'is_active' => ['boolean'],
            'is_initial' => ['boolean'],
            'is_base_default' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'behaviors' => ['nullable', 'array'],
        ];

        foreach ($module?->behaviors() ?? [] as $behavior) {
            /** @var StatusBehavior $behavior */
            $rules['behaviors.'.$behavior->key] = $behavior->rules();

            if ($behavior->type === StatusBehavior::TYPE_ROLES) {
                $rules['behaviors.'.$behavior->key.'.*'] = ['string', 'max:100'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'color.regex' => 'Use uma cor em hexadecimal (ex.: #2563eb).',
            'icon.regex' => 'Ícone inválido.',
            'base_status.required' => 'Escolha o que esta situação representa no sistema.',
        ];
    }

    protected function statusModule(?string $entityType): ?StatusModuleDefinition
    {
        return $entityType !== null && $entityType !== '' ? app(StatusModuleRegistry::class)->find($entityType) : null;
    }
}
