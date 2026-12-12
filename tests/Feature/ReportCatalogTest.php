<?php

use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Reports\ReportCatalog;
use App\Reports\ReportRunner;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Reports\Support\ReportHubMetrics;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Collection;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('catálogo contém 73 relatórios mapeados', function () {
    expect(ReportCatalog::all())->toHaveCount(73);
    expect(ReportCatalog::find('financeiro.dre'))->toBeNull();
    expect(ReportCatalog::find('contratos.equipamentos_locados'))->not->toBeNull();
    expect(ReportCatalog::find('contratos.servicos_locados'))->not->toBeNull();
    expect(ReportCatalog::find('cadastros.leads'))->not->toBeNull();
    expect(ReportCatalog::find('cadastros.representantes'))->not->toBeNull();
    expect(ReportCatalog::find('vendas.propostas'))->not->toBeNull();
    expect(ReportCatalog::find('vendas.negociacoes'))->not->toBeNull();
    expect(ReportCatalog::find('vendas.assinaturas'))->not->toBeNull();
    expect(ReportCatalog::find('estoque.equipamentos'))->not->toBeNull();
    expect(ReportCatalog::find('estoque.abc_produtos'))->not->toBeNull();
});

test('hub shortcuts não incluem retenções fiscais', function () {
    $shortcuts = ReportCatalog::hubShortcuts();

    expect($shortcuts)->not->toHaveKey('fiscal');
    expect(collect($shortcuts)->flatten(1)->pluck('id'))->not->toContain('_shortcut.withholdings');
});

test('catálogo indexa todos os ids únicos', function () {
    $indexed = ReportCatalog::indexed();

    expect($indexed)->toHaveCount(73);
    expect(array_keys($indexed))->toBe(array_unique(array_keys($indexed)));
});

test('hubs do catálogo correspondem aos 10 hubs da plataforma', function () {
    $hubs = ReportCatalog::hubKeys();

    expect($hubs)->toHaveCount(10);
    expect($hubs)->toContain('cadastros', 'financeiro', 'contratos', 'vendas', 'os', 'campo', 'estoque', 'fiscal', 'atendimentos', 'logs');

    foreach ($hubs as $hub) {
        expect(ReportCatalog::forHub($hub))->not->toBeEmpty();
    }
});

test('report result expõe allColumns no modal', function () {
    $response = $this->get(route('platform.report-hub.index', [
        '_modal' => 'report',
        '_record' => 'cadastros.transportadoras',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('modalProps.report.allColumns')
        ->where('modalProps.report.allColumns', fn ($cols) => reportColumnsAreList($cols) && count($cols) >= 25));

    $products = $this->get(route('platform.report-hub.index', [
        '_modal' => 'report',
        '_record' => 'cadastros.produtos',
    ]));

    $products->assertOk();
    $products->assertInertia(fn ($page) => $page
        ->where('modalProps.report.allColumns', fn ($cols) => reportColumnsAreList($cols) && count($cols) > 0)
        ->where('modalProps.report.columns', fn ($cols) => reportColumnsAreList($cols) && count($cols) > 0));
});

function reportColumnsAreList(mixed $cols): bool
{
    $list = $cols instanceof Collection ? $cols->all() : $cols;

    return is_array($list) && array_is_list($list);
}

test('relatório chamados não exibe totais de valor custo ou lucro', function () {
    $runner = app(ReportRunner::class);
    $filters = [];
    ReportFilters::applyDefaults(ReportCatalog::findOrFail('atendimentos.chamados'), $filters);

    $result = $runner->run('atendimentos.chamados', $filters);

    expect($result->totals)->toHaveKey('count')
        ->and($result->totals)->not->toHaveKey('total_value')
        ->and($result->totals)->not->toHaveKey('total_cost')
        ->and($result->totals)->not->toHaveKey('total_profit');
});

test('relatório cadastros.clientes retorna colunas e linhas', function () {
    $runner = app(ReportRunner::class);

    $result = $runner->run('cadastros.clientes', ReportFilters::fromRequest(request()));

    expect($result->reportId)->toBe('cadastros.clientes');
    expect($result->columns)->not->toBeEmpty();
    expect($result->totals)->toHaveKey('count');
});

test('linhas de contas a receber incluem todas as chaves do catálogo', function () {
    $runner = app(ReportRunner::class);
    $filters = [
        'date_from' => '2020-01-01',
        'date_to' => '2030-12-31',
    ];
    ReportFilters::applyDefaults(ReportCatalog::findOrFail('financeiro.contas_receber'), $filters);

    $result = $runner->run('financeiro.contas_receber', array_merge($filters, ['per_page' => 50]));
    $catalogKeys = array_column($result->fullColumnCatalog(), 'key');

    expect($result->rows)->not->toBeEmpty();

    $firstRow = $result->rows[0];
    foreach ($catalogKeys as $key) {
        expect($firstRow)->toHaveKey($key);
    }
});

test('relatórios exibem situação em português e não slugs em inglês', function () {
    $runner = app(ReportRunner::class);
    $englishSlugs = ['open', 'cancelled', 'approved', 'active', 'draft', 'partial', 'paid'];

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Título para conferir a situação',
        'amount' => 100,
        'due_date' => now()->toDateString(),
    ]);

    $filters = [];
    ReportFilters::applyDefaults(ReportCatalog::findOrFail('financeiro.contas_receber'), $filters);

    $result = $runner->run('financeiro.contas_receber', array_merge($filters, [
        'per_page' => 500,
        'columns' => ['description', 'status'],
    ]));

    $statuses = collect($result->rows)->map(fn (array $row) => (string) ($row['status'] ?? ''))->filter()->values();

    expect($statuses)->not->toBeEmpty()
        ->and($statuses->intersect($englishSlugs))->toBeEmpty();
});

test('relatório aceita ordenação por coluna do catálogo', function () {
    $runner = app(ReportRunner::class);
    $filters = [
        'per_page' => 50,
        'sort' => 'name',
        'direction' => 'desc',
    ];

    $result = $runner->run('cadastros.clientes', $filters);

    expect($result->filters['sort'] ?? null)->toBe('name')
        ->and($result->filters['direction'] ?? null)->toBe('desc')
        ->and($result->fullColumnCatalog()[0]['sortable'] ?? null)->not->toBeNull();
});

test('filtro por nome reduz resultado em cadastros.clientes', function () {
    $runner = app(ReportRunner::class);

    $all = $runner->run('cadastros.clientes', ['per_page' => 500, 'columns' => []]);
    $filtered = $runner->run('cadastros.clientes', [
        'per_page' => 500,
        'columns' => [],
        'name' => '__nenhum_cliente_xyz__',
    ]);

    expect($all->totals['count'])->toBeGreaterThan($filtered->totals['count']);
    expect($filtered->rows)->toBeEmpty();
});

test('modal report expõe metadados de filtro', function () {
    $response = $this->get(route('platform.report-hub.index', [
        '_modal' => 'report',
        '_record' => 'cadastros.clientes',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('modalProps.filterKind', 'none')
        ->where('modalProps.searchFilterKey', 'name'));
});

test('hub index expõe lista de relatórios por hub', function () {
    $response = $this->get(route('platform.report-hub.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Platform/ReportHub/Index')
        ->has('hubReports.cadastros')
        ->has('hubReports.vendas'));
});

test('kpis do hub vendas os e logs acompanham relatórios do mês atual', function () {
    $runner = app(ReportRunner::class);
    $metrics = app(ReportHubMetrics::class);

    $defaultFilters = [];
    ReportFilters::defaultPeriod($defaultFilters);

    $vendasReport = $runner->run('vendas.vendas', $defaultFilters);
    $vendasHub = $metrics->forHub('vendas');

    expect($vendasHub)->toHaveKey('period_label')
        ->and($vendasHub['sales_count'])->toBe($vendasReport->totals['count']);

    $osReport = $runner->run('os.ordens', $defaultFilters);
    $osHub = $metrics->forHub('os');

    expect($osHub['commitments_count'])->toBe($osReport->totals['count']);

    $logsReport = $runner->run('logs.sistema', $defaultFilters);
    $logsHub = $metrics->forHub('logs');

    expect($logsHub['activity_count'])->toBe($logsReport->totals['count']);
});

test('hub index não expõe kpis por aba no payload inertia', function () {
    $response = $this->get(route('platform.report-hub.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->missing('hubStats'));
});

test('run de relatório legado redireciona ao hub', function () {
    $response = $this->get(route('platform.report-hub.run', 'cadastros.servicos'));

    $response->assertRedirect(route('platform.report-hub.index'));
});

test('show de hub legado redireciona ao index', function () {
    $response = $this->get(route('platform.report-hub.show', 'cadastros'));

    $response->assertRedirect(route('platform.report-hub.index'));
});

test('export excel de relatório responde stream xlsx', function () {
    $response = $this->get(route('platform.report-hub.export', [
        'reportId' => 'cadastros.servicos',
        'format' => 'xlsx',
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');
});

test('export pdf de relatório responde application/pdf', function () {
    $response = $this->get(route('platform.report-hub.export', [
        'reportId' => 'cadastros.servicos',
        'format' => 'pdf',
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
});

test('print de relatório retorna html do relatório', function () {
    $response = $this->get(route('platform.report-hub.print', 'cadastros.servicos'));

    $response->assertOk();
    $response->assertSee('Serviços', false);
    $response->assertSee('report-table', false);
});

test('print com muitas colunas usa layout paisagem', function () {
    $definition = ReportCatalog::findOrFail('cadastros.transportadoras');
    $keys = array_column(ReportColumnRegistry::columnsFor($definition), 'key');
    $query = http_build_query(['columns' => array_slice($keys, 0, 10)]);

    $response = $this->get(route('platform.report-hub.print', ['reportId' => 'cadastros.transportadoras']).'?'.$query);

    $response->assertOk();
    $response->assertSee('size: A4 landscape', false);
    $response->assertSee('report-table-wrap', false);
});

test('modal report carrega dados via modalProps', function () {
    $response = $this->get(route('platform.report-hub.index', [
        '_modal' => 'report',
        '_record' => 'cadastros.clientes',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('modalProps.report.columns')
        ->has('modalProps.report.rows')
        ->where('modalProps.type', 'report'));
});

test('modal show não é mais resolvido no backend', function () {
    $response = $this->get(route('platform.report-hub.index', [
        '_modal' => 'show',
        '_record' => 'cadastros',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->where('modalProps', null));
});

test('modal report com id inválido retorna erro em modalProps', function () {
    $response = $this->get(route('platform.report-hub.index', [
        '_modal' => 'report',
        '_record' => 'financial-payable',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('modalProps.type', 'report')
        ->where('modalProps.record.id', 'financial-payable')
        ->where('modalProps.error', fn ($error) => is_string($error) && $error !== ''));
});

test('todos os relatórios do hub executam via runner sem erro', function () {
    $runner = app(ReportRunner::class);
    $widePeriod = [
        'date_from' => '2020-01-01',
        'date_to' => '2030-12-31',
        'per_page' => 500,
        'columns' => [],
    ];

    foreach (ReportCatalog::all() as $definition) {
        $filters = $widePeriod;
        if (ReportCatalog::filterKind($definition) === 'birth_month') {
            unset($filters['date_from'], $filters['date_to']);
            $filters['birth_month'] = 9;
        } elseif (! ReportCatalog::usesPeriodFilter($definition)) {
            unset($filters['date_from'], $filters['date_to']);
        }

        $result = $runner->run($definition->id, $filters);

        expect($result->reportId)->toBe($definition->id)
            ->and($result->label)->toBe($definition->label)
            ->and($result->columns)->not->toBeEmpty();
    }
});

test('todos os relatórios do hub abrem modal com props válidas', function () {
    foreach (ReportCatalog::all() as $definition) {
        $params = [
            '_modal' => 'report',
            '_record' => $definition->id,
        ];

        if (ReportCatalog::usesPeriodFilter($definition)) {
            $params['date_from'] = '2020-01-01';
            $params['date_to'] = '2030-12-31';
        }

        if (ReportCatalog::filterKind($definition) === 'birth_month') {
            $params['birth_month'] = 9;
        }

        $response = $this->get(route('platform.report-hub.index', $params));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('modalProps.type', 'report')
            ->where('modalProps.record.id', $definition->id)
            ->where('modalProps.filterKind', ReportCatalog::filterKind($definition))
            ->has('modalProps.report.columns')
            ->has('modalProps.report.rows'));
    }
});

test('todos os relatórios do hub exportam xlsx e pdf', function () {
    foreach (ReportCatalog::all() as $definition) {
        $params = [
            'reportId' => $definition->id,
            'date_from' => '2020-01-01',
            'date_to' => '2030-12-31',
        ];

        if (ReportCatalog::filterKind($definition) === 'birth_month') {
            $params['birth_month'] = 9;
        }

        $xlsx = $this->get(route('platform.report-hub.export', array_merge($params, ['format' => 'xlsx'])));
        $xlsx->assertOk();
        expect($xlsx->headers->get('content-type'))->toContain('spreadsheetml');

        $pdf = $this->get(route('platform.report-hub.export', array_merge($params, ['format' => 'pdf'])));
        $pdf->assertOk();
        expect($pdf->headers->get('content-type'))->toContain('application/pdf');
    }
});

test('todos os relatórios do hub geram print html', function () {
    foreach (ReportCatalog::all() as $definition) {
        $params = [
            'date_from' => '2020-01-01',
            'date_to' => '2030-12-31',
        ];

        if (ReportCatalog::filterKind($definition) === 'birth_month') {
            $params['birth_month'] = 9;
        }

        $response = $this->get(route('platform.report-hub.print', array_merge(
            ['reportId' => $definition->id],
            $params,
        )));

        $response->assertOk();
        $response->assertSee($definition->label, false);
        $response->assertSee('report-table', false);
    }
});
