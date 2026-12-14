<?php

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\CapabilityAugmentedAgent;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\Commercial\ExcessiveDiscountProbe;
use App\Ai\Capabilities\Probes\Commercial\MaintenanceDuringRentalProbe;
use App\Ai\Capabilities\Probes\Operation\UnbilledServiceOrdersProbe;
use App\Ai\Capabilities\Probes\Products\PurchaseAboveHistoryProbe;
use App\Ai\Capabilities\Results\CopilotResultBlockValidator;
use App\Ai\Capabilities\Results\RecordReferenceResolver;
use App\Ai\Capabilities\Results\ResultBlockContext;
use App\Ai\Capabilities\Simulations\SimulationCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Models\AiConversation;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Product;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Support\Expressions\SafeExpression;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    config(['ai_capabilities.probe_cache_seconds' => 0]);
});

function scopeFor(string $route, ?array $record = null): CapabilityScope
{
    return CapabilityScope::fromContext(AiAssistantContext::fromArray(array_filter(['route' => $route, 'record' => $record])));
}

function testProduct(array $attributes = []): Product
{
    return Product::query()->create([
        'name' => 'Betoneira teste '.Str::random(4),
        'control_mode' => 'serialized',
        'rental_enabled' => true,
        'sale_enabled' => true,
        'status' => 'active',
        'unit' => 'UN',
        ...$attributes,
    ]);
}

function document(string $type, array $attributes = []): CommercialDocument
{
    return CommercialDocument::query()->create([
        'type' => $type,
        'status' => 'draft',
        'number' => strtoupper($type).'-'.Str::random(5),
        'total' => 0,
        ...$attributes,
    ]);
}

test('novos probes encontram fatos reais e ficam limpos sem eles', function () {
    $user = auth()->user();
    $rentalScope = scopeFor('commercial.rentals.index');

    expect(app(UnbilledServiceOrdersProbe::class)->run(scopeFor('operation.service-orders.index'))->attention)->toBeFalse()
        ->and(app(MaintenanceDuringRentalProbe::class)->run($rentalScope)->attention)->toBeFalse();

    $order = document('service_order', ['status' => 'completed', 'total' => 200]);
    $serviceOrders = app(UnbilledServiceOrdersProbe::class)->run(scopeFor('operation.service-orders.index'));

    expect($serviceOrders->attention)->toBeTrue()
        ->and($serviceOrders->amount)->toBe(200.0)
        ->and($serviceOrders->amountClass)->toBe('recoverable')
        ->and(collect($serviceOrders->records)->pluck('id'))->toContain($order->id);

    FinancialTitle::query()->create(['type' => 'receivable', 'status' => 'open', 'description' => 'OS', 'amount' => 200, 'due_date' => now()->addDays(5)->toDateString(), 'commercial_document_id' => $order->id]);
    expect(app(UnbilledServiceOrdersProbe::class)->run(scopeFor('operation.service-orders.index'))->attention)->toBeFalse();

    $product = testProduct();
    $assetId = DB::table('assets')->insertGetId(['id' => $id = (string) Str::uuid(), 'uuid' => (string) Str::uuid(), 'product_id' => $product->id, 'asset_tag' => 'BT-01', 'status' => 'rented', 'created_at' => now(), 'updated_at' => now()]) ?: $id;
    $rental = document('rental', ['status' => 'active', 'total' => 900]);
    DB::table('commercial_document_items')->insert(['id' => (string) Str::uuid(), 'commercial_document_id' => $rental->id, 'product_id' => $product->id, 'asset_id' => $id, 'quantity' => 1, 'unit_price' => 900, 'total' => 900, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('maintenances')->insert(['id' => (string) Str::uuid(), 'uuid' => (string) Str::uuid(), 'asset_id' => $id, 'type' => 'corrective', 'status' => 'open', 'description' => 'Motor', 'created_at' => now(), 'updated_at' => now()]);

    $maintenance = app(MaintenanceDuringRentalProbe::class)->run($rentalScope);
    expect($maintenance->attention)->toBeTrue()
        ->and(collect($maintenance->records)->pluck('entity_type')->all())->toContain('commercial_document', 'asset');

    $old = document('purchase_order', ['status' => 'approved', 'issue_date' => now()->subDays(200)->toDateString()]);
    $recent = document('purchase_order', ['status' => 'approved', 'issue_date' => now()->subDays(10)->toDateString()]);
    DB::table('commercial_document_items')->insert([
        ['id' => (string) Str::uuid(), 'commercial_document_id' => $old->id, 'product_id' => $product->id, 'asset_id' => null, 'quantity' => 2, 'unit_price' => 100, 'total' => 200, 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) Str::uuid(), 'commercial_document_id' => $recent->id, 'product_id' => $product->id, 'asset_id' => null, 'quantity' => 3, 'unit_price' => 130, 'total' => 390, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $purchase = app(PurchaseAboveHistoryProbe::class)->run(scopeFor('products.index'));
    expect($purchase->attention)->toBeTrue()
        ->and($purchase->amount)->toBe(90.0)
        ->and($purchase->amountClass)->toBe('saving');

    document('sale', ['status' => 'approved', 'subtotal' => 1000, 'discount' => 200, 'total' => 800, 'issue_date' => now()->toDateString()]);
    $discount = app(ExcessiveDiscountProbe::class)->run(scopeFor('operation.sales.index'));

    expect($discount->attention)->toBeTrue()
        ->and($discount->amount)->toBe(100.0)
        ->and($discount->amountClass)->toBe('estimate');

    expect($user)->not->toBeNull();
});

test('simulações de cancelamento e de compra usam dados reais e fórmulas determinísticas', function () {
    $rental = document('rental', ['status' => 'active', 'total' => 3000, 'start_date' => now()->subDays(10)->toDateString(), 'end_date' => now()->addDays(50)->toDateString()]);
    BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 2, 'period_start' => now()->addDays(5)->toDateString(), 'period_end' => now()->addDays(35)->toDateString(), 'due_date' => now()->addDays(35)->toDateString(), 'amount' => 1500, 'status' => 'pending']);

    $scope = scopeFor('commercial.rentals.index', ['entity_type' => 'commercial_document', 'id' => $rental->id]);
    $cancellation = app(SimulationCatalog::class)->find(auth()->user(), $scope, 'rental_cancellation')?->build($scope)?->toBlock();
    $lost = collect($cancellation['outputs'])->firstWhere('key', 'lost_revenue');

    expect($cancellation['baseline']['future_revenue'])->toEqual(1500)
        ->and(SafeExpression::evaluate($lost['simulated'], [...$cancellation['baseline'], 'fine_percent' => 20]))->toEqual(1200.0);

    $product = testProduct();
    $past = document('rental', ['status' => 'completed', 'start_date' => now()->subDays(40)->toDateString(), 'end_date' => now()->subDays(31)->toDateString(), 'total' => 500]);
    DB::table('commercial_document_items')->insert(['id' => (string) Str::uuid(), 'commercial_document_id' => $past->id, 'product_id' => $product->id, 'asset_id' => null, 'quantity' => 1, 'unit_price' => 500, 'total' => 500, 'created_at' => now(), 'updated_at' => now()]);

    $productScope = scopeFor('products.index', ['entity_type' => 'product', 'id' => $product->id]);
    $purchase = app(SimulationCatalog::class)->find(auth()->user(), $productScope, 'equipment_purchase')?->build($productScope)?->toBlock();

    expect($purchase['baseline']['daily_rate'])->toEqual(50.0)
        ->and(SafeExpression::evaluate(collect($purchase['outputs'])->firstWhere('key', 'monthly_revenue')['simulated'], [...$purchase['baseline'], 'occupancy' => 50]))->toEqual(750.0);

    $rental->update(['status' => 'cancelled']);
    expect(app(SimulationCatalog::class)->find(auth()->user(), $scope, 'rental_cancellation'))->toBeNull();
});

test('auditoria apresenta verificações reais e a correção sugerida passa pela aprovação antes de gravar', function () {
    $rental = document('rental', ['status' => 'active', 'total' => 500]);
    $cycle = BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 1, 'period_start' => now()->subDays(40)->toDateString(), 'period_end' => now()->subDays(10)->toDateString(), 'due_date' => now()->subDays(5)->toDateString(), 'amount' => 500, 'status' => 'pending']);

    CapabilityAugmentedAgent::fake([
        new ToolCall('call_1', 'PresentCopilotResultTool', ['blocks' => json_encode([
            ['type' => 'audit_report', 'summary' => 'Há faturamento pendente.', 'notes' => [
                ['check_ref' => 'commercial.unbilled_rental_cycles', 'explanation' => 'Receita usada e não cobrada.'],
            ]],
        ])]),
        'Um ciclo está sem faturamento.',
    ]);

    $response = $this->postJson(route('ai.chat.capabilities.run', 'audit'), ['context' => ['route' => 'commercial.rentals.index']])->assertOk();
    $report = AiConversation::query()->findOrFail($response->json('conversation.id'))->messages()->where('role', 'assistant')->first()->metadata['blocks'][0];
    $unbilled = collect($report['checks'])->firstWhere('check_ref', 'commercial.unbilled_rental_cycles');

    expect($report['type'])->toBe('audit_report')
        ->and($report['counts']['failed'])->toBeGreaterThanOrEqual(1)
        ->and($report['checks'][0]['status'])->toBe('failed')
        ->and($unbilled['explanation'])->toBe('Receita usada e não cobrada.')
        ->and($unbilled['correction'])->toBe(['check_key' => 'commercial.unbilled_rental_cycles', 'label' => 'Faturar o ciclo pendente']);

    CapabilityAugmentedAgent::fake([
        new ToolCall('call_2', 'BillRentalCycleTool', ['billing_cycle_id' => $cycle->id]),
    ]);

    $conversationId = $response->json('conversation.id');
    $this->postJson(route('ai.chat.capabilities.run', 'audit'), [
        'conversation_id' => $conversationId,
        'context' => ['route' => 'commercial.rentals.index'],
        'input' => ['check_key' => 'commercial.unbilled_rental_cycles'],
    ])->assertOk();

    $pending = AiConversation::query()->findOrFail($conversationId)->pending_approvals;

    expect($pending[0]['tool'])->toBe('BillRentalCycleTool')
        ->and($pending[0]['capability'])->toBe('audit')
        ->and(FinancialTitle::query()->where('billing_cycle_id', $cycle->id)->exists())->toBeFalse()
        ->and($cycle->fresh()->status)->toBe('pending');

    $this->postJson(route('ai.chat.confirm', $conversationId))->assertOk();
    $answer = AiConversation::query()->findOrFail($conversationId)->messages()->pluck('content')->implode("\n");

    expect($answer)->not->toContain('não pode mais ser executada')
        ->and($answer)->toContain('Ação concluída com sucesso')
        ->and(FinancialTitle::query()->where('billing_cycle_id', $cycle->id)->exists())->toBeTrue();
});

test('linha do tempo vem do histórico real e só destaca eventos existentes', function () {
    $rental = document('rental', ['status' => 'active', 'total' => 1000]);
    $rental->update(['discount' => 150, 'total' => 850]);

    $scope = scopeFor('commercial.rentals.index', ['entity_type' => 'commercial_document', 'id' => $rental->id]);
    $context = new ResultBlockContext(auth()->user(), $scope, ['timeline']);
    $change = collect($context->timeline()['events'])->firstWhere('kind', 'change');

    $validated = app(CopilotResultBlockValidator::class)->validate([
        ['type' => 'timeline', 'narrative' => 'Desconto concedido depois da criação.', 'highlights' => [
            ['event_id' => $change['id'], 'why' => 'Reduziu o total.'],
            ['event_id' => 'inventado:1', 'why' => 'Não existe.'],
        ]],
    ], $context);

    $events = collect($validated['blocks'][0]['events']);
    $total = collect($change['changes'])->firstWhere('field', 'total');

    expect($total['from'])->toEqual(1000)
        ->and($total['to'])->toEqual(850)
        ->and($events->where('highlight', true)->pluck('id')->all())->toBe([$change['id']])
        ->and($events->firstWhere('id', $change['id'])['why'])->toBe('Reduziu o total.');
});

test('recomendação sem evidência real é descartada', function () {
    document('service_order', ['status' => 'completed', 'total' => 300]);
    $context = new ResultBlockContext(auth()->user(), scopeFor('operation.service-orders.index'), ['recommendation_card']);

    $validated = app(CopilotResultBlockValidator::class)->validate([
        ['type' => 'recommendation_card', 'title' => 'Genérica', 'what' => 'Revise seus preços', 'why' => 'Sempre ajuda'],
        ['type' => 'recommendation_card', 'title' => 'Cobrar OS', 'what' => 'Faturar as OS concluídas', 'why' => 'R$ 300 parados', 'probe_refs' => ['operation.unbilled_service_orders']],
    ], $context);

    expect($validated['blocks'])->toHaveCount(1)
        ->and($validated['blocks'][0]['title'])->toBe('Cobrar OS')
        ->and($validated['errors'][0])->toContain('sem evidência');
});

test('referências a equipamento e ciclo abrem na tela dona do registro', function () {
    $product = testProduct();
    DB::table('assets')->insert(['id' => $assetId = (string) Str::uuid(), 'uuid' => (string) Str::uuid(), 'product_id' => $product->id, 'asset_tag' => 'BT-77', 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
    $rental = document('rental', ['status' => 'active']);
    $cycle = BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 1, 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'due_date' => '2026-11-05', 'amount' => 100, 'status' => 'pending']);

    $resolved = collect(app(RecordReferenceResolver::class)->resolveMany([
        ['entity_type' => 'asset', 'id' => $assetId],
        ['entity_type' => 'billing_cycle', 'id' => $cycle->id],
    ], auth()->user()))->keyBy('entity_type');

    expect($resolved['asset']['open'])->toBe(['route' => 'products.index', 'modal' => 'edit', 'record_id' => $product->id])
        ->and($resolved['billing_cycle']['open']['record_id'])->toBe($rental->id)
        ->and($resolved['billing_cycle']['open']['route'])->toBe('commercial.rentals.index');

    $restricted = userWithoutTenantPermissionsForAudit();
    expect(app(RecordReferenceResolver::class)->resolveMany([['entity_type' => 'asset', 'id' => $assetId]], $restricted))->toBe([])
        ->and(app(AuditCheckRegistry::class)->correctionFor('commercial.unbilled_rental_cycles', $restricted))->toBeNull();
});

function userWithoutTenantPermissionsForAudit(): User
{
    $user = User::factory()->create();
    $tenant = Tenant::query()->find('demo');
    $tenant->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant($tenant->getKey(), $user);

    $role = Role::query()->firstOrCreate(['name' => 'sem-permissoes-auditoria', 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions([]);
    $user->syncRoles([$role->name]);

    return $user;
}
