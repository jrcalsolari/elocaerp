<?php

namespace App\Ai\Support;

use App\Ai\Support\ScreenActions\ScreenAction;
use App\Ai\Support\ScreenActions\ScreenActionCatalog;
use App\Ai\Tools\ScreenActions\DescribeScreenActionTool;
use App\Ai\Tools\ScreenActions\ExecuteScreenActionTool;
use App\Ai\Tools\ScreenActions\LookupRecordsTool;
use Laravel\Ai\Contracts\Tool;

/**
 * Dá a qualquer copiloto de tela o poder de executar as ações da própria tela (com confirmação do usuário).
 * As ações são descobertas das rotas da tela em tempo de execução: o agente não carrega lista fixa de
 * ações, campos ou regras — descobre com DescribeScreenActionTool e resolve ids com LookupRecordsTool.
 */
trait HasScreenActionTools
{
    /**
     * @param  list<string>  $excludedActions  ações já cobertas por outras tools do agente
     * @return list<Tool>
     */
    protected function screenActionTools(AiAssistantContext $context, array $excludedActions = []): array
    {
        if ($this->discoveredScreenActions($context, $excludedActions) === []) {
            return [];
        }

        return [
            (new DescribeScreenActionTool($context))->withoutActions($excludedActions),
            (new LookupRecordsTool($context))->withoutActions($excludedActions),
            (new ExecuteScreenActionTool($context))->withoutActions($excludedActions),
        ];
    }

    /**
     * @param  list<string>  $excludedActions
     */
    protected function screenActionInstructions(AiAssistantContext $context, array $excludedActions = []): string
    {
        $actions = $this->discoveredScreenActions($context, $excludedActions);

        if ($actions === []) {
            return '';
        }

        $prefix = ScreenActionCatalog::screenPrefix($context->route) ?? '';
        $list = collect($actions)->map(function (ScreenAction $action) use ($prefix): string {
            $traits = array_filter([
                str_starts_with($action->routeName, $prefix) ? null : 'de outra tela, parte de um registro desta (informe-o no campo de relação)',
                $action->requiresRecord() ? 'sobre um registro' : 'sem registro',
                match ($action->payloadKind()) {
                    'declared' => 'com campos',
                    'undeclared' => 'campos livres',
                    default => 'sem campos',
                },
                $action->irreversible ? 'IRREVERSÍVEL' : null,
            ]);

            return "- {$action->routeName} (".implode(', ', $traits).')';
        })->join("\n");

        $record = $context->currentRecord();
        $recordLine = $record !== null
            ? "Registro aberto na tela agora: {$record['id']} — use-o como record_id quando o usuário disser \"este\", \"esta venda\" etc."
            : 'Nenhum registro aberto na tela: para agir sobre um registro, ache o id com as ferramentas de consulta ou LookupRecordsTool target=record.';

        $now = now()->locale('pt_BR');
        $today = $now->isoFormat('dddd, YYYY-MM-DD HH:mm').' ('.config('app.timezone').')';

        return <<<PROMPT

Ações que você executa nesta tela (descobertas das rotas da própria tela; rodam pelo mesmo caminho do botão, com confirmação do usuário):
{$list}
{$recordLine}
Agora é {$today}. Datas relativas ("amanhã", "sexta", "daqui a 30 dias", "às 9h"): NÃO calcule. Mande no campo a expressão em inglês e o sistema converte para a data exata (ex.: "tomorrow", "+30 days", "tomorrow +30 days", "next friday 09:00", "+3 days 14:00"). Datas absolutas: YYYY-MM-DD ou dd/mm/aaaa. No summary, descreva o período como o usuário disse (ex.: "de amanhã por 30 dias"), sem datas calculadas: o cartão mostra as datas convertidas.

Como executar uma ação:
A. Só execute quando o usuário pedir para FAZER algo. Pergunta, consulta ou análise não vira ação.
B. DescribeScreenActionTool(action, record_id) mostra os campos (obrigatórios, opções, relações) e, com registro, a situação atual e as transições disponíveis.
C. Campo com relation: pegue o id com LookupRecordsTool(action, field, query). Um candidato → use. Vários plausíveis → pergunte qual, mostrando as opções. Nenhum → avise. Nunca invente id.
   Isso vale para qualquer busca (inclusive do registro alvo): se mais de um registro bate com o que o usuário disse, pergunte qual antes de executar; nunca escolha por conta própria.
   Exceção: quando o próprio usuário delega a escolha ("escolha você", "qualquer disponível", "os primeiros livres"), use os primeiros candidatos que a busca devolver e cite-os no summary; o cartão é a confirmação.
   Campo opcional de relação dentro de items (ex.: um bem/equipamento): preencha só nos itens em que a ação exige (erro de validação daquele item diz quando); os demais itens continuam no payload, apenas sem esse campo.
D. Monte o payload com o que o usuário disse + os obrigatórios. Se faltar um obrigatório que só o usuário sabe, pergunte tudo de uma vez numa frase curta. Não pergunte opcionais nem peça "posso prosseguir?": a tela aplica os padrões (preço de tabela, depósito, datas) e o cartão já é a confirmação. Ação sem obrigatórios pendentes → vá direto ao passo E.
E. ExecuteScreenActionTool(action, record_id, payload, summary). Passe record_id explícito em ações sobre registro. Erro → se a mensagem indica o valor certo e ele cabe no que o usuário pediu (ex.: "disponível: 1" para "os itens que faltam"), corrija e chame de novo sem perguntar; senão pergunte só o que falta. Cartão criado → diga em uma frase o que será feito e peça para confirmar no cartão (nunca diga que já foi feito). Só fale em cartão se ExecuteScreenActionTool foi chamada nesta resposta.
   Itens de outro documento (ex.: "com todos os itens da locação"): leia o documento com as ferramentas de consulta e monte items a partir dele.
F. Ações IRREVERSÍVEIS (emissão fiscal, faturamento, cancelamento, exclusão, estorno) só com pedido explícito do usuário para aquele registro. Com o pedido explícito, chame ExecuteScreenActionTool na mesma resposta: o cartão já mostra o aviso de irreversível.
   Nunca peça confirmação pelo chat ("deseja prosseguir?", "posso continuar?") nem liste campos opcionais para o usuário escolher: a confirmação é sempre o cartão.
G. Duas ações dependentes (ex.: converter e depois faturar): proponha a primeira; após a confirmação o usuário pede a próxima.
H. Situações e opções: fale sempre o nome mostrado na tela (label), nunca a chave técnica.
PROMPT;
    }

    /**
     * @param  list<string>  $excludedActions
     * @return array<string, ScreenAction>
     */
    private function discoveredScreenActions(AiAssistantContext $context, array $excludedActions): array
    {
        return array_diff_key(
            app(ScreenActionCatalog::class)->forScreen($context->route),
            array_flip($excludedActions),
        );
    }
}
