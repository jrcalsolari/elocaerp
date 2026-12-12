<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Reports\ReportRunner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class RunReportTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ReportRunner $runner,
    ) {}

    public function description(): Stringable|string
    {
        return 'Executa um relatório do catálogo (ListReportsTool) e retorna colunas + linhas (máx. 50). '
            .'Use para análises tabulares pré-definidas que não têm tool dedicada no ERP. '
            .'Retorno: { report_id, columns[], rows[], truncated }. Em erro: { error }. '
            .'Parâmetro filters depende do relatório — consulte documentação ou experimente objeto vazio {}.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('import_export.manage')) {
            return $error;
        }

        $reportId = (string) $request->string('report_id');

        try {
            $result = $this->runner->run($reportId, (array) ($request['filters'] ?? []));
        } catch (\Throwable $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        $rows = array_slice($result->rows ?? [], 0, 50);

        return $this->json([
            'report_id' => $reportId,
            'columns' => $result->columns ?? [],
            'rows' => $rows,
            'truncated' => count($result->rows ?? []) > 50,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'report_id' => $schema->string()->description('ID do relatório obtido em ListReportsTool (ex.: slug do relatório).')->required(),
            'filters' => $schema->object()->description('Filtros específicos do relatório (objeto JSON). Use {} se não souber filtros disponíveis.'),
        ];
    }
}
