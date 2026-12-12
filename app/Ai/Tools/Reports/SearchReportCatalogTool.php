<?php

namespace App\Ai\Tools\Reports;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Reports\ReportCatalog;
use App\Reports\ReportDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Busca no catálogo de relatórios do hub (só os hubs dos módulos contratados) para indicar o relatório certo.
 */
class SearchReportCatalogTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca relatórios do hub por assunto (ex.: "inadimplência", "estoque parado", "comissão"). '
            .'Devolve id, nome, descrição e hub dos mais aderentes. Use antes de indicar ou abrir um relatório; nunca invente relatórios.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('platform.report_hub.view')) {
            return $error;
        }

        $hubs = ReportCatalog::hubKeysForCompany();
        $hub = trim((string) $request->string('hub'));
        $terms = collect(preg_split('/\s+/', Str::lower(Str::ascii((string) $request->string('query')))))
            ->filter(fn (string $term) => mb_strlen($term) >= 3)
            ->map(fn (string $term) => mb_strlen($term) > 6 ? mb_substr($term, 0, 5) : $term)
            ->values();

        $reports = collect(ReportCatalog::all())
            ->filter(fn (ReportDefinition $report) => in_array($report->hub, $hubs, true) && ($hub === '' || $report->hub === $hub))
            ->map(function (ReportDefinition $report) use ($terms): array {
                $label = Str::lower(Str::ascii($report->label));
                $text = $label.' '.Str::lower(Str::ascii($report->description));
                $score = $terms->sum(fn (string $term) => (str_contains($label, $term) ? 3 : 0) + (str_contains($text, $term) ? 1 : 0));

                return ['score' => $score, 'id' => $report->id, 'label' => $report->label, 'description' => $report->description, 'hub' => $report->hub];
            })
            ->when($terms->isNotEmpty(), fn ($items) => $items->filter(fn (array $item) => $item['score'] > 0))
            ->sortByDesc('score')
            ->take(8)
            ->map(fn (array $item) => collect($item)->except('score')->all())
            ->values()
            ->all();

        return $this->json(['hubs' => $hubs, 'reports' => $reports]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Assunto do relatório em poucas palavras')->required(),
            'hub' => $schema->string()->description('Opcional: cadastros, financeiro, contratos, vendas, os, campo, estoque, fiscal, atendimentos, logs'),
        ];
    }
}
