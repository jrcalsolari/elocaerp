<?php

namespace App\Http\Controllers\Financial;

use App\Http\Controllers\Controller;
use App\Services\Financial\CashFlowDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashFlowController extends Controller
{
    public const VIEW_MODES = [
        'provisionado' => 'Provisionado',
        'realizado' => 'Realizado',
        'entradas_provisionadas' => 'A receber em aberto',
        'saidas_provisionadas' => 'A pagar em aberto',
        'consolidado' => 'Consolidado',
    ];

    public function index(Request $request, CashFlowDashboardService $dashboard): Response
    {
        $view = $request->query('view', 'consolidado');

        if (! array_key_exists($view, self::VIEW_MODES)) {
            $view = 'consolidado';
        }

        $input = $this->input($request, $view);

        return Inertia::render('Financial/CashFlow/Index', [
            'dashboard' => $dashboard->present($input),
            'viewModes' => self::VIEW_MODES,
            'currentView' => $view,
            'exportHref' => route('financial.cash-flow.export', array_filter(
                $input,
                fn ($value) => filled($value),
            )),
        ]);
    }

    public function export(Request $request, CashFlowDashboardService $dashboard): StreamedResponse
    {
        $rows = $dashboard->exportRows($this->input($request, $request->query('view', 'consolidado')));
        $filename = 'fluxo-caixa-'.$request->query('month', now()->format('Y-m')).'.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['Data', 'Descrição', 'Categoria', 'Conta bancária', 'Tipo', 'Valor', 'Saldo acumulado'], ';');

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['date'],
                    $row['description'],
                    $row['category'],
                    $row['account'],
                    $row['type_label'],
                    number_format((float) $row['amount'], 2, ',', '.'),
                    number_format((float) $row['balance'], 2, ',', '.'),
                ], ';');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(Request $request, string $view): array
    {
        $scenario = $request->query('scenario');

        if (! in_array($scenario, ['realizado', 'projetado'], true)) {
            $scenario = match ($view) {
                'provisionado', 'entradas_provisionadas', 'saidas_provisionadas' => 'projetado',
                default => 'realizado',
            };
        }

        return [
            'month' => $request->query('month'),
            'scenario' => $scenario,
            'financial_account_id' => $request->query('financial_account_id'),
            'branch_id' => $request->query('branch_id'),
            'cost_center_id' => $request->query('cost_center_id'),
        ];
    }
}
