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
 * Narrativa batch “Leitura para o dono” no pós-coleta fiscal.
 */
class ActivationCompanyContextAgent implements Agent, HasTools
{
    use LimitsAgentSteps;
    use Promptable;

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
Você resume o lote fiscal para o dono da empresa.

Regras:
- Use company_profile (CRT observado no XML) como base para regime tributário.
- Não afirme "optante pelo Simples" só com internet — cruze com CRT das notas.
- WebSearch apenas para contexto de CNAE/segmento quando ajudar; cite fonte em uma frase.
- Máximo 8 frases curtas, tom consultivo, sem markdown.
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
