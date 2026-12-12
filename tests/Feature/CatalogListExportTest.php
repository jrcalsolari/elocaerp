<?php

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\ExportCatalogListTool;
use App\Models\OperationNature;
use App\Models\SalesChannel;
use App\Support\Export\CatalogListExportRegistry;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('exportação de canais de venda nos quatro formatos respeita busca', function () {
    withTenant(function () {
        SalesChannel::query()->create(['name' => 'Canal Alpha Export', 'active' => true]);
        SalesChannel::query()->create(['name' => 'Canal Beta Outro', 'active' => true]);
    });

    foreach (['xlsx', 'csv', 'txt', 'pdf'] as $format) {
        $response = $this->get(route('settings.sales-channels.export', [
            'format' => $format,
            'columns' => ['name'],
            'search' => 'Alpha',
        ]));

        $response->assertOk();
    }
});

test('exportação pdf de canais recusa mais colunas que o teto', function () {
    $columns = array_fill(0, 9, 'name');

    $response = $this->get(route('settings.sales-channels.export', [
        'format' => 'pdf',
        'columns' => $columns,
    ]));

    $response->assertStatus(422);
});

test('exportação de parceiros csv continua funcionando', function () {
    $response = $this->get(route('partners.export', [
        'format' => 'csv',
        'columns' => ['name', 'document'],
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
});

test('ExportCatalogListTool usa visible_columns do contexto da tela', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'partners.clients.index',
        'partner_role' => 'clients',
        'visible_columns' => ['name', 'email', 'document'],
    ]);
    $tool = new ExportCatalogListTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'format' => 'csv',
        'columns' => [],
    ])), true);

    expect($payload['ok'] ?? false)->toBeTrue()
        ->and($payload['download_url'] ?? '')->toContain('columns');
});

test('ExportCatalogListTool pede colunas quando omitidas', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.sales-channels.index']);
    $tool = new ExportCatalogListTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'format' => 'xlsx',
        'columns' => [],
    ])), true);

    expect($payload['needs_columns'] ?? false)->toBeTrue()
        ->and($payload['available_columns'] ?? [])->not->toBeEmpty();
});

test('ExportCatalogListTool exporta parceiros xlsx com all_columns', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'partners.clients.index',
        'partner_role' => 'clients',
    ]);
    $tool = new ExportCatalogListTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'format' => 'xlsx',
        'all_columns' => true,
    ])), true);

    expect($payload['ok'] ?? false)->toBeTrue()
        ->and($payload['ui_actions'][0]['type'] ?? null)->toBe('offer_download');
});

test('ExportCatalogListTool aceita rótulos em português nas colunas', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'partners.clients.index',
        'partner_role' => 'clients',
    ]);
    $tool = new ExportCatalogListTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'format' => 'pdf',
        'columns' => ['Nome', 'E-mail', 'Documento', 'Tipo', 'Telefone', 'Situação', 'Cadastrado em'],
    ])), true);

    expect($payload['ok'] ?? false)->toBeTrue()
        ->and($payload['download_url'] ?? '')->toContain('columns');
});

test('ExportCatalogListTool interpreta todas as colunas em linguagem natural', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'partners.clients.index',
        'partner_role' => 'clients',
    ]);
    $tool = new ExportCatalogListTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'format' => 'csv',
        'columns' => ['todas'],
    ])), true);

    expect($payload['ok'] ?? false)->toBeTrue();
});

test('ExportCatalogListTool devolve offer_download com rota autenticada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.sales-channels.index']);
    $tool = new ExportCatalogListTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'format' => 'xlsx',
        'columns' => ['name'],
    ])), true);

    expect($payload['ok'] ?? false)->toBeTrue()
        ->and($payload['download_url'] ?? '')->toContain('sales-channels/export')
        ->and($payload['ui_actions'][0]['type'] ?? null)->toBe('offer_download')
        ->and($payload['ui_actions'][0]['url'] ?? '')->not->toStartWith('sandbox:');
});

test('copilotos de cadastro registrados incluem ExportCatalogListTool', function () {
    $registry = app(ScreenAgentRegistry::class);

    foreach ($registry->all() as $key => $definition) {
        if (in_array($key, ['pdv-settings', 'form-required-fields', 'automation-studio', 'financial-cash-flow', 'financial-dre', 'commercial-documents'], true)) {
            continue;
        }

        $context = AiAssistantContext::fromArray([
            'route' => match ($key) {
                'partners' => 'partners.index',
                'products' => 'products.index',
                'services' => 'services.index',
                'price-tables' => 'commercial.price-tables.index',
                'service-activities' => 'fiscal.service-activities.index',
                'branches' => 'branches.index',
                'warehouses' => 'settings.warehouses.index',
                'chart-of-accounts' => 'settings.chart-of-accounts.index',
                'cost-centers' => 'settings.cost-centers.index',
                'payment-methods' => 'settings.payment-methods.index',
                'financial-accounts' => 'settings.financial-accounts.index',
                'pdv-registers' => 'settings.pdv-registers.index',
                'pdv-scales' => 'settings.pdv-scales.index',
                'statuses' => 'settings.statuses.index',
                'custom-fields' => 'settings.custom-fields.index',
                'product-labels' => 'settings.product-labels.index',
                'tax-groups' => 'fiscal.tax-groups.index',
                'ncms' => 'fiscal.ncms.index',
                'operation-natures' => 'fiscal.operation-natures.index',
                'interstate-rates' => 'fiscal.interstate-rates.index',
                'contract-templates' => 'fiscal.contract-templates.index',
                default => 'settings.'.$key.'.index',
            },
        ]);

        $agent = $definition->makeAgent(auth()->user(), $context, []);
        $toolNames = collect($agent->tools())
            ->map(fn ($tool) => class_basename($tool::class))
            ->all();

        expect(in_array('ExportCatalogListTool', $toolNames, true))
            ->toBeTrue("Agente {$key} deve incluir ExportCatalogListTool");
    }
});

test('exportação de vendas csv responde ok', function () {
    $response = $this->get(route('operation.sales.export', [
        'format' => 'csv',
        'columns' => ['number', 'status'],
    ]));

    $response->assertOk();
});

test('exportação de orçamentos xlsx responde ok', function () {
    $response = $this->get(route('commercial.quotations.export', [
        'format' => 'xlsx',
        'columns' => ['number', 'status'],
    ]));

    $response->assertOk();
});

test('exportação de saldos de estoque csv responde ok', function () {
    $response = $this->get(route('stock.export', [
        'format' => 'csv',
        'columns' => ['product', 'warehouse', 'quantity'],
    ]));

    $response->assertOk();
});

test('exportação de naturezas traduz padrão e direção', function () {
    $rows = withTenant(function () {
        $handler = app(CatalogListExportRegistry::class)->get('operation-natures');

        return [
            'rental' => $handler->mapRow(
                OperationNature::query()->where('pattern', 'rental')->firstOrFail(),
                ['pattern', 'direction'],
            ),
            'return' => $handler->mapRow(
                OperationNature::query()->where('pattern', 'rental_return')->firstOrFail(),
                ['pattern', 'direction'],
            ),
        ];
    });

    expect($rows['rental']['pattern'])->toBe('Locação')
        ->and($rows['rental']['direction'])->toBe('Saída')
        ->and($rows['return']['pattern'])->toBe('Retorno de locação')
        ->and($rows['return']['direction'])->toBe('Entrada');
});

test('registry resolve exportação por contexto de lookup e parceiros', function () {
    $registry = app(CatalogListExportRegistry::class);

    $lookup = $registry->resolveFromContext(
        AiAssistantContext::fromArray(['route' => 'settings.sales-channels.index']),
    );

    expect($lookup['key'] ?? null)->toBe('sales-channels');

    $partners = $registry->resolveFromContext(
        AiAssistantContext::fromArray(['route' => 'partners.index']),
    );

    expect($partners['key'] ?? null)->toBe('partners');
});
