<?php

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Services\Cockpit\Tabs\SalesCockpitTab;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('listagem de vendas inclui o cliente no payload', function () {
    actingAsTenantUser();

    [$saleNumber, $customerName] = withTenant(function () {
        $customer = Partner::query()->where('is_client', true)->firstOrFail();

        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'draft',
            'number' => 'VEN-UX-'.uniqid(),
            'issue_date' => now()->toDateString(),
            'subtotal' => 10,
            'total' => 10,
        ]);

        $sale->attachParty($customer->id, 'customer');

        return [$sale->number, $customer->name];
    });

    $response = $this->get(route('operation.sales.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/Sales/Index')->has('items.data'));

    $rows = collect($response->original->getData()['page']['props']['items']['data']);
    $sale = $rows->first(fn (array $row) => ($row['number'] ?? null) === $saleNumber);

    expect($sale)->not->toBeNull();

    $customer = collect($sale['parties'] ?? [])->first(
        fn (array $party) => in_array($party['role'] ?? null, ['customer', 'client'], true),
    );

    expect($customer['partner']['name'] ?? null)->toBe($customerName);
});

test('listagem de vendas expõe filtros de cliente e depósito no TQL', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.sales.index'));

    $response->assertOk();

    $schema = $response->original->getData()['page']['props']['tqlSchema'];
    $fieldKeys = collect($schema['conditionFields'] ?? [])->pluck('key');

    expect($fieldKeys)->toContain('customer', 'warehouse', 'salesperson');

    $status = collect($schema['values']['status'] ?? []);

    expect($status->pluck('id')->all())->toContain('draft', 'approved', 'completed')
        ->not->toContain('active');
    expect($status->firstWhere('id', 'draft')['name'] ?? null)->toBe('Em aberto');
    expect($status->firstWhere('id', 'approved')['name'] ?? null)->toBe('Aprovada');
    expect($status->firstWhere('id', 'completed')['name'] ?? null)->toBe('Finalizada');
});

test('filtro TQL por cliente restringe vendas', function () {
    actingAsTenantUser();

    [$customerId, $includedNumber, $excludedNumber] = withTenant(function () {
        $customerA = Partner::query()->where('is_client', true)->firstOrFail();
        $customerB = Partner::query()->where('is_client', true)->where('id', '!=', $customerA->id)->first();

        if ($customerB === null) {
            $customerB = Partner::factory()->create(['is_client' => true, 'name' => 'Cliente Filtro B']);
        }

        $included = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'draft',
            'number' => 'VEN-FILTRO-'.uniqid(),
            'issue_date' => now()->toDateString(),
            'subtotal' => 1,
            'total' => 1,
        ]);
        $included->attachParty($customerA->id, 'customer');

        $excluded = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'draft',
            'number' => 'VEN-OUTRO-'.uniqid(),
            'issue_date' => now()->toDateString(),
            'subtotal' => 1,
            'total' => 1,
        ]);
        $excluded->attachParty($customerB->id, 'customer');

        return [$customerA->id, $included->number, $excluded->number];
    });

    $tql = 'customer = "'.$customerId.'"';
    $response = $this->get(route('operation.sales.index', ['tql' => $tql]));

    $response->assertOk();

    $numbers = collect($response->original->getData()['page']['props']['items']['data'])
        ->pluck('number');

    expect($numbers)->toContain($includedNumber)
        ->not->toContain($excludedNumber);
});

test('rascunho de venda não entra no card de pendentes de aprovação', function () {
    actingAsTenantUser();

    $before = collect(app(SalesCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'sales_pending')['value'];

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-QA-DRAFT',
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $pending = collect(app(SalesCockpitTab::class)->metrics()['widgets'])
        ->firstWhere('key', 'sales_pending');

    expect($pending['label'])->toBe('Pendentes aprovação')
        ->and($pending['value'])->toBe($before);
});
