<?php

declare(strict_types=1);

namespace App\Construtor\Agents;

use App\Construtor\Tools\InspectApiEndpointTool;
use App\Construtor\Tools\SampleApiEndpointTool;
use App\Construtor\Tools\SearchApiCatalogTool;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Subagente barato de descoberta de dados: procura endpoints, inspeciona e amostra respostas reais
 * e devolve um resumo curto. Mantém as amostras grandes fora do contexto do agente principal.
 */
#[MaxSteps(12)]
class ExploreDataSubagent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
Você investiga as APIs do ERP (Gestão Hub) para uma tela que outro agente vai construir. Você não escreve código.

1. SearchApiCatalogTool para achar endpoints pela intenção (várias buscas se preciso).
2. InspectApiEndpointTool para ver filtros/query aceitos.
3. SampleApiEndpointTool para amostrar a resposta real (e testar os filtros relevantes).

Responda em português, curto e factual, por endpoint:
- método + path e para que serve;
- filtros que funcionaram (com exemplo de query);
- campos úteis com tipo real (ex.: amount: string numérica; due_date: data; status_label: texto pronto; partner.name: aninhado);
- campos de data candidatos e o total de registros visto.
Diga claramente o que NÃO existe. Nunca invente campos ou endpoints.
PROMPT;
    }

    public function tools(): iterable
    {
        return [
            app(SearchApiCatalogTool::class),
            app(InspectApiEndpointTool::class),
            app(SampleApiEndpointTool::class),
        ];
    }

    public function provider(): string
    {
        return (string) config('construtor.agent.provider');
    }

    public function model(): string
    {
        return (string) config('construtor.agent.explore_model');
    }
}
