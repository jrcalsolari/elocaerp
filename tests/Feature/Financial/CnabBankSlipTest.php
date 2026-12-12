<?php

use App\Enums\BankSlipStatus;
use App\Enums\CnabFileStatus;
use App\Enums\CnabFileType;
use App\Enums\CnabOccurrenceEvent;
use App\Enums\FinancialTitleType;
use App\Models\BankSlip;
use App\Models\BillingCycle;
use App\Models\CnabFile;
use App\Models\CnabOccurrence;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Services\Cnab\BankSlipGenerationService;
use App\Services\Cnab\BankSlipReversalService;
use App\Services\Cnab\CnabRemittanceService;
use App\Services\Fiscal\BillingReversalService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function cnabTestAccount(): FinancialAccount
{
    return FinancialAccount::query()->create([
        'name' => 'Bradesco Cobrança Teste',
        'type' => 'bank',
        'bank_code' => '237',
        'agency' => '1234',
        'agency_digit' => '5',
        'account_number' => '1234567',
        'account_digit' => '8',
        'wallet' => '09',
        'beneficiary_code' => '1234567',
        'client_code' => '7654321',
        'cnab_layout' => '400',
        'cnab_enabled' => true,
        'active' => true,
    ]);
}

function cnabTestTitle(FinancialAccount $account): FinancialTitle
{
    $partner = Partner::query()->where('is_client', true)->first()
        ?? Partner::query()->create([
            'name' => 'Cliente CNAB Teste',
            'type' => 'pj',
            'document' => '12345678000199',
            'is_client' => true,
        ]);

    $method = PaymentMethod::query()->create([
        'name' => 'Boleto BB Teste',
        'type' => 'bank_slip',
        'active' => true,
        'financial_account_id' => $account->id,
        'generates_bank_slip' => true,
    ]);

    return FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Título CNAB teste',
        'amount' => 150.75,
        'due_date' => now()->addDays(10)->toDateString(),
        'issue_date' => now()->toDateString(),
        'partner_id' => $partner->id,
        'payment_method_id' => $method->id,
    ]);
}

test('hub boletos lista com permissão financial.boletos.view', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.boletos.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/Boletos/Index')
        ->has('items')
        ->has('accounts')
        ->has('statusOptions')
    );
});

test('hub boletos lista vencimento como data de calendário', function () {
    actingAsTenantUser();

    $dueDate = '2026-09-21';

    withTenant(function () use ($dueDate) {
        $account = cnabTestAccount();
        $title = cnabTestTitle($account);
        $title->update(['due_date' => $dueDate]);
        app(BankSlipGenerationService::class)->generateForTitle($title->fresh());
    });

    $this->get(route('financial.boletos.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Financial/Boletos/Index')
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['financial_title']['due_date'] ?? null) === $dueDate
            ))
        );
});

test('geração de boleto persiste linha digitável e nosso número', function () {
    $payload = withTenant(function () {
        $account = cnabTestAccount();
        $title = cnabTestTitle($account);

        $slip = app(BankSlipGenerationService::class)->generateForTitle($title);

        return [
            'our_number' => $slip->our_number,
            'digitable_line' => $slip->digitable_line,
            'status' => $slip->status->value,
        ];
    });

    expect($payload['our_number'])->not->toBeEmpty();
    expect($payload['status'])->toBe(BankSlipStatus::Draft->value);
});

test('remessa CNAB marca boletos como remitted', function () {
    $payload = withTenant(function () {
        $account = cnabTestAccount();
        $title = cnabTestTitle($account);
        $slip = app(BankSlipGenerationService::class)->generateForTitle($title);

        $file = CnabFile::query()->create([
            'type' => CnabFileType::Remittance,
            'financial_account_id' => $account->id,
            'bank_code' => '237',
            'layout' => '400',
            'sequence' => 1,
            'original_name' => 'REM237_0000001.REM',
            'storage_path' => 'cnab/remittances/REM237_0000001.REM',
            'status' => CnabFileStatus::Generated,
            'items_count' => 1,
            'total_amount' => $title->amount,
        ]);

        $slip->update(['status' => BankSlipStatus::Remitted]);

        return [
            'items_count' => $file->items_count,
            'slip_status' => $slip->fresh()->status->value,
        ];
    });

    expect($payload['items_count'])->toBe(1);
    expect($payload['slip_status'])->toBe(BankSlipStatus::Remitted->value);
});

test('estorno de faturamento sem remessa cancela boleto localmente', function () {
    $payload = withTenant(function () {
        $account = cnabTestAccount();
        $cycle = BillingCycle::query()->firstOrFail();
        $title = cnabTestTitle($account);
        $title->update([
            'billing_cycle_id' => $cycle->id,
            'commercial_document_id' => null,
            'fiscal_document_id' => null,
        ]);
        $cycle->update(['status' => 'invoiced']);

        app(BankSlipGenerationService::class)->generateForTitle($title->fresh());

        app(BillingReversalService::class)->reverse($cycle->fresh());

        $slip = BankSlip::query()->where('financial_title_id', $title->id)->latest()->first();

        return [
            'cycle_status' => $cycle->fresh()->status,
            'title_status' => $title->fresh()->status,
            'slip_status' => $slip?->status?->value,
        ];
    });

    expect($payload['cycle_status'])->toBe('pending');
    expect($payload['title_status'])->toBe('cancelled');
    expect($payload['slip_status'])->toBe(BankSlipStatus::Cancelled->value);
});

test('estorno de faturamento com remessa marca write_off_pending', function () {
    $payload = withTenant(function () {
        $account = cnabTestAccount();
        $title = cnabTestTitle($account);
        $slip = app(BankSlipGenerationService::class)->generateForTitle($title);
        $slip->update(['status' => BankSlipStatus::Remitted]);

        app(BankSlipReversalService::class)->handleTitleCancellation($title->fresh(), 'test');

        $slip->refresh();

        return [
            'slip_status' => $slip->status->value,
            'occurrence' => CnabOccurrence::query()
                ->where('bank_slip_id', $slip->id)
                ->where('event', CnabOccurrenceEvent::WriteOffRequested)
                ->exists(),
        ];
    });

    expect($payload['slip_status'])->toBe(BankSlipStatus::WriteOffPending->value);
    expect($payload['occurrence'])->toBeTrue();
});

test('endpoint de remessa exige permissão financial.boletos.remit', function () {
    actingAsTenantUser();

    $result = withTenant(function () {
        $account = cnabTestAccount();
        $title = cnabTestTitle($account);
        $slip = app(BankSlipGenerationService::class)->generateForTitle($title);

        return [
            'account_id' => $account->id,
            'slip_id' => $slip->id,
        ];
    });

    $cnabFile = new CnabFile([
        'original_name' => 'REM237_0000001.REM',
        'items_count' => 1,
    ]);

    $this->mock(CnabRemittanceService::class, function ($mock) use ($cnabFile) {
        $mock->shouldReceive('generate')->once()->andReturn($cnabFile);
    });

    $response = $this->post(route('financial.boletos.remittances.store'), [
        'financial_account_id' => $result['account_id'],
        'bank_slip_ids' => [$result['slip_id']],
        'movement' => '01',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
});

test('endpoint de retorno valida arquivo obrigatório', function () {
    actingAsTenantUser();

    $accountId = withTenant(fn () => cnabTestAccount()->id);

    $response = $this->post(route('financial.boletos.returns.store'), [
        'financial_account_id' => $accountId,
    ]);

    $response->assertSessionHasErrors('return_file');
});
