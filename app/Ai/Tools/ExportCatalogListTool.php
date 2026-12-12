<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Export\CatalogListExportService;
use App\Support\Export\CatalogListExportRegistry;
use App\Support\Export\ExportColumnResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ExportCatalogListTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        $max = (int) config('catalog_export.pdf_max_columns', 8);

        return 'Gera arquivo Excel, PDF, CSV ou TXT do cadastro atual. '
            .'SEMPRE use esta tool — nunca invente caminhos sandbox:/tmp ou file://. '
            .'Por padrão usa visible_columns do contexto (mesmas colunas visíveis no picker Colunas da tela). '
            .'Se columns estiver vazio, all_columns=false e não houver visible_columns, retorna needs_columns. '
            .'Quando o usuário disser sim/todas/todas as colunas: all_columns=true OU columns com as keys (name, email…). '
            .'Aceita rótulos em português (Nome, E-mail) — a tool converte para keys. '
            ."PDF aceita no máximo {$max} colunas. "
            .'Sem search/tql informados, exporta TODO o cadastro; com filtros, exporta só o filtrado. '
            .'Sucesso: download_url + ui_actions.offer_download para o cartão de download no chat.';
    }

    public function handle(Request $request): Stringable|string
    {
        $registry = app(CatalogListExportRegistry::class);
        $resolved = $registry->resolveFromContext($this->context);

        if ($resolved === null) {
            return $this->json(['error' => 'Exportação não disponível nesta tela.']);
        }

        $handler = $resolved['handler'];
        $format = strtolower(trim((string) $request->string('format', 'xlsx')));
        $allColumns = $request->boolean('all_columns');
        $requestedColumns = (array) ($request['columns'] ?? []);
        $requestedColumns = array_values(array_filter(array_map('strval', $requestedColumns)));

        $resolver = app(ExportColumnResolver::class);
        $columns = $resolver->resolve(
            $handler->availableColumns(),
            $requestedColumns,
            $allColumns,
        );

        if ($columns === [] && ! $allColumns && $requestedColumns === []) {
            $visibleFromScreen = $this->context->visibleExportColumns();

            if ($visibleFromScreen !== []) {
                $columns = $resolver->resolve(
                    $handler->availableColumns(),
                    $visibleFromScreen,
                );
            }
        }

        $search = trim((string) $request->string('search'));
        $tql = trim((string) $request->string('tql'));
        $applyFilters = $search !== '' || $tql !== '';

        $service = app(CatalogListExportService::class);

        if ($columns === []) {
            return $this->json($service->buildDownloadPayload(
                $handler,
                $resolved['export_route'],
                $format,
                [],
            ));
        }

        return $this->json($service->buildDownloadPayload(
            $handler,
            $resolved['export_route'],
            $format,
            $columns,
            $applyFilters ? $search : null,
            $applyFilters ? $tql : null,
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'format' => $schema->string()->description('Formato: xlsx, csv, txt ou pdf.')->required(),
            'columns' => $schema->array()->description('Chaves ou rótulos das colunas. Use all_columns=true para sim/todas/todas as colunas.'),
            'all_columns' => $schema->boolean()->description('true quando o usuário confirmar sim/todas/todas as colunas/opções listadas.'),
            'search' => $schema->string()->description('Filtro de busca (opcional). Só use se o usuário pedir filtro.'),
            'tql' => $schema->string()->description('Filtro TQL (opcional). Só use se o usuário pedir filtro.'),
        ];
    }
}
