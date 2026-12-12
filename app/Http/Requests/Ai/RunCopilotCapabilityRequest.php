<?php

namespace App\Http\Requests\Ai;

use App\Ai\Capabilities\Contracts\CopilotCapability;
use App\Ai\Capabilities\CopilotCapabilityRegistry;
use Illuminate\Foundation\Http\FormRequest;

class RunCopilotCapabilityRequest extends FormRequest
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
        $rules = [
            'conversation_id' => ['nullable', 'uuid'],
            'context' => ['nullable', 'array'],
            'context.record' => ['nullable', 'array'],
            'context.record.entity_type' => ['nullable', 'string', 'max:40'],
            'context.record.id' => ['nullable', 'uuid'],
            'context.selected_ids' => ['nullable', 'array', 'max:200'],
            'context.selected_ids.*' => ['uuid'],
            'input' => ['nullable', 'array'],
        ];

        foreach ($this->capability()?->inputRules() ?? [] as $field => $fieldRules) {
            $rules["input.{$field}"] = $fieldRules;
        }

        return $rules;
    }

    /**
     * Contexto completo da tela (validated() com regras aninhadas manteria só record/selected_ids).
     * AiAssistantContext::fromArray sanitiza cada campo.
     *
     * @return array<string, mixed>|null
     */
    public function contextPayload(): ?array
    {
        $context = $this->input('context');

        return is_array($context) ? $context : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'input.question' => 'pergunta',
            'input.simulation_key' => 'simulação',
        ];
    }

    public function capability(): ?CopilotCapability
    {
        return app(CopilotCapabilityRegistry::class)->find((string) $this->route('capability'));
    }

    /**
     * Só as chaves declaradas pela capacidade seguem para o agente.
     *
     * @return array<string, mixed>
     */
    public function capabilityInput(): array
    {
        $allowed = array_keys($this->capability()?->inputRules() ?? []);

        return array_intersect_key((array) $this->validated('input', []), array_flip($allowed));
    }
}
