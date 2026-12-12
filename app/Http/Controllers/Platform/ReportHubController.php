<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Reports\ReportCatalog;
use App\Reports\ReportDefinition;
use App\Reports\ReportExcelExporter;
use App\Reports\ReportPdfExporter;
use App\Reports\ReportRunner;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Reports\Support\ReportFilterSchema;
use App\Support\Export\TabularFileWriter;
use App\Support\Onboarding\CompanyModules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportHubController extends Controller
{
    public function __construct(
        private readonly ReportRunner $runner,
        private readonly ReportExcelExporter $excelExporter,
        private readonly ReportPdfExporter $pdfExporter,
    ) {}

    /**
     * Hubs dos módulos contratados pela empresa (resolvido por requisição, com tenant já inicializado).
     *
     * @return array<int, string>
     */
    private function hubs(): array
    {
        return ReportCatalog::hubKeysForCompany();
    }

    public function index(Request $request): Response
    {
        $hubs = $this->hubs();
        $hubReports = collect($hubs)
            ->mapWithKeys(fn (string $hub) => [$hub => $this->reportsForHub($hub)])
            ->all();

        $initialHub = $request->query('hub');
        if (! is_string($initialHub) || ! in_array($initialHub, $hubs, true)) {
            $initialHub = null;
        }

        return Inertia::render('Platform/ReportHub/Index', [
            'hubs' => $hubs,
            'hubReports' => $hubReports,
            'initialHub' => $initialHub,
            'initialReportId' => $request->query('report'),
            'modalProps' => $this->resolveModalProps($request),
        ]);
    }

    public function show(string $hub): RedirectResponse
    {
        abort_unless(in_array($hub, $this->hubs(), true), 404);

        return redirect()->route('platform.report-hub.index');
    }

    public function run(Request $request, string $reportId): RedirectResponse
    {
        ReportCatalog::findOrFail($reportId);

        return redirect()->route('platform.report-hub.index');
    }

    public function export(Request $request, string $reportId): StreamedResponse|HttpResponse
    {
        $definition = ReportCatalog::findOrFail($reportId);
        $filters = $this->prepareFilters($definition, ReportFilters::forExport(ReportFilters::fromRequest($request)));
        $format = $request->query('format', 'xlsx');

        if ($format === 'pdf' && ($filters['columns'] ?? []) === []) {
            $filters['columns'] = $this->defaultPdfColumnKeys($definition);
        }

        $result = $this->runner->run($reportId, $filters);

        $slug = str_replace('.', '-', $reportId);
        $date = now()->format('Y-m-d');

        if ($format === 'pdf') {
            $columnCount = count($result->columns);
            try {
                app(TabularFileWriter::class)->validatePdfColumns($columnCount);
            } catch (InvalidArgumentException $exception) {
                abort(422, $exception->getMessage());
            }

            $inline = filter_var($request->query('embed'), FILTER_VALIDATE_BOOLEAN);

            return $this->pdfExporter->download($result, "relatorio-{$slug}-{$date}.pdf", $inline);
        }

        return $this->excelExporter->download($result, "relatorio-{$slug}-{$date}.xlsx");
    }

    public function print(Request $request, string $reportId): View
    {
        $definition = ReportCatalog::findOrFail($reportId);
        $filters = $this->prepareFilters($definition, ReportFilters::forExport(ReportFilters::fromRequest($request)));
        $result = $this->runner->run($reportId, $filters);

        $columnCount = count($result->columns);
        $landscape = $columnCount > 5;

        return view('reports.print', [
            'title' => $result->label,
            'result' => $result,
            'filters' => $filters,
            'generatedAt' => now()->format('d/m/Y H:i'),
            'columnCount' => $columnCount,
            'landscape' => $landscape,
            'tableFontSize' => match (true) {
                $columnCount > 14 => '7px',
                $columnCount > 10 => '8px',
                $columnCount > 7 => '9px',
                default => '11px',
            },
            'tableHeaderFontSize' => match (true) {
                $columnCount > 14 => '6px',
                $columnCount > 10 => '7px',
                $columnCount > 7 => '8px',
                default => '10px',
            },
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function reportsForHub(string $hub): array
    {
        $catalog = collect(ReportCatalog::forHub($hub))
            ->map(fn (ReportDefinition $definition) => [
                'id' => $definition->id,
                'label' => $definition->label,
                'description' => $definition->description,
            ])
            ->values();

        $shortcuts = collect(ReportCatalog::hubShortcuts()[$hub] ?? [])
            ->filter(fn (array $shortcut) => CompanyModules::routeAllowed($shortcut['routeName']))
            ->map(fn (array $shortcut) => [
                'id' => $shortcut['id'],
                'label' => $shortcut['label'],
                'description' => $shortcut['description'],
                'icon' => $shortcut['icon'],
                'routeName' => $shortcut['routeName'],
            ]);

        return $catalog->concat($shortcuts)->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveModalProps(Request $request): ?array
    {
        if ($request->input('_modal') !== 'report') {
            return null;
        }

        $reportId = $request->input('_record');

        if (! is_string($reportId)) {
            return null;
        }

        $definition = ReportCatalog::find($reportId);

        if ($definition === null) {
            return [
                'type' => 'report',
                'record' => ['id' => $reportId],
                'error' => 'Relatório não encontrado. Use o catálogo do hub para abrir um relatório válido.',
            ];
        }

        $filters = $this->prepareFilters($definition, ReportFilters::fromRequest($request));
        $result = $this->runner->run($reportId, $filters);

        $schema = ReportFilterSchema::forDefinition($definition);

        return [
            'type' => 'report',
            'record' => ['id' => $reportId],
            'hub' => $definition->hub,
            'hubLabel' => ReportFilterSchema::hubLabel($definition->hub),
            'report' => $result->toArray(),
            'filters' => $filters,
            'filterKind' => ReportCatalog::filterKind($definition),
            'searchFilterKey' => ReportCatalog::searchFilterKey($definition),
            'searchPlaceholder' => ReportCatalog::searchPlaceholder($definition),
            'tqlSchema' => $schema['tqlSchema'],
            'fieldLabels' => $schema['fieldLabels'],
            'filterPresetKey' => $reportId,
            'pdfMaxColumns' => (int) config('catalog_export.pdf_max_columns', 8),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function prepareFilters(ReportDefinition $definition, array $filters): array
    {
        ReportFilters::applyDefaults($definition, $filters);

        if (ReportCatalog::filterKind($definition) !== 'birth_month') {
            unset($filters['birth_month']);
        }

        if (! ReportCatalog::usesPeriodFilter($definition)) {
            unset($filters['date_from'], $filters['date_to']);
        }

        return $filters;
    }

    /**
     * @return list<string>
     */
    private function defaultPdfColumnKeys(ReportDefinition $definition): array
    {
        $max = (int) config('catalog_export.pdf_max_columns', 8);
        $catalog = ReportColumnRegistry::columnsFor($definition);
        $defaults = array_column(
            array_values(array_filter($catalog, fn (array $col) => ($col['default'] ?? false) === true)),
            'key',
        );

        if ($defaults === []) {
            $defaults = array_column($catalog, 'key');
        }

        return array_slice($defaults, 0, max(1, $max));
    }
}
