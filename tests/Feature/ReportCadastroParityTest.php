<?php

use App\Enums\PartnerType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Warehouse;
use App\Reports\ReportCatalog;
use App\Reports\ReportRunner;
use App\Reports\Support\ReportFilters;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('data de nascimento persiste e alimenta relatório de aniversariantes', function () {
    $this->post(route('partners.store'), [
        'type' => PartnerType::Pf->value,
        'name' => 'Cliente Aniversário Teste',
        'legal_name' => 'Cliente Aniversário Teste',
        'document' => '529.982.247-25',
        'birth_date' => '1990-05-15',
        'is_client' => true,
    ])->assertRedirect();

    withTenant(function () {
        $partner = Partner::query()->where('document', '529.982.247-25')->first();
        expect($partner?->birth_date?->format('Y-m-d'))->toBe('1990-05-15');
    });

    $filters = [];
    ReportFilters::defaultPeriod($filters);
    $filters['birth_month'] = 5;

    $result = withTenant(fn () => app(ReportRunner::class)->run('cadastros.aniversariantes', $filters));

    expect(collect($result->rows)->contains(fn (array $row) => str_contains((string) ($row['name'] ?? ''), 'Aniversário')))->toBeTrue();
});

test('atualização de cliente PF persiste data de nascimento via payload validado', function () {
    actingAsTenantUser();

    $partner = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Cliente Update Nascimento',
            'legal_name' => 'Cliente Update Nascimento',
            'document' => '390.533.447-05',
            'is_client' => true,
            'status' => 'active',
        ]);
    });

    $this->put(route('partners.clients.update', $partner), [
        'type' => PartnerType::Pf->value,
        'name' => 'Cliente Update Nascimento',
        'legal_name' => 'Cliente Update Nascimento',
        'document' => '390.533.447-05',
        'birth_date' => '1985-03-20',
        'is_client' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () use ($partner) {
        $partner->refresh();
        expect($partner->birth_date?->format('Y-m-d'))->toBe('1985-03-20');
    });
});

test('ordem de serviço abre intervalo de situação na criação', function () {
    $fixtures = withTenant(function () {
        $serviceProduct = Product::query()->create([
            'sku' => 'OS-PARITY-'.uniqid(),
            'name' => 'Serviço paridade O.S.',
            'is_service' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 50,
        ]);

        return [
            'partner' => Partner::query()->where('is_client', true)->first(),
            'branch' => Branch::query()->where('active', true)->first(),
            'warehouse' => Warehouse::query()->where('active', true)->first(),
            'serviceProduct' => $serviceProduct,
            'existingOrderIds' => CommercialDocument::query()->where('type', 'service_order')->pluck('id')->all(),
        ];
    });

    $this->post(route('operation.service-orders.store'), [
        'partner_id' => $fixtures['partner']->id,
        'branch_id' => $fixtures['branch']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'equipments' => [['name' => 'Notebook avulso', 'brand' => 'Dell', 'model' => 'XPS', 'serial' => 'SN-1']],
        'items' => [[
            'product_id' => $fixtures['serviceProduct']->id,
            'quantity' => 1,
            'unit_price' => 50,
            'is_service' => true,
        ]],
    ])->assertRedirect();

    withTenant(function () use ($fixtures) {
        $orderIds = CommercialDocument::query()
            ->where('type', 'service_order')
            ->whereNotIn('id', $fixtures['existingOrderIds'])
            ->pluck('id');

        expect($orderIds)->toHaveCount(1);
        $orderId = $orderIds->first();

        expect(DocumentStatusInterval::query()->where('commercial_document_id', $orderId)->count())->toBe(1);
    });
});

test('comissão de serviço persiste no cadastro do produto-serviço', function () {
    $this->post(route('services.store'), [
        'name' => 'Serviço Comissão Teste',
        'commission_percent' => 12.5,
        'sale_price' => 100,
    ])->assertRedirect();

    withTenant(function () {
        $service = Product::query()->where('name', 'Serviço Comissão Teste')->where('is_service', true)->first();
        expect($service)->not->toBeNull()
            ->and((float) $service->commission_percent)->toBe(12.5);
    });
});

test('catálogo não expõe relatórios sem documento próprio e devolução de locação usa retorno operacional', function () {
    expect(ReportCatalog::find('contratos.servicos'))->toBeNull();
    expect(ReportCatalog::find('contratos.assinaturas'))->toBeNull();

    $definition = ReportCatalog::findOrFail('contratos.devolucoes_produtos');
    expect($definition->engine)->toBe('operational_return');

    $financeCommission = ReportCatalog::findOrFail('financeiro.comissao_vendedores');
    expect($financeCommission->option('preset'))->toBe('comissao_financeiro');
});
