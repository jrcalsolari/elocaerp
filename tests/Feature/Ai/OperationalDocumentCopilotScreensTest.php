<?php

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\CommercialDocuments\GetCommercialDocumentTool;
use App\Ai\Tools\CommercialDocuments\QueryCommercialDocumentsTool;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

/**
 * @return array<string, mixed>
 */
function queryOperationalScreen(string $route, array $filters = []): array
{
    $tool = new QueryCommercialDocumentsTool(AiAssistantContext::fromArray(['route' => $route]));

    return json_decode((string) $tool->handle(new Request($filters)), true);
}

function operationalUserWithoutPermissions(): User
{
    $user = User::factory()->create();
    $tenant = Tenant::query()->find('demo');
    $tenant->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant($tenant->getKey(), $user);

    $role = Role::query()->firstOrCreate(['name' => 'sem-permissoes-operacional', 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions([]);
    $user->syncRoles([$role->name]);

    return $user;
}

function operationalPartner(string $name, array $flags): Partner
{
    return Partner::query()->create([
        'type' => 'pj',
        'name' => $name,
        'legal_name' => $name,
        'status' => 'active',
        ...$flags,
    ]);
}

test('telas de compras, chamados e logística usam o copiloto de documentos', function (string $route, string $type) {
    $context = AiAssistantContext::fromArray(['route' => $route]);

    expect($context->screenAgentKey())->toBe('commercial-documents')
        ->and($context->commercialDocumentType()?->value)->toBe($type);
})->with([
    ['operation.purchases.index', 'purchase_order'],
    ['operation.purchase-quotes.index', 'purchase_quote'],
    ['operation.tickets.index', 'ticket'],
    ['operation.shipments.index', 'shipment'],
    ['operation.rental-returns.index', 'rental_return'],
    ['operation.returns.index', 'sale_return'],
    ['operation.inspections.index', 'inspection'],
    ['operation.commitments.index', 'reservation'],
]);

test('na tela de compras a parte principal é o fornecedor e o filtro procura por ele', function () {
    withTenant(function () {
        $supplier = operationalPartner('Fornecedor Copiloto Ltda', ['is_supplier' => true]);
        $purchase = CommercialDocument::query()->create(['type' => 'purchase_order', 'status' => 'draft', 'number' => 'PED-COP-1', 'total' => 300]);
        CommercialDocumentParty::query()->create(['commercial_document_id' => $purchase->id, 'partner_id' => $supplier->id, 'role' => 'supplier']);

        $payload = queryOperationalScreen('operation.purchases.index');
        $filtered = queryOperationalScreen('operation.purchases.index', ['customer' => 'Copiloto']);

        expect(collect($payload['rows'])->firstWhere('number', 'PED-COP-1')['customer'])->toBe('Fornecedor Copiloto Ltda')
            ->and(collect($filtered['rows'])->pluck('number')->all())->toBe(['PED-COP-1']);
    });
});

test('envio mostra o cliente e o contrato da locação de origem', function () {
    withTenant(function () {
        $client = operationalPartner('Cliente Envio Copiloto', ['is_client' => true]);
        $rental = CommercialDocument::query()->create(['type' => 'rental', 'status' => 'approved', 'number' => 'LOC-ENV-COP', 'total' => 500]);
        CommercialDocumentParty::query()->create(['commercial_document_id' => $rental->id, 'partner_id' => $client->id, 'role' => 'customer']);
        $shipment = CommercialDocument::query()->create(['type' => 'shipment', 'status' => 'shipped', 'number' => 'ENV-COP-1', 'total' => 0, 'origin_document_id' => $rental->id]);

        $row = collect(queryOperationalScreen('operation.shipments.index')['rows'])->firstWhere('number', 'ENV-COP-1');

        $detailTool = new GetCommercialDocumentTool(AiAssistantContext::fromArray([
            'route' => 'operation.shipments.index',
            'record' => ['entity_type' => 'commercial_document', 'id' => $shipment->id],
        ]));
        $detail = json_decode((string) $detailTool->handle(new Request([])), true);

        expect($row['customer'])->toBe('Cliente Envio Copiloto')
            ->and($detail['origin_document']['number'])->toBe('LOC-ENV-COP')
            ->and(collect($detail['parties'])->pluck('name')->all())->toContain('Cliente Envio Copiloto');
    });
});

test('usuário sem permissão de compras não consulta a tela de compras', function () {
    withTenant(function () {
        $this->actingAs(operationalUserWithoutPermissions());

        $payload = (string) (new QueryCommercialDocumentsTool(AiAssistantContext::fromArray(['route' => 'operation.purchases.index'])))
            ->handle(new Request([]));

        expect($payload)->not->toContain('"by_status"');
    });
});
