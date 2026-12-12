<?php

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\Commercial\RentalAdjustmentDueProbe;
use App\Ai\Capabilities\Probes\Commercial\UnchargedContractPenaltiesProbe;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Audit\ChargeContractPenaltyTool;
use App\Ai\Tools\CommercialDocuments\GetCommercialDocumentTool;
use App\Enums\FinancialTitleChargeKind;
use App\Http\Requests\Commercial\StoreCommercialDocumentRequest;
use App\Models\BillingCycle;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Commercial\ContractPenaltyService;
use App\Services\Commercial\RentalAdjustmentService;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Support\Commercial\CommercialDocumentDuplicatePayload;
use App\Support\Organization\LocationAccess;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function termsScope(): CapabilityScope
{
    return CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'commercial.rentals.index']));
}

/**
 * Locação com cliente e um item, no valor recorrente informado.
 *
 * @param  array<string, mixed>  $attributes
 */
function termsRental(array $attributes = [], float $total = 1000): CommercialDocument
{
    $rental = CommercialDocument::query()->create(array_merge([
        'type' => 'rental',
        'status' => 'active',
        'number' => 'LOC-T-'.Str::random(5),
        'start_date' => now()->subMonths(13)->toDateString(),
        'end_date' => now()->addYear()->toDateString(),
        'subtotal' => $total,
        'total' => $total,
    ], $attributes));

    $partner = Partner::query()->create(['legal_name' => 'Cliente contrato', 'name' => 'Cliente contrato', 'type' => 'pj', 'is_client' => true, 'status' => 'active']);
    $rental->parties()->create(['partner_id' => $partner->id, 'role' => 'customer']);
    $rental->items()->create(['product_id' => Product::query()->value('id'), 'description' => 'Equipamento', 'quantity' => 1, 'unit_price' => $total, 'total' => $total]);

    return $rental->fresh();
}

function termsShip(CommercialDocument $rental): void
{
    $shipment = Shipment::query()->create(['origin_document_id' => $rental->id, 'status' => 'delivered', 'number' => 'REM-'.Str::random(5), 'occurred_at' => now()->subMonths(2)]);
    $shipment->items()->create(['product_id' => $rental->items->first()->product_id, 'description' => 'Equipamento', 'quantity' => 1, 'unit_price' => 0, 'total' => 0]);
}

function termsReturn(CommercialDocument $rental, CarbonImmutable $when): void
{
    $return = ReturnEntry::query()->create(['origin_document_id' => $rental->id, 'status' => 'received', 'number' => 'DEV-'.Str::random(5), 'occurred_at' => $when]);
    $return->items()->create(['product_id' => $rental->items->first()->product_id, 'description' => 'Equipamento', 'quantity' => 1, 'unit_price' => 0, 'total' => 0]);
}

test('condições contratuais são validadas e o reajuste fixo exige percentual', function () {
    $rules = (new StoreCommercialDocumentRequest)->rules();

    expect(Validator::make(['adjustment_index' => 'fixed'], $rules)->errors()->keys())->toContain('adjustment_percent')
        ->and(Validator::make(['adjustment_index' => 'selic'], $rules)->errors()->keys())->toContain('adjustment_index')
        ->and(Validator::make(['early_termination_penalty_percent' => 150, 'late_return_daily_fee' => -1], $rules)->errors()->keys())
        ->toContain('early_termination_penalty_percent', 'late_return_daily_fee')
        ->and(Validator::make(['adjustment_index' => 'ipca', 'adjustment_frequency_months' => 12, 'early_termination_penalty_percent' => 20, 'late_return_daily_fee' => 50], $rules)->passes())->toBeTrue();

    $normalized = function (array $input): array {
        $request = StoreCommercialDocumentRequest::create('/', 'POST', $input);
        (fn () => $this->prepareForValidation())->call($request);

        return $request->only(['adjustment_index', 'adjustment_percent', 'adjustment_frequency_months', 'adjustment_base_date']);
    };

    expect($normalized(['adjustment_index' => 'ipca', 'adjustment_percent' => 5, 'adjustment_frequency_months' => 12]))
        ->toMatchArray(['adjustment_index' => 'ipca', 'adjustment_percent' => null, 'adjustment_frequency_months' => 12])
        ->and($normalized(['adjustment_index' => '', 'adjustment_percent' => 5, 'adjustment_frequency_months' => 12, 'adjustment_base_date' => '2026-01-01']))
        ->toBe(['adjustment_index' => null, 'adjustment_percent' => null, 'adjustment_frequency_months' => null, 'adjustment_base_date' => null])
        ->and($normalized(['adjustment_index' => 'fixed', 'adjustment_percent' => 5])['adjustment_percent'])->toBe(5);
});

test('reajuste que ainda não venceu é recusado com a data em que vence', function () {
    $rental = termsRental(['adjustment_index' => 'fixed', 'adjustment_percent' => 5, 'start_date' => now()->subMonths(3)->toDateString()]);
    $due = CarbonImmutable::parse($rental->start_date)->addMonthsNoOverflow(12)->format('d/m/Y');

    expect(fn () => app(RentalAdjustmentService::class)->apply($rental))->toThrow(InvalidArgumentException::class, "só vence em {$due}")
        ->and((float) $rental->fresh()->total)->toEqual(1000.0);
});

test('reajuste fixo vencido aparece com o aumento calculado e é aplicado a itens, total e ciclos futuros', function () {
    $rental = termsRental(['adjustment_index' => 'fixed', 'adjustment_percent' => 10, 'adjustment_frequency_months' => 12]);
    $indexed = termsRental(['adjustment_index' => 'ipca', 'adjustment_frequency_months' => 12], 500);
    termsRental(['adjustment_index' => 'fixed', 'adjustment_percent' => 5, 'start_date' => now()->subMonths(3)->toDateString()]);
    $future = BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 2, 'period_start' => now()->addDays(5)->toDateString(), 'period_end' => now()->addMonth()->toDateString(), 'due_date' => now()->addMonth()->toDateString(), 'amount' => 1000, 'status' => 'pending']);
    $past = BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 1, 'period_start' => now()->subMonths(13)->toDateString(), 'period_end' => now()->subMonths(12)->toDateString(), 'due_date' => now()->subMonths(12)->toDateString(), 'amount' => 1000, 'status' => 'invoiced']);
    $oldPrice = BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 3, 'period_start' => now()->subDays(20)->toDateString(), 'period_end' => now()->addDays(4)->toDateString(), 'due_date' => now()->subDays(2)->toDateString(), 'amount' => 1000, 'status' => 'invoiced']);

    $result = app(RentalAdjustmentDueProbe::class)->run(termsScope());

    expect($result->count)->toBe(2)
        ->and($result->amount)->toEqual(100.0)
        ->and($result->facts)->toMatchArray(['fixed_contracts' => 1, 'indexed_contracts' => 1, 'recurring_increase_per_period' => 100.0]);

    $service = app(RentalAdjustmentService::class);

    expect(fn () => $service->preview($indexed))->toThrow(InvalidArgumentException::class, 'percentual oficial');

    $applied = $service->apply($rental);
    $anniversary = CarbonImmutable::parse($rental->start_date)->addMonthsNoOverflow(12)->toDateString();
    $rental->refresh();

    expect($applied)->toMatchArray(['percent' => 10.0, 'total_before' => 1000.0, 'total_after' => 1100.0, 'cycles' => 1, 'effective_date' => $anniversary])
        ->and((float) $rental->total)->toEqual(1100.0)
        ->and((float) $rental->items->first()->unit_price)->toEqual(1100.0)
        ->and($rental->last_adjusted_at->toDateString())->toBe($anniversary)
        ->and((float) $rental->adjustment_percent)->toEqual(10.0)
        ->and((float) $future->fresh()->amount)->toEqual(1100.0)
        ->and((float) $past->fresh()->amount)->toEqual(1000.0)
        ->and((float) $oldPrice->fresh()->amount)->toEqual(1000.0)
        ->and($applied['underbilled'])->toMatchArray(['billed_at_old_price' => 1000.0, 'difference' => 100.0, 'cycles' => 1, 'cycle_ids' => [(string) $oldPrice->id]])
        ->and($service->isDue($rental))->toBeFalse()
        ->and(fn () => $service->apply($rental))->toThrow(InvalidArgumentException::class, 'só vence em');

    $penalties = app(ContractPenaltyService::class);

    expect($penalties->adjustmentDifference($rental))->toMatchArray(['gross' => 100.0, 'due' => 100.0]);

    $difference = $penalties->charge($rental, FinancialTitleChargeKind::AdjustmentDifference);

    expect($difference->charge_kind)->toBe('adjustment_difference')
        ->and((float) $difference->amount)->toEqual(100.0)
        ->and($difference->notes)->toContain('1 ciclo(s) faturado(s) pelo preço antigo')
        ->and($penalties->adjustmentDifference($rental->fresh())['due'])->toEqual(0.0);

    $service->apply($indexed, 4.5);

    expect((float) $indexed->fresh()->total)->toEqual(522.5)
        ->and((float) $indexed->fresh()->adjustment_percent)->toEqual(4.5)
        ->and(app(RentalAdjustmentDueProbe::class)->run(termsScope())->attention)->toBeFalse();
});

test('multa por atraso cresce enquanto o equipamento está com o cliente e não é cobrada duas vezes', function () {
    $rental = termsRental(['end_date' => now()->subDays(5)->toDateString(), 'late_return_daily_fee' => 50]);
    $notShipped = termsRental(['end_date' => now()->subDays(5)->toDateString(), 'late_return_daily_fee' => 50]);
    termsShip($rental);

    $assessment = app(ContractPenaltyService::class)->lateReturn($rental->fresh());

    expect($assessment)->toMatchArray(['days' => 5, 'gross' => 250.0, 'due' => 250.0, 'still_out' => true])
        ->and(app(ContractPenaltyService::class)->lateReturn($notShipped))->toBeNull();

    $probe = app(UnchargedContractPenaltiesProbe::class)->run(termsScope());

    expect($probe->count)->toBe(1)
        ->and($probe->amount)->toEqual(250.0)
        ->and($probe->facts['still_out'])->toBe(1);

    $title = app(ContractPenaltyService::class)->charge($rental->fresh(), FinancialTitleChargeKind::LateReturnPenalty);

    expect($title->charge_kind)->toBe('late_return_penalty')
        ->and($title->type->value)->toBe('receivable')
        ->and((float) $title->amount)->toEqual(250.0)
        ->and($title->commercial_document_id)->toBe($rental->id)
        ->and($title->notes)->toContain('5 dia(s) de atraso')
        ->and(app(UnchargedContractPenaltiesProbe::class)->run(termsScope())->attention)->toBeFalse()
        ->and(fn () => app(ContractPenaltyService::class)->charge($rental->fresh(), FinancialTitleChargeKind::LateReturnPenalty))
        ->toThrow(InvalidArgumentException::class);

    termsReturn($rental, CarbonImmutable::today()->subDays(2));

    expect(app(ContractPenaltyService::class)->lateReturn($rental->fresh()))->toMatchArray(['days' => 3, 'still_out' => false, 'due' => 0.0]);
});

test('multa rescisória usa o valor restante proporcional desde a devolução antecipada', function () {
    $rental = termsRental([
        'status' => 'completed',
        'end_date' => now()->addDays(30)->toDateString(),
        'early_termination_penalty_percent' => 10,
        'metadata' => ['billing_frequency' => '7 days'],
    ], 70);
    termsShip($rental);
    termsReturn($rental, CarbonImmutable::today());

    $assessment = app(ContractPenaltyService::class)->earlyTermination($rental->fresh());

    expect($assessment)->toMatchArray(['remaining_days' => 30, 'period_days' => 7, 'remaining_value' => 300.0, 'gross' => 30.0, 'due' => 30.0])
        ->and(app(ContractPenaltyService::class)->earlyTermination(termsRental(['early_termination_penalty_percent' => 10])))->toBeNull()
        ->and(app(ContractPenaltyService::class)->earlyTermination(
            termsRental(['early_termination_penalty_percent' => 10, 'end_date' => now()->addDays(30)->toDateString()]),
            CarbonImmutable::today(),
        ))->toBeNull();
});

test('cobrança de multa passa pela aprovação com o valor do servidor e respeita a permissão', function () {
    $rental = termsRental(['end_date' => now()->subDays(4)->toDateString(), 'late_return_daily_fee' => 25]);
    termsShip($rental);
    $tool = app(ChargeContractPenaltyTool::class);
    $request = new Request(['rental_id' => $rental->id, 'kind' => 'late_return_penalty']);

    $approval = (fn () => $this->needsApproval($request))->call($tool);

    expect($approval)->toBeInstanceOf(Approval::class)
        ->and($approval->reason)->toContain('R$ 100,00')
        ->and(app(AuditCheckRegistry::class)->correctionFor('commercial.uncharged_contract_penalties', auth()->user()))
        ->toMatchArray(['label' => 'Cobrar multa ou diferença do contrato']);

    $user = User::factory()->create(['email_verified_at' => now(), 'is_master' => false]);
    tenant()->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant(tenant()->getKey(), $user);
    $role = Role::query()->firstOrCreate(['name' => 'so-locacao', 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions(['ai.use', 'commercial.rentals.view']);
    $user->syncRoles([$role->name]);
    $this->actingAs($user);

    expect((string) $tool->handle($request))->toContain('Sem permissão')
        ->and(app(AuditCheckRegistry::class)->correctionFor('commercial.uncharged_contract_penalties', $user))->toBeNull()
        ->and(FinancialTitle::query()->where('commercial_document_id', $rental->id)->exists())->toBeFalse();
});

test('reajustes acumulados compõem a diferença de ciclos já faturados pelo preço antigo', function () {
    $rental = termsRental(['adjustment_index' => 'fixed', 'adjustment_percent' => 10, 'adjustment_frequency_months' => 12, 'start_date' => now()->subMonths(25)->toDateString()]);
    BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 1, 'period_start' => now()->subDays(20)->toDateString(), 'period_end' => now()->addDays(10)->toDateString(), 'due_date' => now()->subDays(2)->toDateString(), 'amount' => 1000, 'status' => 'invoiced']);
    $service = app(RentalAdjustmentService::class);

    $first = $service->apply($rental);
    $second = $service->apply($rental->fresh());

    expect($first['underbilled']['difference'])->toEqual(100.0)
        ->and($second['underbilled']['difference'])->toEqual(110.0)
        ->and((float) $rental->fresh()->total)->toEqual(1210.0)
        ->and(app(ContractPenaltyService::class)->adjustmentDifference($rental->fresh()))->toMatchArray(['gross' => 210.0, 'due' => 210.0]);
});

test('locação em rascunho ou aguardando aprovação não reajusta nem aparece como reajuste vencido', function () {
    $draft = termsRental(['status' => 'draft', 'adjustment_index' => 'fixed', 'adjustment_percent' => 10]);
    termsRental(['status' => 'pending', 'adjustment_index' => 'fixed', 'adjustment_percent' => 10]);

    expect(fn () => app(RentalAdjustmentService::class)->apply($draft))->toThrow(InvalidArgumentException::class, 'ainda não está vigente')
        ->and(app(RentalAdjustmentDueProbe::class)->run(termsScope())->count)->toBe(0);
});

test('duplicar locação reajustada não leva o histórico de reajustes nem a data-base', function () {
    $rental = termsRental(['adjustment_index' => 'fixed', 'adjustment_percent' => 10, 'adjustment_base_date' => now()->subMonths(13)->toDateString()]);
    BillingCycle::query()->create(['commercial_document_id' => $rental->id, 'cycle_number' => 1, 'period_start' => now()->subDays(20)->toDateString(), 'period_end' => now()->addDays(10)->toDateString(), 'due_date' => now()->subDays(2)->toDateString(), 'amount' => 1000, 'status' => 'invoiced']);
    app(RentalAdjustmentService::class)->apply($rental);

    $payload = CommercialDocumentDuplicatePayload::from($rental->fresh());

    expect($rental->fresh()->metadata['adjustments'] ?? [])->toHaveCount(1)
        ->and($payload['metadata'])->not->toHaveKey('adjustments')
        ->and($payload['adjustment_base_date'])->toBeNull()
        ->and($payload['adjustment_index'])->toBe('fixed');
});

test('registro aberto e leitura do documento respeitam as filiais do usuário', function () {
    $branchId = (string) Branch::query()->value('id');
    $rental = termsRental(['branch_id' => $branchId, 'adjustment_index' => 'ipca', 'late_return_daily_fee' => 30]);
    $context = fn () => AiAssistantContext::fromArray(['route' => 'commercial.rentals.index', 'record' => ['entity_type' => 'commercial_document', 'id' => $rental->id]]);
    $read = fn () => json_decode((string) app(GetCommercialDocumentTool::class, ['context' => $context()])->handle(new Request(['id' => $rental->id])), true);

    expect($context()->currentRecord())->toBe(['entity_type' => 'commercial_document', 'id' => $rental->id])
        ->and($read()['document'])->toMatchArray(['adjustment_index' => 'ipca', 'late_return_daily_fee' => 30]);

    /** Simula uma requisição web (fora do console) de usuário restrito a outra filial. */
    (fn () => $this->isRunningInConsole = false)->call(app());
    $restricted = new LocationAccess;
    (fn () => [$this->fullAccess, $this->branchIds, $this->warehouseIds] = [false, [(string) Str::uuid()], []])->call($restricted);
    app()->instance(LocationAccess::class, $restricted);

    expect($context()->currentRecord())->toBeNull()
        ->and($read())->toBe(['error' => 'Documento não encontrado.']);
});
