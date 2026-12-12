<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\ErpDataQuery\ErpDataQueryException;
use App\Ai\Support\ErpDataQuery\ErpDataQueryRunner;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryErpDataTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ErpDataQueryRunner $runner,
    ) {}

    public function description(): Stringable|string
    {
        return 'Consulta ad hoc somente leitura sobre qualquer dado do ERP: contagens, somas, médias, rankings, agrupamentos e cruzamentos entre entidades. '
            .'Use quando nenhuma tool específica responde a pergunta. Antes, veja tabelas, colunas e relações com GetErpSchemaTool. '
            .'Colunas sempre no formato tabela.coluna. Joins só seguem FKs reais (left_column de uma tabela já na consulta, right_column da nova). '
            .'Tabelas discriminadas exigem filtro type: commercial_documents (ticket=chamado, sale, rental, quotation, service_order, purchase_order…), '
            .'financial_titles (receivable, payable), fiscal_documents (nfe, nfse…). '
            .'Cliente de um documento comercial: join commercial_document_parties (commercial_document_id) com filtro role in [customer, client] e depois partners. '
            .'Exemplo (chamados por cliente): {"table":"commercial_documents","joins":[{"table":"commercial_document_parties","left_column":"commercial_documents.id","right_column":"commercial_document_parties.commercial_document_id"},'
            .'{"table":"partners","left_column":"commercial_document_parties.partner_id","right_column":"partners.id"}],'
            .'"filters":[{"column":"commercial_documents.type","op":"=","value":"ticket"},{"column":"commercial_document_parties.role","op":"in","values":["customer","client"]}],'
            .'"group_by":[{"column":"partners.name"}],"aggregates":[{"fn":"count","alias":"chamados"}],"limit":20}. '
            .'Para usar a mesma tabela duas vezes (ex.: cliente e vendedor), dê um alias ao join (ex.: "alias":"vendedor") e referencie vendedor.name. '
            .'Retorno: { columns, rows, row_count, truncated }. Se truncated=true, há mais linhas além do limite.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('cockpit.view')) {
            return $error;
        }

        try {
            return $this->json($this->runner->run($request->all(), $this->user()));
        } catch (ErpDataQueryException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'table' => $schema->string()->description('Tabela principal (ex.: commercial_documents, partners, financial_titles, products).')->required(),
            'joins' => $schema->array()
                ->description('Joins por FK, em ordem. kind: inner (padrão) ou left. alias permite juntar a mesma tabela mais de uma vez (use o alias no lugar do nome da tabela nas colunas).')
                ->items($schema->object([
                    'table' => $schema->string(),
                    'alias' => $schema->string()->nullable(),
                    'left_column' => $schema->string(),
                    'right_column' => $schema->string(),
                    'kind' => $schema->string()->enum(['inner', 'left'])->nullable(),
                ])),
            'filters' => $schema->array()
                ->description('Filtros (AND). op: =, !=, >, >=, <, <=, in, not_in, like, between, is_null, not_null. Use values para in/not_in/between (between: [início, fim]). Datas em YYYY-MM-DD.')
                ->items($schema->object([
                    'column' => $schema->string(),
                    'op' => $schema->string(),
                    'value' => $schema->string()->nullable(),
                    'values' => $schema->array()->items($schema->string())->nullable(),
                ])),
            'group_by' => $schema->array()
                ->description('Colunas de agrupamento. bucket (day, week, month, year) agrupa colunas de data por período.')
                ->items($schema->object([
                    'column' => $schema->string(),
                    'bucket' => $schema->string()->enum(['day', 'week', 'month', 'year'])->nullable(),
                    'alias' => $schema->string()->nullable(),
                ])),
            'aggregates' => $schema->array()
                ->description('fn: count (sem coluna = contar linhas), count_distinct, sum, avg, min, max. minus: coluna subtraída antes de agregar (ex.: column=financial_titles.amount, minus=financial_titles.paid_amount = saldo).')
                ->items($schema->object([
                    'fn' => $schema->string()->enum(['count', 'count_distinct', 'sum', 'avg', 'min', 'max']),
                    'column' => $schema->string()->nullable(),
                    'minus' => $schema->string()->nullable(),
                    'alias' => $schema->string()->nullable(),
                ])),
            'select' => $schema->array()
                ->description('Colunas a listar quando não há agrupamento (tabela.coluna).')
                ->items($schema->string()),
            'having' => $schema->array()
                ->description('Filtro sobre agregações, pelo alias (ex.: chamados > 5).')
                ->items($schema->object([
                    'alias' => $schema->string(),
                    'op' => $schema->string(),
                    'value' => $schema->string(),
                ])),
            'order_by' => $schema->array()
                ->description('Ordenação por alias ou tabela.coluna. Padrão: primeira agregação, decrescente.')
                ->items($schema->object([
                    'by' => $schema->string(),
                    'direction' => $schema->string()->enum(['asc', 'desc'])->nullable(),
                ])),
            'limit' => $schema->integer()->description('Máximo de linhas (padrão 50, teto 200).'),
        ];
    }
}
