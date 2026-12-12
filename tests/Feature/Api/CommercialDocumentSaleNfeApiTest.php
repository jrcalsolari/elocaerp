<?php

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Fiscal\FiscalSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/SaleBillingFixtures.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    withTenant(function () {
        app(FiscalSettingService::class)->sync([
            'auto_emit_sale_nfe_mode' => '1',
            'auto_emit_service_order_nfse_mode' => '0',
        ]);
    });
});

function managerApiToken(): string
{
    $response = test()->postJson(route('api.auth.token.store'), [
        'email' => 'admin@gestaohub.test',
        'password' => 'password',
        'device_name' => 'pest-sale-nfe',
    ], [
        'X-LocERP-Field-App' => 'manager',
    ]);

    $response->assertCreated();

    return (string) $response->json('access_token');
}

function demoSaleWithItemsForApi(): CommercialDocument
{
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'partner' => $partner, 'product' => $product] = saleBillingFixture();

    test()->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 25,
            'total' => 25,
        ]],
    ])->assertRedirect();

    $sale = CommercialDocument::query()
        ->where('type', CommercialDocumentType::Sale)
        ->latest()
        ->first();

    expect($sale)->not->toBeNull();

    return $sale;
}

test('commercial document show includes sale_nfe payload for sales', function () {
    $sale = demoSaleWithItemsForApi();
    $token = managerApiToken();

    $response = test()->withToken($token)
        ->getJson("/api/v1/commercial-documents/{$sale->id}");

    $response->assertOk()
        ->assertJsonPath('data.type', 'sale')
        ->assertJsonPath('data.sale_nfe.can_danfe', true)
        ->assertJsonStructure([
            'data' => [
                'sale_nfe' => [
                    'can_danfe',
                    'is_authorized',
                    'is_preview',
                ],
            ],
        ]);
});

test('manager token can download pre danfe pdf for sale with items', function () {
    $sale = demoSaleWithItemsForApi();
    $token = managerApiToken();

    $response = test()->withToken($token)
        ->get("/api/v1/commercial-documents/{$sale->id}/nfe/danfe");

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});

test('nfe danfe returns 404 for non sale commercial document', function () {
    $quotation = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->first());

    expect($quotation)->not->toBeNull();

    $token = managerApiToken();

    test()->withToken($token)
        ->get("/api/v1/commercial-documents/{$quotation->id}/nfe/danfe")
        ->assertNotFound();
});
