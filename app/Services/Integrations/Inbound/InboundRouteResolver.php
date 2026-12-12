<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundPrincipalRunMode;
use App\Models\InboundWebhook;

/**
 * Monta o plano de ações de um evento: um mesmo evento pode alimentar várias entidades.
 *
 * Ordem: destino principal (modo "sempre") → ações condicionais que atendem, em ordem, até uma marcada
 * "parar aqui" → destino principal no modo "senão" quando nenhuma ação condicional atendeu.
 */
class InboundRouteResolver
{
    public function __construct(
        private readonly InboundFilterEvaluator $conditions,
    ) {}

    /**
     * @param  array<mixed>  $payload
     * @return list<InboundRoute>
     */
    public function plan(InboundWebhook $webhook, array $payload): array
    {
        $mode = $webhook->principal_mode ?? InboundPrincipalRunMode::Always;
        $plan = $mode === InboundPrincipalRunMode::Always ? [InboundRoute::principal($webhook)] : [];
        $matchedConditional = false;

        foreach ($this->routes($webhook) as $route) {
            if (($route['enabled'] ?? true) === false) {
                continue;
            }

            if (! $this->conditions->evaluate((array) ($route['conditions'] ?? []), $payload)['passes']) {
                continue;
            }

            $resolved = InboundRoute::fromArray($route);
            $plan[] = $resolved;
            $matchedConditional = true;

            if ($resolved->stopAfter) {
                break;
            }
        }

        if ($mode === InboundPrincipalRunMode::Fallback && ! $matchedConditional) {
            $plan[] = InboundRoute::principal($webhook);
        }

        return $plan;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function routes(InboundWebhook $webhook): array
    {
        return array_values(array_filter((array) ($webhook->routes ?? []), fn ($route) => is_array($route) && filled($route['key'] ?? null)));
    }
}
