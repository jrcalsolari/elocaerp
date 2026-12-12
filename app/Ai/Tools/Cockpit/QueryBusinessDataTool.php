<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\ErpDataQuery\BusinessQueryService;
use App\Ai\Support\ErpDataQuery\ErpDataQueryException;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryBusinessDataTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly BusinessQueryService $service,
    ) {}

    public function description(): Stringable|string
    {
        $lines = [];

        foreach ($this->service->entities() as $key => $entity) {
            $parts = [
                'medidas: '.implode(', ', array_map(fn (string $key, array $measure) => "{$key} ({$measure['label']})", array_keys((array) $entity['measures']), (array) $entity['measures'])),
                'dimensões: '.implode(', ', array_keys((array) ($entity['dimensions'] ?? []))).(isset($entity['date']) ? ', dia, semana, mes, ano' : ''),
            ];

            if (! empty($entity['segments'])) {
                $parts[] = 'segmentos: '.implode(', ', array_keys($entity['segments']));
            }

            if (! empty($entity['list'])) {
                $parts[] = 'campos (mode=list): '.implode(', ', array_unique([...array_keys((array) ($entity['columns'] ?? [])), ...array_keys((array) ($entity['dimensions'] ?? []))]));
            }

            if (! empty($entity['dates'])) {
                $parts[] = 'date_field: '.implode(', ', array_keys($entity['dates']));
            }

            $lines[] = "- {$key} ({$entity['label']}): ".implode('; ', $parts);
        }

        return 'PRIMEIRA ESCOLHA para qualquer pergunta de dados do ERP: quantidades, totais, médias, rankings e agrupamentos '
            .'("chamados abertos por cliente", "vendas por mês", "top 5 fornecedores", "títulos vencidos por cliente", "estoque por depósito"). '
            .'Você escolhe a entidade, medidas, dimensões (group_by), filtros por dimensão, segmentos e período; o sistema monta a consulta, resolve status e códigos e aplica permissões. '
            .'Filtros usam os valores como o usuário fala (ex.: {"dimension":"status","values":["aberto"]}, {"dimension":"cliente","values":["Silva"]}); não traduza para códigos. '
            .'Sem group_by retorna só o total. Período: from/to em YYYY-MM-DD. '
            .'mode=list devolve registros individuais (quais são, liste, mostre, detalhes, dados de um cliente/chamado) com total_records; fields opcional escolhe as colunas. '
            .'Para um registro específico, filtre pela dimensão numero (documentos) ou nome (cadastros). '
            .'Retorno: { interpretation, rows, totals, row_count, truncated }. Use interpretation para dizer ao usuário o que foi considerado. '
            .'Se a pergunta não couber neste catálogo, use GetErpSchemaTool + QueryErpDataTool. '
            ."Catálogo:\n".implode("\n", $lines);
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('cockpit.view')) {
            return $error;
        }

        try {
            return $this->json($this->service->run($request->all(), $this->user()));
        } catch (ErpDataQueryException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity' => $schema->string()->enum(array_keys($this->service->entities()))->description('Conceito de negócio a consultar.')->required(),
            'measures' => $schema->array()->items($schema->string())->description('Medidas (padrão: quantidade).'),
            'group_by' => $schema->array()->items($schema->string())->description('Dimensões de agrupamento, ex.: ["cliente"], ["mes"], ["vendedor","status"].'),
            'filters' => $schema->array()
                ->description('Filtros por dimensão com valores em linguagem natural. exclude=true para "exceto".')
                ->items($schema->object([
                    'dimension' => $schema->string(),
                    'values' => $schema->array()->items($schema->string()),
                    'exclude' => $schema->boolean()->nullable(),
                ])),
            'segments' => $schema->array()->items($schema->string())->description('Filtros prontos da entidade, ex.: ["vencidos"], ["em_aberto"].'),
            'from' => $schema->string()->description('Início do período (YYYY-MM-DD), aplicado à data da entidade.'),
            'to' => $schema->string()->description('Fim do período (YYYY-MM-DD), inclusive.'),
            'date_field' => $schema->string()->description('Qual data usar no período/agrupamento temporal, quando a entidade tiver mais de uma (ex.: vencimento, emissao).'),
            'order' => $schema->string()->enum(['desc', 'asc'])->description('Ordem pela primeira medida (padrão desc; com mes/dia/ano, ordem cronológica).'),
            'mode' => $schema->string()->enum(['aggregate', 'list'])->description('aggregate (padrão): contagens/totais. list: registros individuais.'),
            'fields' => $schema->array()->items($schema->string())->description('Só com mode=list: campos a mostrar (padrão: campos principais da entidade).'),
            'order_by' => $schema->string()->description('Só com mode=list: campo para ordenar (padrão: data mais recente).'),
            'limit' => $schema->integer()->description('Máximo de linhas (aggregate: padrão 50; list: padrão 20; teto 200).'),
        ];
    }
}
