<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FiscalDocument;
use App\Models\FiscalNumberSequence;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Fiscal\FiscalNumberingService;
use App\Services\Organization\BranchService;
use App\Services\Organization\CompanyOnboardingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

/**
 * Decisão de 2026-12-14 (W2-PDV): NFC-e do PDV configurada por filial; todos os caixas da filial
 * seguem a filial e compartilham a mesma série/sequência de NFC-e.
 */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('services da filial e da prontidão fiscal resolvem no container sem ciclo de injeção', function () {
    expect(app(BranchService::class))->toBeInstanceOf(BranchService::class)
        ->and(app(FiscalEmissionReadinessService::class))->toBeInstanceOf(FiscalEmissionReadinessService::class)
        ->and(app(CompanyOnboardingService::class))->toBeInstanceOf(CompanyOnboardingService::class);
});

function nfceByBranchRegister(Branch $branch, string $name): PdvRegister
{
    $account = FinancialAccount::query()->firstOrCreate(
        ['name' => 'Caixa Filiais'],
        ['type' => 'cash', 'balance' => 0, 'active' => true],
    );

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

    return PdvRegister::query()->create([
        'name' => $name,
        'branch_id' => $branch->id,
        'financial_account_id' => $account->id,
        'active' => true,
    ]);
}

/**
 * @return array<string, mixed>
 */
function nfceByBranchSalePayload(): array
{
    $product = Product::query()->where('is_service', false)->firstOrFail();
    $product->update(['pdv_enabled' => true, 'status' => 'active', 'is_service' => true]);

    return [
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 40,
            'discount' => 0,
        ]],
        'payment_method' => 'Dinheiro',
        'payment_terms' => 'cash',
        'installments_count' => 1,
        'discount' => 0,
        'transmit' => true,
    ];
}

/**
 * SEFAZ simulada: a NFC-e recebe número pela numeração real da filial e volta com o status pedido.
 */
function fakeNfceTransmission(string $status): void
{
    $mock = Mockery::mock(FiscalDocumentService::class);
    $mock->shouldReceive('emitFromOrigin')->andReturnUsing(function (CommercialDocument $origin) use ($status) {
        $allocation = app(FiscalNumberingService::class)->allocate($origin->branch, FiscalDocumentType::Nfce);

        return FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfce,
            'status' => $status,
            'status_code' => $status === 'authorized' ? '100' : null,
            'status_message' => $status === 'authorized' ? 'Autorizado o uso da NFC-e' : 'Aguardando retorno da SEFAZ',
            'commercial_document_id' => $origin->id,
            'branch_id' => $origin->branch_id,
            'number' => $allocation['number'],
            'series' => $allocation['series'],
            'environment' => $allocation['environment'],
            'total' => $origin->total,
            'subtotal' => $origin->total,
        ]);
    });
    app()->instance(FiscalDocumentService::class, $mock);
}

test('filial com NFC-e ligada deixa a venda do PDV em aberto até a NFC-e autorizar', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $branch->update(['nfce_emission_enabled' => true]);
    $register = nfceByBranchRegister($branch, 'Caixa NFC-e ligada');
    fakeNfceTransmission('processing');

    $this->post(route('platform.pdv.open-cash'), ['pdv_register_id' => $register->id, 'opening_balance' => 0]);
    $this->post(route('platform.pdv.finalize-sale'), nfceByBranchSalePayload())->assertRedirect();

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->firstOrFail();

    expect($sale->status)->toBe(CommercialDocumentStatus::Draft->value)
        ->and($sale->fiscalDocuments()->where('type', FiscalDocumentType::Nfce)->count())->toBe(1);

    $this->get(route('platform.pdv.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('terminal.emitNfceMode', '1')
            ->where('terminal.openSale.id', $sale->id)
        );
});

test('filial com NFC-e desligada finaliza a venda do PDV sem NFC-e', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $branch->update(['nfce_emission_enabled' => false]);
    $register = nfceByBranchRegister($branch, 'Caixa sem NFC-e');

    $mock = Mockery::mock(FiscalDocumentService::class);
    $mock->shouldNotReceive('emitFromOrigin');
    app()->instance(FiscalDocumentService::class, $mock);

    $this->post(route('platform.pdv.open-cash'), ['pdv_register_id' => $register->id, 'opening_balance' => 0]);
    $this->post(route('platform.pdv.finalize-sale'), nfceByBranchSalePayload())
        ->assertRedirect(route('platform.pdv.index'))
        ->assertSessionHas('success', 'Venda finalizada com sucesso!');

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->firstOrFail();

    expect($sale->status)->toBe(CommercialDocumentStatus::Approved->value)
        ->and(FiscalDocument::query()->where('commercial_document_id', $sale->id)->exists())->toBeFalse();

    $this->get(route('platform.pdv.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('terminal.emitNfceMode', '0'));
});

test('ligar a NFC-e numa filial sem certificado, CSC ou numeração retorna 422 com o que falta', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', false)->whereNull('csc')->firstOrFail();

    $this->putJson(route('branches.update', $branch), [
        'name' => $branch->name,
        'nfce_emission_enabled' => true,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('nfce_emission_enabled')
        ->assertJson(fn ($json) => $json
            ->where('errors.nfce_emission_enabled.0', fn (string $message) => str_contains($message, 'certificado digital A1')
                && str_contains($message, 'CSC e o ID do CSC')
                && str_contains($message, 'numeração da NFC-e'))
            ->etc()
        );

    expect($branch->fresh()->nfce_emission_enabled)->toBeFalse();
});

test('filial pronta consegue ligar a NFC-e no PDV', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $readiness = Mockery::mock(app(FiscalEmissionReadinessService::class))->makePartial();
    $readiness->shouldReceive('nfcePdvGaps')->andReturn([]);
    app()->instance(FiscalEmissionReadinessService::class, $readiness);

    $this->put(route('branches.update', $branch), [
        'name' => $branch->name,
        'nfce_emission_enabled' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($branch->fresh()->nfce_emission_enabled)->toBeTrue();
});

test('prontidão da NFC-e no PDV exige a numeração da NFC-e da filial', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('is_main', false)->whereNull('csc')->firstOrFail();

    $gaps = app(FiscalEmissionReadinessService::class)->nfcePdvGaps($branch);

    expect($gaps)->not->toBeEmpty()
        ->and(collect($gaps)->contains(fn (string $gap) => str_contains($gap, 'numeração da NFC-e')))->toBeTrue();

    FiscalNumberSequence::query()->create([
        'branch_id' => $branch->id,
        'type' => FiscalDocumentType::Nfce->value,
        'series' => '1',
        'environment' => $branch->fiscal_environment ?? 'homologation',
        'next_number' => 10,
    ]);

    expect(collect(app(FiscalEmissionReadinessService::class)->nfcePdvGaps($branch))
        ->contains(fn (string $gap) => str_contains($gap, 'numeração da NFC-e')))->toBeFalse();
});

test('dois caixas da mesma filial usam a mesma série e números sequenciais de NFC-e sem repetir', function () {
    $userA = actingAsTenantUser();
    $userB = actingAsTenantUser(User::factory()->create());

    $branch = Branch::query()->where('is_main', true)->firstOrFail();
    $branch->update(['nfce_emission_enabled' => true]);
    $environment = $branch->fiscal_environment ?? 'homologation';

    FiscalNumberSequence::query()->updateOrCreate(
        ['branch_id' => $branch->id, 'type' => FiscalDocumentType::Nfce->value, 'series' => '1', 'environment' => $environment],
        ['next_number' => 8000],
    );

    $registerA = nfceByBranchRegister($branch, 'Caixa A — NFC-e');
    $registerB = nfceByBranchRegister($branch, 'Caixa B — NFC-e');
    fakeNfceTransmission('authorized');
    $payload = nfceByBranchSalePayload();

    $this->actingAs($userA)->post(route('platform.pdv.open-cash'), ['pdv_register_id' => $registerA->id, 'opening_balance' => 0]);
    $this->actingAs($userB)->post(route('platform.pdv.open-cash'), ['pdv_register_id' => $registerB->id, 'opening_balance' => 0]);

    expect(PdvCashSession::query()->where('status', 'open')->whereIn('pdv_register_id', [$registerA->id, $registerB->id])->count())->toBe(2);

    foreach ([$userA, $userB, $userA, $userB] as $user) {
        $this->actingAs($user)->post(route('platform.pdv.finalize-sale'), $payload)
            ->assertSessionHas('success', 'NFC-e autorizada. Venda confirmada.');
    }

    $pdvSaleIds = CommercialDocument::query()
        ->whereIn('pdv_session_id', PdvCashSession::query()->whereIn('pdv_register_id', [$registerA->id, $registerB->id])->select('id'))
        ->pluck('id');

    $nfces = FiscalDocument::query()
        ->where('branch_id', $branch->id)
        ->where('type', FiscalDocumentType::Nfce)
        ->whereIn('commercial_document_id', $pdvSaleIds)
        ->orderByRaw('CAST(number AS INTEGER)')
        ->get();

    $registersBySale = CommercialDocument::query()
        ->whereIn('id', $nfces->pluck('commercial_document_id'))
        ->with('pdvSession')
        ->get()
        ->mapWithKeys(fn (CommercialDocument $sale) => [$sale->id => $sale->pdvSession?->pdv_register_id]);

    expect($nfces->pluck('number')->all())->toBe(['8000', '8001', '8002', '8003'])
        ->and($nfces->pluck('series')->unique()->all())->toBe(['1'])
        ->and($nfces->map(fn ($nfce) => $registersBySale[$nfce->commercial_document_id])->unique()->sort()->values()->all())
        ->toBe(collect([$registerA->id, $registerB->id])->sort()->values()->all())
        ->and(FiscalNumberSequence::query()
            ->where('branch_id', $branch->id)
            ->where('type', FiscalDocumentType::Nfce->value)
            ->where('series', '1')
            ->where('environment', $environment)
            ->value('next_number'))->toBe(8004);

    // Sequência defasada (como numa corrida entre caixas): a alocação pula o número já usado, nunca repete.
    FiscalNumberSequence::query()
        ->where('branch_id', $branch->id)
        ->where('type', FiscalDocumentType::Nfce->value)
        ->update(['next_number' => 8002]);

    expect(app(FiscalNumberingService::class)->allocate($branch->fresh(), FiscalDocumentType::Nfce)['number'])->toBe('8004');
});

test('migração leva o modo global de NFC-e ligado para todas as filiais e remove a chave global', function () {
    withTenant(function () {
        $migration = require database_path('migrations/tenant/2026_12_14_100000_add_nfce_emission_enabled_to_branches.php');

        $migration->down();
        TenantSetting::query()->updateOrCreate(['key' => 'pdv.emit_nfce_mode'], ['value' => '1']);
        $migration->up();

        expect(Branch::query()->where('nfce_emission_enabled', false)->exists())->toBeFalse()
            ->and(Branch::query()->count())->toBeGreaterThan(0)
            ->and(TenantSetting::query()->where('key', 'pdv.emit_nfce_mode')->exists())->toBeFalse();

        $migration->down();
        TenantSetting::query()->updateOrCreate(['key' => 'pdv.emit_nfce_mode'], ['value' => '0']);
        $migration->up();

        expect(Branch::query()->where('nfce_emission_enabled', true)->exists())->toBeFalse()
            ->and(TenantSetting::query()->where('key', 'pdv.emit_nfce_mode')->exists())->toBeFalse();
    });
});
