<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Reports\ReportCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListReportsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Catálogo de relatórios disponíveis no ERP agrupados por hub (cadastros, financeiro, vendas, etc.). '
            .'Use antes de RunReportTool para descobrir report_id válido. '
            .'Retorno: { reports: [{ id, label, hub }] }. Não executa o relatório — apenas lista.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('import_export.manage')) {
            return $error;
        }

        $hub = $request->has('hub') ? (string) $request->string('hub') : null;

        $reports = $hub
            ? ReportCatalog::forHub($hub)
            : ReportCatalog::all();

        $availableHubs = ReportCatalog::hubKeysForCompany();

        return $this->json([
            'reports' => collect($reports)
                ->filter(fn ($report) => in_array($report->hub, $availableHubs, true))
                ->map(fn ($report) => [
                    'id' => $report->id,
                    'label' => $report->label,
                    'hub' => $report->hub,
                ])->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'hub' => $schema->string()->description('Filtra por hub: cadastros, financeiro, vendas, locacao, operacao, fiscal, etc. Omita para listar todos.'),
        ];
    }
}
