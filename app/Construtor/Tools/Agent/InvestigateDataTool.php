<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Agents\ExploreDataSubagent;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Delega a investigação de dados ao subagente barato e devolve só o resumo, mantendo as amostras
 * grandes fora do contexto do agente principal. Registra o passo (progresso ao vivo, cancelamento)
 * e os tokens do subagente, que usa outro modelo.
 */
class InvestigateDataTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Delega a investigação de dados a um analista: descreva o que a tela precisa (ex.: "títulos a pagar e a receber com valor, vencimento, status e parceiro; dá para filtrar por período?"). '
            .'Ele procura os endpoints do ERP, amostra respostas reais e devolve paths, filtros que funcionam, nomes e tipos dos campos e rótulos prontos. '
            .'Use antes de escrever código que consome dados.';
    }

    public function handle(Request $request): Stringable|string
    {
        $question = trim((string) ($request['question'] ?? ''));

        if ($question === '') {
            return $this->json(['error' => 'Informe question: o que a tela precisa dos dados.']);
        }

        $this->run->step('InvestigateDataTool', 'Investigando os dados: '.mb_strimwidth($question, 0, 80, '…'));
        $response = (new ExploreDataSubagent)->prompt($question);
        $this->run->addSubagentUsage((int) $response->usage->promptTokens, (int) $response->usage->completionTokens);

        return trim((string) $response->text) ?: 'Não encontrei dados para isso.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'question' => $schema->string()->description('O que a tela precisa dos dados, em linguagem de negócio.')->required(),
        ];
    }
}
