<?php

namespace App\Http\Requests\Automation;

use App\Enums\AgentAutonomy;
use App\Http\Requests\Automation\Concerns\ValidatesAgentObserveDelivery;
use App\Support\Automation\AgentObserveDelivery;
use App\Support\Automation\AgentScheduleEvaluator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAgentRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'instructions' => ['required', 'string', 'max:16000'],
            'autonomy' => ['required', Rule::enum(AgentAutonomy::class)],
            'can_destructive' => ['sometimes', 'boolean'],
            'internet_access' => ['sometimes', 'boolean'],
            'needs_connection' => ['sometimes', 'boolean'],
            'trigger_config' => ['sometimes', 'array'],
            'trigger_config.schedule.cron' => ['nullable', 'string', 'max:120'],
            'flow_graph' => ['sometimes', 'array'],
            ...$this->observeDeliveryRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareObserveDeliveryForValidation();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome do cargo',
            'instructions' => 'instruções da missão',
            'autonomy' => 'nível de autonomia',
            'trigger_config' => 'gatilho',
            'trigger_config.schedule.cron' => 'expressão cron',
        ];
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

        if (array_key_exists('observe_delivery', $validated)) {
            $validated['observe_delivery'] = AgentObserveDelivery::normalize(
                is_array($validated['observe_delivery'] ?? null) ? $validated['observe_delivery'] : null,
                AgentAutonomy::from((string) ($validated['autonomy'] ?? AgentAutonomy::Fix->value)),
            );
        }

        return $validated;
    }
}
