<?php

namespace App\Ai\Tools\Reports;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Reports\ReportCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Abre um relatório do catálogo na própria tela do hub (só navegação; não grava nada).
 */
class OpenReportTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Abre na tela o relatório indicado (id vindo de SearchReportCatalogTool). Use quando o usuário pedir para ver ou abrir.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('platform.report_hub.view')) {
            return $error;
        }

        $report = ReportCatalog::find((string) $request->string('report_id'));

        if ($report === null || ! in_array($report->hub, ReportCatalog::hubKeysForCompany(), true)) {
            return $this->json(['error' => 'Relatório não encontrado para esta empresa. Use SearchReportCatalogTool.']);
        }

        return $this->json([
            'success' => true,
            'report' => ['id' => $report->id, 'label' => $report->label, 'hub' => $report->hub],
            'ui_actions' => [['type' => 'open_record', 'report_id' => $report->id, 'label' => $report->label]],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'report_id' => $schema->string()->description('Id do relatório no catálogo')->required(),
        ];
    }
}
