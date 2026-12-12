<?php

namespace App\Http\Requests\Automation;

use App\Enums\AgentAutonomy;
use App\Http\Requests\Automation\Concerns\ValidatesAgentObserveDelivery;
use App\Support\Automation\AgentObserveDelivery;
use App\Support\Automation\AgentScheduleEvaluator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAgentRequest extends FormRequest
{
    use ValidatesAgentObserveDelivery;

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
            'name' => ['sometimes', 'string', 'max:120'],
            'instructions' => ['sometimes', 'string', 'max:16000'],
            'autonomy' => ['sometimes', Rule::enum(AgentAutonomy::class)],
            'can_destructive' => ['sometimes', 'boolean'],
            'internet_access' => ['sometimes', 'boolean'],
            'needs_connection' => ['sometimes', 'boolean'],
            'trigger_config' => ['sometimes', 'array'],
            'trigger_config.schedule.cron' => ['nullable', 'string', 'max:120'],
            ...$this->observeDeliveryRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareObserveDeliveryForValidation();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateObserveDelivery($validator);

            $config = $this->input('trigger_config.schedule');
            if (! is_array($config)) {
                return;
            }

            if (($config['mode'] ?? null) === 'cron' && filled($config['cron'] ?? null)) {
                if (! AgentScheduleEvaluator::isValidCron((string) $config['cron'])) {
                    $validator->errors()->add('trigger_config.schedule.cron', 'Expressão cron inválida.');
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated($key, $default);

        if ($key !== null) {
            return $validated;
        }

        if (! array_key_exists('observe_delivery', $validated)) {
            return $validated;
        }

        $autonomyValue = isset($validated['autonomy'])
            ? (string) $validated['autonomy']
            : $this->resolvedAutonomyValue();

        $validated['observe_delivery'] = AgentObserveDelivery::normalize(
            is_array($validated['observe_delivery'] ?? null) ? $validated['observe_delivery'] : null,
            AgentAutonomy::from($autonomyValue),
        );

        return $validated;
    }
}
