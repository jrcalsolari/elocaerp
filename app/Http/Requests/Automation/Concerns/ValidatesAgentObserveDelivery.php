<?php

declare(strict_types=1);

namespace App\Http\Requests\Automation\Concerns;

use App\Enums\AgentAutonomy;
use App\Support\Automation\AgentObserveDelivery;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesAgentObserveDelivery
{
    /**
     * @return array<string, mixed>
     */
    protected function observeDeliveryRules(): array
    {
        return [
            'observe_delivery' => ['nullable', 'array'],
            'observe_delivery.enabled' => ['sometimes', 'boolean'],
            'observe_delivery.audience' => ['sometimes', 'string', Rule::in(AgentObserveDelivery::AUDIENCES)],
            'observe_delivery.channels' => ['sometimes', 'array'],
            'observe_delivery.channels.*' => ['string', Rule::in(AgentObserveDelivery::CHANNELS)],
        ];
    }

    protected function prepareObserveDeliveryForValidation(): void
    {
        if ($this->resolvedAutonomyValue() !== AgentAutonomy::Observe->value) {
            $this->merge(['observe_delivery' => null]);
        }
    }

    protected function validateObserveDelivery(Validator $validator): void
    {
        if ($this->resolvedAutonomyValue() !== AgentAutonomy::Observe->value) {
            return;
        }

        $delivery = $this->input('observe_delivery');
        if (! is_array($delivery) || ! ($delivery['enabled'] ?? false)) {
            return;
        }

        $channels = AgentObserveDelivery::sanitizeChannels(
            is_array($delivery['channels'] ?? null) ? $delivery['channels'] : [],
        );

        if ($channels === []) {
            $validator->errors()->add(
                'observe_delivery.channels',
                'Selecione ao menos um canal (in-app ou e-mail) para entregar o resumo.',
            );
        }
    }

    protected function resolvedAutonomyValue(): string
    {
        $fromInput = $this->input('autonomy');
        if (is_string($fromInput) && $fromInput !== '') {
            return $fromInput;
        }

        $agent = $this->route('agent');

        return $agent?->autonomy?->value ?? AgentAutonomy::Fix->value;
    }
}
