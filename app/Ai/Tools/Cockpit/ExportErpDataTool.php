<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\ErpDataQuery\BusinessQueryService;
use App\Ai\Support\ErpDataQuery\ErpDataQueryException;
use App\Ai\Support\ErpDataQuery\ErpDataQueryRunner;
use App\Ai\Support\Exports\AiExportStore;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Reports\ReportCatalog;
use App\Reports\ReportRunner;
use App\Support\Export\TabularExportData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Gera um arquivo (Excel, CSV ou PDF) com dados do ERP e devolve o link de download.
 *
 * Fontes: consulta de negócio (mesmo catálogo da QueryBusinessDataTool), relatório pronto do
 * catálogo de relatórios ou consulta livre estruturada. O link vai para a tela como botão
 * (metadata.attachments da mensagem); a GIA não precisa ler a URL.
 */
class ExportErpDataTool implements Tool
{
    use AuthorizesErpTool;

    private const BUSINESS_KEYS = ['entity', 'measures', 'group_by', 'filters', 'segments', 'from', 'to', 'date_field', 'order', 'mode', 'fields', 'order_by'];

    public function __construct(
        private readonly BusinessQueryService $business,
        private readonly ErpDataQueryRunner $erpQuery,
        private readonly ReportRunner $reports,
        private readonly AiExportStore $store,
    ) {}

    public function description(): Stringable|string
    {
        return 'Gera arquivo para baixar (Excel xlsx — padrão —, CSV ou PDF) com dados do ERP e devolve o link. '
            .'Use quando o usuário pedir planilha, Excel, arquivo, exportar, baixar ou "me manda isso". '
            .'Fonte 1 (padrão): os mesmos parâmetros da QueryBusinessDataTool (entity, filters, segments, from, to, group_by, measures, mode, fields); '
            .'sem group_by exporta a lista de registros (mode=list) com todos os registros até '.$this->store->maxRows().'. '
            .'Fonte 2: report_id (+ report_filters) para exportar um relatório pronto (ListReportsTool). '
            .'Fonte 3: erp_query com a especificação da QueryErpDataTool. '
            .'O botão de download aparece sozinho na tela: diga apenas que o arquivo está pronto e quantas linhas tem; nunca leia nem escreva a URL.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('cockpit.view')) {
            return $error;
        }

        $format = strtolower((string) ($request['format'] ?? 'xlsx'));

        if (! isset(AiExportStore::FORMATS[$format])) {
            return $this->json(['error' => 'Formato inválido. Opções: xlsx, csv, pdf.']);
        }

        try {
            $data = match (true) {
                filled($request['report_id'] ?? null) => $this->fromReport($request),
                is_array($request['erp_query'] ?? null) => $this->fromErpQuery((array) $request['erp_query'], $request),
                default => $this->fromBusiness($request),
            };

            if ($data instanceof Stringable || is_string($data)) {
                return $data;
            }

            if ($data->rows === []) {
                return $this->json(['error' => 'A consulta não retornou registros; nada para exportar. Revise filtros e período.']);
            }

            $file = $this->store->store($data, $format);
        } catch (ErpDataQueryException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->json(['error' => 'Não foi possível gerar o arquivo: '.$exception->getMessage()]);
        }

        return $this->json([
            'file' => Str::upper($format).' "'.$data->title.'" com '.$file['rows'].' linha(s) pronto.',
            'rows' => $file['rows'],
            'truncated' => $file['rows'] >= $this->store->maxRows(),
            'attachment' => [
                'type' => 'download',
                'label' => $data->title,
                'url' => $file['url'],
                'filename' => $file['filename'],
                'format' => $format,
                'rows' => $file['rows'],
                'expires_at' => $file['expires_at'],
            ],
            'instructions' => 'O botão de download já aparece na tela. Não leia a URL. O link vale por alguns minutos.',
        ]);
    }

    private function fromBusiness(Request $request): TabularExportData
    {
        $input = array_intersect_key($request->all(), array_flip(self::BUSINESS_KEYS));

        if (empty($input['group_by']) && empty($input['mode'])) {
            $input['mode'] = 'list';
        }

        $input['limit'] = $this->store->maxRows();
        $result = $this->withExportLimit(fn () => $this->business->run($input, $this->user()));
        $entity = $this->business->entities()[$input['entity'] ?? ''] ?? [];
        $labels = $this->labelsFor($entity);
        $keys = $result['columns'] ?? ($result['rows'] === [] ? [] : array_keys($result['rows'][0]));

        return new TabularExportData(
            title: (string) ($request['title'] ?? '') ?: (string) ($entity['label'] ?? 'Dados do ERP'),
            columns: array_map(fn (string $key) => ['key' => $key, 'label' => $labels[$key] ?? Str::ucfirst(str_replace('_', ' ', $key))], $keys),
            rows: $result['rows'],
        );
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function fromErpQuery(array $spec, Request $request): TabularExportData
    {
        $spec['limit'] = $this->store->maxRows();
        $result = $this->withExportLimit(fn () => $this->erpQuery->run($spec, $this->user()));

        return new TabularExportData(
            title: (string) ($request['title'] ?? '') ?: 'Consulta do ERP',
            columns: array_map(fn (string $key) => ['key' => $key, 'label' => Str::ucfirst(str_replace('_', ' ', $key))], $result['columns']),
            rows: $result['rows'],
        );
    }

    private function fromReport(Request $request): TabularExportData|string
    {
        if ($error = $this->checkPermission('platform.report_hub.view')) {
            return $error;
        }

        $reportId = (string) $request['report_id'];
        $definition = ReportCatalog::find($reportId);

        if ($definition === null || ! in_array($definition->hub, ReportCatalog::hubKeysForCompany(), true)) {
            return $this->json(['error' => 'Relatório não encontrado. Consulte ListReportsTool para o report_id correto.']);
        }

        $result = $this->reports->run($reportId, (array) ($request['report_filters'] ?? []));
        $data = TabularExportData::fromReportResult($result);

        if (filled($request['title'] ?? null)) {
            $data->title = (string) $request['title'];
        }

        return $data;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withExportLimit(callable $callback): mixed
    {
        $previous = config('ai_data_query.limits.max_rows');
        config(['ai_data_query.limits.max_rows' => $this->store->maxRows()]);

        try {
            return $callback();
        } finally {
            config(['ai_data_query.limits.max_rows' => $previous]);
        }
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array<string, string>
     */
    private function labelsFor(array $entity): array
    {
        $labels = [];

        foreach (['columns', 'dimensions', 'measures'] as $group) {
            foreach ((array) ($entity[$group] ?? []) as $key => $definition) {
                $labels[$key] = (string) ($definition['label'] ?? $key);
            }
        }

        foreach ((array) config('ai_semantic.time_dimensions', []) as $key => $definition) {
            $labels[$key] = (string) ($definition['label'] ?? $key);
        }

        return $labels;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'format' => $schema->string()->enum(array_keys(AiExportStore::FORMATS))->description('xlsx (padrão, Excel), csv ou pdf (até 8 colunas).'),
            'title' => $schema->string()->description('Título do arquivo/planilha, ex.: "Chamados com SLA violado".'),
            'entity' => $schema->string()->enum(array_keys($this->business->entities()))->description('Fonte 1: entidade do catálogo (igual à QueryBusinessDataTool).'),
            'mode' => $schema->string()->enum(['aggregate', 'list'])->description('list (padrão sem group_by): registros. aggregate: totais agrupados.'),
            'fields' => $schema->array()->items($schema->string())->description('Colunas da lista (padrão: campos principais da entidade).'),
            'measures' => $schema->array()->items($schema->string())->description('Medidas (modo aggregate).'),
            'group_by' => $schema->array()->items($schema->string())->description('Dimensões de agrupamento (modo aggregate).'),
            'filters' => $schema->array()
                ->description('Filtros por dimensão com valores em linguagem natural.')
                ->items($schema->object([
                    'dimension' => $schema->string(),
                    'values' => $schema->array()->items($schema->string()),
                    'exclude' => $schema->boolean()->nullable(),
                ])),
            'segments' => $schema->array()->items($schema->string())->description('Filtros prontos da entidade (ex.: sla_violado, vencidos).'),
            'from' => $schema->string()->description('Início do período (YYYY-MM-DD).'),
            'to' => $schema->string()->description('Fim do período (YYYY-MM-DD), inclusive.'),
            'date_field' => $schema->string()->description('Qual data usar no período, quando houver mais de uma.'),
            'order' => $schema->string()->enum(['desc', 'asc']),
            'order_by' => $schema->string()->description('Campo para ordenar a lista.'),
            'report_id' => $schema->string()->description('Fonte 2: id de um relatório pronto (ListReportsTool).'),
            'report_filters' => $schema->object()->description('Filtros do relatório: date_from, date_to (YYYY-MM-DD), status[], branch_ids[], partner_id, product_id, columns[].'),
            'erp_query' => $schema->object()->description('Fonte 3: especificação completa da QueryErpDataTool (table, joins, filters, group_by, aggregates, order_by).'),
        ];
    }
}
