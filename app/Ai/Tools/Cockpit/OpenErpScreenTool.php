<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\Knowledge\ErpKnowledgeBase;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\CommercialDocumentType;
use App\Reports\ReportCatalog;
use App\Services\Tql\SimpleFieldQlCompiler;
use App\Services\Tql\TqlException;
use App\Services\Tql\TqlLexer;
use App\Services\Tql\TqlParser;
use App\Support\Onboarding\CompanyModules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use ReflectionClass;
use Stringable;
use Throwable;

/**
 * Abre uma tela do ERP (com filtro TQL opcional) ou um relatório pronto com filtros.
 *
 * Só telas do menu lateral real, que a empresa contratou e que o usuário pode ver. O filtro é
 * validado com o mesmo parser TQL das listagens antes de ir para a tela. A abertura acontece
 * no navegador (metadata.attachments da mensagem → openTab).
 */
class OpenErpScreenTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ErpKnowledgeBase $knowledge,
    ) {}

    public function description(): Stringable|string
    {
        return 'Abre uma tela do ERP para o usuário, opcionalmente já filtrada, ou abre um relatório pronto com filtros. '
            .'Use quando ele pedir "abre/mostra na tela/me leva para/quero ver a tela de…" ou quiser ver a lista completa depois de uma resposta. '
            .'screen: nome ou caminho do menu (ex.: "Chamados", "Contas a receber", "Comercial › Locações"). '
            .'tql (opcional): filtro da listagem, ex.: status = "open" AND due_date < "2026-12-01"; se o filtro for inválido a resposta traz os campos e valores aceitos. '
            .'Relatório: report_id (ListReportsTool) + report_filters. Para baixar arquivo use ExportErpDataTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('cockpit.view')) {
            return $error;
        }

        if (filled($request['report_id'] ?? null)) {
            return $this->openReport((string) $request['report_id'], (array) ($request['report_filters'] ?? []));
        }

        $screen = trim((string) ($request['screen'] ?? ''));

        if ($screen === '') {
            return $this->json(['error' => 'Informe screen (tela do menu) ou report_id.']);
        }

        $item = $this->resolveScreen($screen);

        if ($item === null) {
            return $this->json([
                'error' => "Tela \"{$screen}\" não encontrada no menu.",
                'options' => array_column($this->visibleItems(), 'path'),
            ]);
        }

        if ($denied = $this->routeDenied($item['route'])) {
            return $denied;
        }

        $tql = trim((string) ($request['tql'] ?? ''));

        if ($tql !== '' && ($problem = $this->tqlProblem($item['route'], $tql)) !== null) {
            return $this->json($problem);
        }

        return $this->json([
            'opened' => $item['path'].($tql !== '' ? " (filtro: {$tql})" : ''),
            'attachment' => array_filter([
                'type' => 'open_screen',
                'label' => $item['label'],
                'path' => $item['path'],
                'route' => $item['route'],
                'icon' => $item['icon'],
                'params' => $tql !== '' ? ['tql' => $tql] : null,
            ], fn ($value) => $value !== null),
            'instructions' => 'A tela será aberta no navegador. Diga em uma frase o que foi aberto e com qual filtro.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function openReport(string $reportId, array $filters): string
    {
        if ($denied = $this->routeDenied('platform.report-hub.index')) {
            return $denied;
        }

        $definition = ReportCatalog::find($reportId);

        if ($definition === null || ! in_array($definition->hub, ReportCatalog::hubKeysForCompany(), true)) {
            return $this->json(['error' => 'Relatório não encontrado. Consulte ListReportsTool para o report_id correto.']);
        }

        $allowed = ['date_from', 'date_to', 'delivery_from', 'delivery_to', 'competence_from', 'competence_to', 'status', 'branch_ids', 'partner_id', 'product_id', 'service_id', 'columns'];

        return $this->json([
            'opened' => 'Relatório '.$definition->label,
            'attachment' => [
                'type' => 'open_report',
                'label' => $definition->label,
                'route' => 'platform.report-hub.index',
                'report_id' => $definition->id,
                'hub' => $definition->hub,
                'filters' => array_intersect_key($filters, array_flip($allowed)),
            ],
            'instructions' => 'O relatório será aberto no navegador com esses filtros. Diga em uma frase o que foi aberto.',
        ]);
    }

    /**
     * @return array{path: string, label: string, route: string, icon: string|null}|null
     */
    private function resolveScreen(string $screen): ?array
    {
        $items = $this->visibleItems();
        $wanted = $this->normalize($screen);

        foreach ($items as $item) {
            if ($item['route'] === $screen) {
                return $item;
            }
        }

        $scored = [];

        foreach ($items as $index => $item) {
            $label = $this->normalize($item['label']);
            $path = $this->normalize($item['path']);

            $score = match (true) {
                $path === $wanted => 100,
                $label === $wanted => 90,
                str_ends_with($path, $wanted) => 80,
                str_contains($path, $wanted) => 60,
                str_contains($wanted, $label) && strlen($label) >= 4 => 40 + strlen($label) / 10,
                default => 0,
            };

            if ($score > 0) {
                $scored[$index] = $score;
            }
        }

        if ($scored === []) {
            return null;
        }

        arsort($scored);

        return $items[array_key_first($scored)];
    }

    /**
     * @return list<array{path: string, label: string, route: string, icon: string|null}>
     */
    private function visibleItems(): array
    {
        return array_values(array_filter(
            $this->knowledge->menuItems(),
            fn (array $item) => Route::has($item['route']) && $this->routeDenied($item['route']) === null,
        ));
    }

    private function routeDenied(string $route): ?string
    {
        if (! CompanyModules::routeAllowed($route)) {
            return $this->json(['error' => 'Essa tela não faz parte dos módulos contratados pela empresa.']);
        }

        $permission = $this->routePermissions()[$route] ?? null;

        if ($permission !== null && ($error = $this->checkPermission($permission))) {
            return $error;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function routePermissions(): array
    {
        static $map = null;

        return $map ??= (array) require app_path('Authorization/generated/route_permissions.php');
    }

    /**
     * Valida o TQL contra os campos da listagem (descobertos no controller da rota).
     *
     * @return array<string, mixed>|null
     */
    private function tqlProblem(string $route, string $tql): ?array
    {
        $resolved = $this->tqlFields($route);

        if ($resolved === null) {
            return ['error' => 'Essa tela não aceita filtro pela GIA. Abra sem tql ou use QueryBusinessDataTool / ExportErpDataTool.'];
        }

        [$fieldsClass, $fields] = $resolved;

        try {
            $ast = (new TqlParser)->parse((new TqlLexer)->tokenize($tql));
        } catch (TqlException $exception) {
            return ['error' => 'Filtro inválido: '.$exception->getMessage(), 'fields' => $this->describeFields($fields)];
        }

        $unknown = array_values(array_diff($this->fieldNames($ast), array_keys($fields)));

        if ($unknown !== []) {
            return ['error' => 'Filtro inválido: campo desconhecido '.implode(', ', $unknown).'.', 'fields' => $this->describeFields($fields)];
        }

        $model = $this->modelFor($fieldsClass);

        if ($model !== null) {
            try {
                (new SimpleFieldQlCompiler($fields))->apply($model::query(), $ast);
            } catch (TqlException $exception) {
                return ['error' => 'Filtro inválido: '.$exception->getMessage(), 'fields' => $this->describeFields($fields)];
            } catch (Throwable) {
                // Campos que dependem do contexto da tela: a sintaxe já foi validada.
            }
        }

        return null;
    }

    /**
     * Campos TQL da listagem, descobertos no controller da rota (XxxTqlFields::definitions() ou,
     * nas telas de documentos comerciais, ::forListContext(tipo) com o tipo vindo do método indexXxx).
     *
     * @return array{0: class-string, 1: array<string, array<string, mixed>>}|null
     */
    private function tqlFields(string $route): ?array
    {
        $action = Route::getRoutes()->getByName($route)?->getActionName();
        $controller = is_string($action) ? Str::before($action, '@') : null;

        if ($controller === null || ! class_exists($controller)) {
            return null;
        }

        $source = (string) @file_get_contents((string) (new ReflectionClass($controller))->getFileName());

        if (! preg_match('/\b(\w+TqlFields)::(definitions|forListContext)\(/', $source, $match)) {
            return null;
        }

        $class = 'App\\Support\\Tql\\'.$match[1];

        if (! class_exists($class)) {
            return null;
        }

        if ($match[2] === 'definitions') {
            return [$class, $class::definitions()];
        }

        $typeName = Str::singular(Str::after(Str::after((string) $action, '@'), 'index'));
        $type = collect(CommercialDocumentType::cases())->first(fn (CommercialDocumentType $case) => $case->name === $typeName);

        return [$class, $class::forListContext($type)];
    }

    /**
     * @return class-string<Model>|null
     */
    private function modelFor(string $fieldsClass): ?string
    {
        $model = 'App\\Models\\'.Str::of(class_basename($fieldsClass))->before('TqlFields')->replaceStart('List', '');

        if ($model === 'App\\Models\\Ticket') {
            $model = 'App\\Models\\CommercialDocument';
        }

        return class_exists($model) && is_subclass_of($model, Model::class) ? $model : null;
    }

    /**
     * @param  array<string, mixed>  $ast
     * @return list<string>
     */
    private function fieldNames(array $ast): array
    {
        $names = array_column((array) ($ast['order'] ?? []), 'field');
        $stack = [$ast['where'] ?? null];

        while ($stack !== []) {
            $node = array_pop($stack);

            if (! is_array($node)) {
                continue;
            }

            if (isset($node['field'])) {
                $names[] = (string) $node['field'];
            }

            foreach (['left', 'right', 'expr', 'node', 'inner'] as $child) {
                $stack[] = $node[$child] ?? null;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, string>
     */
    private function describeFields(array $fields): array
    {
        $described = [];

        foreach ($fields as $name => $definition) {
            $kind = (string) ($definition['kind'] ?? 'text');
            $values = array_column((array) ($definition['values'] ?? []), 'name', 'id');
            $described[$name] = $values === []
                ? $kind
                : $kind.': '.implode(', ', array_map(fn ($id, $label) => "\"{$id}\" ({$label})", array_keys($values), $values));
        }

        return $described;
    }

    private function normalize(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii(str_replace('›', ' ', $value)))));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'screen' => $schema->string()->description('Tela do menu (nome ou caminho), ex.: "Chamados", "Contas a receber".'),
            'tql' => $schema->string()->description('Filtro opcional da listagem em TQL, ex.: status = "open".'),
            'report_id' => $schema->string()->description('Relatório pronto a abrir (ListReportsTool).'),
            'report_filters' => $schema->object()->description('Filtros do relatório: date_from, date_to (YYYY-MM-DD), status[], branch_ids[], partner_id, product_id, columns[].'),
        ];
    }
}
