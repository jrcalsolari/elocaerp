<?php

use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Models\User;
use App\Models\Webhook;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\OAuth2\Server\ResourceServer;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->app->forgetInstance(ResourceServer::class);
});

test('onda 6: api v1 partners requer autenticação', function () {
    $response = $this->getJson('/api/v1/partners');

    $response->assertUnauthorized();
});

test('onda 6: api v1 partners retorna dados autenticado', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);

    $response = $this->getJson('/api/v1/partners');

    $response->assertOk();
    $response->assertJsonStructure(['data']);
});

test('onda 6: usuário autenticado pode listar webhooks', function () {
    actingAsTenantUser();

    $response = $this->get(route('platform.webhooks.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Platform/Webhooks/Index'));
});

test('onda 6: usuário autenticado pode criar, atualizar e excluir webhook', function () {
    actingAsTenantUser();

    $create = $this->post(route('platform.webhooks.store'), [
        'url' => 'https://example.com/hook',
        'events' => ['partner.created', 'partner.updated'],
        'secret' => 'segredo-inicial',
        'active' => true,
    ]);

    $create->assertRedirect(route('platform.webhooks.index'));

    $webhook = Webhook::query()->where('url', 'https://example.com/hook')->first();
    expect($webhook)->not->toBeNull();
    expect($webhook->event)->toBe('partner.created');
    expect($webhook->events)->toBe(['partner.created', 'partner.updated']);
    expect($webhook->getAttributes()['secret'] ?? null)->toBe('segredo-inicial');

    $this->put(route('platform.webhooks.update', $webhook), [
        'url' => 'https://example.com/hook-updated',
        'events' => ['partner.updated'],
        'secret' => '',
        'active' => false,
    ])->assertRedirect(route('platform.webhooks.index'));

    $updated = $webhook->fresh();
    expect($updated->event)->toBe('partner.updated');
    expect($updated->events)->toBe(['partner.updated']);
    expect($updated->getAttributes()['secret'] ?? null)->toBe('segredo-inicial');

    $this->delete(route('platform.webhooks.destroy', $webhook))
        ->assertRedirect(route('platform.webhooks.index'));

    expect(Webhook::query()->find($webhook->id))->toBeNull();
});

test('onda 6: listagem e overlay de webhook não vazam o segredo', function () {
    actingAsTenantUser();

    $webhook = withTenant(fn () => Webhook::query()->create([
        'url' => 'https://example.com/hook-secret',
        'event' => 'partner.created',
        'events' => ['partner.created', 'partner.updated'],
        'secret' => 'nao-deve-aparecer',
        'active' => true,
    ]));

    $this->get(route('platform.webhooks.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/Webhooks/Index')
            ->has('eventGroups')
            ->missing('items.data.0.secret'));

    $this->get(route('platform.webhooks.index', [
        '_modal' => 'edit',
        '_record' => $webhook->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/Webhooks/Index')
            ->has('modalProps.record')
            ->where('modalProps.record.id', $webhook->id)
            ->where('modalProps.record.has_secret', true)
            ->where('modalProps.record.events', ['partner.created', 'partner.updated'])
            ->missing('modalProps.record.secret')
            ->has('modalProps.eventGroups'));

    $this->get(route('platform.webhooks.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/Webhooks/Index')
            ->where('modalProps.record', null)
            ->has('modalProps.eventGroups'));
});

/**
 * Importa um CSV pelo assistente de importação (upload no bucket temporário → de/para → simulação → importação).
 *
 * @param  array<string, string>  $map
 * @return array<string, mixed>
 */
function wave6Import($test, string $entity, string $csv, array $map): array
{
    $key = 'demo/incoming/'.Str::uuid().'/dados.csv';
    Storage::disk(config('filesystems.temporary_disk'))->put($key, $csv);

    $test->post(route('imports.store', $entity), ['key' => $key, 'name' => 'dados.csv'])->assertSessionHasNoErrors();
    $run = session('import_run');

    $test->put(route('imports.update', $run['id']), [
        'sheet' => $run['sheet'],
        'header_row' => 1,
        'column_map' => $map,
        'options' => ['mode' => 'create_only', 'fk_policies' => []],
    ])->assertSessionHasNoErrors();

    $validated = session('import_run');
    expect($validated['errors'])->toBe([]);

    $test->post(route('imports.commit', $run['id']))->assertRedirect()->assertSessionHasNoErrors();

    return $validated;
}

test('onda 6: importação CSV de parceiros cria registros', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    wave6Import($this, 'partners', "name,email,document,type\nParceiro CSV,csv@test.com,12345678000195,pj\n", [
        'name' => 'name', 'email' => 'email', 'document' => 'document', 'type' => 'type',
    ]);

    withTenant(fn () => expect(Partner::query()->where('email', 'csv@test.com')->exists())->toBeTrue());
});

test('onda 6: importação CSV de parceiros respeita mapeamento de colunas customizado', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    wave6Import($this, 'partners.clients', "Nome completo;E-mail corporativo;CNPJ\nParceiro Mapeado;mapeado@test.com;11222333000181\n", [
        'Nome completo' => 'name', 'E-mail corporativo' => 'email', 'CNPJ' => 'document',
    ]);

    withTenant(fn () => expect(Partner::query()->where('email', 'mapeado@test.com')->exists())->toBeTrue());
});

test('onda 6: importação CSV de títulos financeiros respeita mapeamento customizado', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->firstOrFail());

    wave6Import($this, 'financial-titles.receivable', "Histórico;Cliente;Valor título;Data vencimento\nAluguel março;{$partner->id};1500,50;15/03/2026\n", [
        'Histórico' => 'description', 'Cliente' => 'partner_id', 'Valor título' => 'amount', 'Data vencimento' => 'due_date',
    ]);

    withTenant(function () {
        $title = FinancialTitle::query()->where('description', 'Aluguel março')->first();
        expect($title)->not->toBeNull()
            ->and((float) $title->amount)->toBe(1500.5)
            ->and($title->due_date?->format('Y-m-d'))->toBe('2026-03-15');
    });
});

test('onda 6: exportação CSV de parceiros, produtos e títulos retorna arquivo', function (string $route) {
    actingAsTenantUser();

    $response = $this->get(route($route, ['format' => 'csv']));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
})->with(['partners.export', 'products.export', 'financial.titles.export']);

test('onda 6: importação CSV de produtos respeita mapeamento customizado', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $taxGroup = withTenant(fn () => TaxGroup::query()->firstOrFail());
    $ncm = withTenant(fn () => Ncm::query()->create(['code' => '94013000', 'description' => 'Cadeiras giratórias']));

    wave6Import($this, 'products', "Produto;Código;Preço;NCM;Origem;Grupo tributário\nCadeira escritório;CAD-001;299,90;{$ncm->code};0;{$taxGroup->name}\n", [
        'Produto' => 'name', 'Código' => 'sku', 'Preço' => 'sale_price', 'NCM' => 'ncm_id', 'Origem' => 'origin', 'Grupo tributário' => 'default_tax_group_id',
    ]);

    withTenant(function () {
        $product = Product::query()->where('sku', 'CAD-001')->first();
        expect($product)->not->toBeNull()
            ->and($product->name)->toBe('Cadeira escritório')
            ->and((float) $product->sale_price)->toBe(299.9);
    });
});

test('onda 6: report hub show legado redireciona ao index', function () {
    actingAsTenantUser();

    $response = $this->get(route('platform.report-hub.show', 'cadastros'));

    $response->assertRedirect(route('platform.report-hub.index'));
});

test('onda 6: usuário autenticado pode acessar PDV', function () {
    actingAsTenantUser();

    $response = $this->get(route('platform.pdv.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Platform/Pdv/RegisterPicker'));
});

test('onda 6: pdv quick sale e close cash funcionam', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $account = FinancialAccount::query()->firstOrCreate(
        ['name' => 'Caixa Filiais'],
        ['type' => 'cash', 'balance' => 0, 'active' => true],
    );
    $product = Product::query()->firstOrFail();
    $product->update(['pdv_enabled' => true, 'is_service' => true]);

    PaymentMethod::query()->updateOrCreate(
        ['name' => 'Dinheiro'],
        [
            'type' => 'cash',
            'active' => true,
            'auto_confirm' => 'always',
            'available_pdv' => true,
            'financial_account_id' => $account->id,
        ],
    );

    $register = PdvRegister::query()->firstOrCreate(
        ['name' => 'Caixa 01 — Onda 6', 'branch_id' => $branch->id],
        [
            'code' => 'CX-O6',
            'financial_account_id' => $account->id,
            'active' => true,
        ],
    );

    $this->post(route('platform.pdv.open-cash'), [
        'pdv_register_id' => $register->id,
        'opening_balance' => 100,
        'post_to_financial' => false,
    ])->assertRedirect(route('platform.pdv.index'));

    $session = PdvCashSession::query()->where('status', 'open')->first();

    expect($session)->not->toBeNull();
    expect($product)->not->toBeNull();

    $this->post(route('platform.pdv.quick-sale'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => 100,
        'payment_method' => 'Dinheiro',
    ])->assertRedirect(route('platform.pdv.index'));

    expect(CommercialDocument::query()->where('type', 'sale')->count())->toBeGreaterThan(0);

    $this->post(route('platform.pdv.close-cash', $session), [
        'counted_balance' => 200,
    ])->assertRedirect();

    expect($session->fresh()->status)->toBe('closed');
});

test('onda 6: importação OFX sugere matches com títulos', function () {
    actingAsTenantUser();

    $ofx = <<<'OFX'
<OFX>
<STMTTRN>
<TRNTYPE>CREDIT
<DTPOSTED>20260115
<TRNAMT>1050.00
<FITID>demo-1
<MEMO>Locação LOC-2026-001 - ciclo 1
</STMTTRN>
</OFX>
OFX;

    $file = UploadedFile::fake()->createWithContent('extrato.ofx', $ofx);

    $response = $this->post(route('platform.bank-reconciliation.ofx'), [
        'file' => $file,
    ]);

    $response->assertRedirect(route('platform.bank-reconciliation.index'));
    expect($response->getSession()->get('ofxResult.matches.0.matched'))->toBeTrue();
});

test('onda 6: OFX sem lançamentos não inventa transação de exemplo', function () {
    actingAsTenantUser();

    $file = UploadedFile::fake()->createWithContent('extrato-vazio.ofx', '<OFX><BANKMSGSRSV1></BANKMSGSRSV1></OFX>');

    $response = $this->post(route('platform.bank-reconciliation.ofx'), [
        'file' => $file,
    ]);

    $response->assertRedirect(route('platform.bank-reconciliation.index'));
    expect($response->getSession()->get('ofxResult.transactions'))->toBe([]);
    expect($response->getSession()->get('ofxResult.matches'))->toBe([]);
});

test('onda 6: report hub detalhe de card usa props locais no index', function () {
    actingAsTenantUser();

    $response = $this->get(route('platform.report-hub.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Platform/ReportHub/Index')
        ->has('hubReports.cadastros')
        ->missing('hubStats'));
});
