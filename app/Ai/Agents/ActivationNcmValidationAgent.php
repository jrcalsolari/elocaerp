<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\WebSearch;
use Stringable;

/**
 * Validação pontual de NCM inválido via pesquisa web (Brasil).
 */
final class ActivationNcmValidationAgent implements Agent, HasTools
{
    use LimitsAgentSteps;
    use Promptable;

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
Você valida códigos NCM brasileiros (8 dígitos) para o Implanter Agent.

Use WebSearch quando necessário. Responda APENAS com JSON válido (sem markdown), no formato:
{"suggested_code":"12345678","evidence":"fonte curta"}

Regras:
- suggested_code deve ser exatamente 8 dígitos numéricos ou omitido se não houver sugestão confiável.
- Se o código estiver correto mas ausente no catálogo, ainda pode sugerir o mesmo código com evidência.
- Nunca invente alíquotas ou descrições longas.
PROMPT;
    }

    /**
     * @return Tool[]
     */
    public function tools(): iterable
    {
        return [
            (new WebSearch)->max(3)->location(country: 'BR'),
        ];
    }
}
