<?php

use App\Cnab\Support\Cnab400ReturnFileBuilder;
use App\Enums\BankSlipStatus;
use App\Enums\CnabRemittanceMovement;
use App\Enums\FinancialTitleType;
use App\Models\BankSlip;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Services\Cnab\BankSlipGenerationService;
use App\Services\Cnab\CnabRemittanceService;
use App\Services\Cnab\CnabReturnService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

/**
 * Fluxo CNAB ponta a ponta para os 6 bancos com lib eduardokum (400).
 */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/** @return list<array{bank_code: string, name: string, config: array<string, mixed>}> */
function cnabSupportedBanks(): array
{
    return [
        [
            'bank_code' => '001',
            'name' => 'BB Cobrança Teste',
            'config' => [
                'agency' => '1234', 'agency_digit' => '5', 'account_number' => '1234567',
                'account_digit' => '8', 'wallet' => '17', 'wallet_variation' => '019', 'convenio' => '1234567',
            ],
        ],
        [
            'bank_code' => '237',
            'name' => 'Bradesco Cobrança Teste',
            'config' => [
                'agency' => '1234', 'agency_digit' => '5', 'account_number' => '1234567',
                'account_digit' => '8', 'wallet' => '09', 'beneficiary_code' => '1234567', 'client_code' => '7654321',
            ],
        ],
        [
            'bank_code' => '341',
            'name' => 'Itaú Cobrança Teste',
            'config' => [
                'agency' => '1234', 'account_number' => '12345', 'account_digit' => '6', 'wallet' => '109',
            ],
        ],
        [
            'bank_code' => '033',
            'name' => 'Santander Cobrança Teste',
            'config' => [
                'agency' => '1234', 'account_number' => '1234567', 'account_digit' => '8',
                'wallet' => '101', 'beneficiary_code' => '1234567', 'transmission_code' => '1234567', 'ios' => '0',
            ],
        ],
        [
            'bank_code' => '104',
            'name' => 'Caixa Cobrança Teste',
            'config' => [
                'agency' => '1234', 'account_number' => '123456789012', 'wallet' => '11', 'beneficiary_code' => '123456',
            ],
        ],
        [
            'bank_code' => '399',
            'name' => 'HSBC Cobrança Teste',
            'config' => [
                'agency' => '1234', 'account_number' => '1234567', 'wallet' => 'CSB', 'posto' => '1',
            ],
        ],
    ];
}

function cnabFlowAccount(array $bank): FinancialAccount
{
    return FinancialAccount::query()->create([
        'name' => $bank['name'],
        'type' => 'bank',
        'bank_code' => $bank['bank_code'],
        'cnab_layout' => '400',
        'cnab_enabled' => true,
        'active' => true,
        ...$bank['config'],
    ]);
}

function cnabFlowSlip(FinancialAccount $account): BankSlip
{
    $partner = Partner::query()->where('is_client', true)->first()
        ?? Partner::query()->create([
            'name' => 'Cliente CNAB Fluxo',
            'type' => 'pj',
            'document' => '12345678000199',
            'is_client' => true,
        ]);

    $method = PaymentMethod::query()->create([
        'name' => "Boleto {$account->bank_code} Fluxo",
        'type' => 'bank_slip',
        'active' => true,
        'financial_account_id' => $account->id,
        'generates_bank_slip' => true,
    ]);

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => "CNAB fluxo — {$account->name}",
        'amount' => 250.00,
        'due_date' => now()->addDays(15)->toDateString(),
        'issue_date' => now()->toDateString(),
        'partner_id' => $partner->id,
        'payment_method_id' => $method->id,
    ]);

    $slip = app(BankSlipGenerationService::class)->generateForTitle($title, $account, $method);
    $normalized = Cnab400ReturnFileBuilder::normalizeOurNumberForReturn(
        (string) $account->bank_code,
        $slip->our_number,
    );
    $slip->update(['our_number' => $normalized]);

    return $slip->fresh();
}

function cnabReturnUpload(FinancialAccount $account, string $content, string $filename): void
{
    $temp = tempnam(sys_get_temp_dir(), 'cnab');
    file_put_contents($temp, $content);

    $file = new UploadedFile($temp, $filename, 'text/plain', null, true);

    app(CnabReturnService::class)->processUpload($account, $file);
}

test('retorno registro e liquidação para todos os bancos com lib', function () {
    foreach (cnabSupportedBanks() as $bank) {
        withTenant(function () use ($bank) {
            $account = cnabFlowAccount($bank);
            $slip = cnabFlowSlip($account);

            cnabReturnUpload(
                $account,
                Cnab400ReturnFileBuilder::build($bank['bank_code'], [
                    ['our_number' => $slip->our_number, 'occurrence' => '02', 'amount' => 250.00],
                ]),
                "RET_{$bank['bank_code']}_registro.RET",
            );

            expect($slip->fresh()->status)->toBe(BankSlipStatus::Registered);

            cnabReturnUpload(
                $account,
                Cnab400ReturnFileBuilder::build($bank['bank_code'], [
                    ['our_number' => $slip->our_number, 'occurrence' => '06', 'amount' => 250.00],
                ]),
                "RET_{$bank['bank_code']}_liquidacao.RET",
            );

            expect($slip->fresh()->status)->toBe(BankSlipStatus::Paid);
        });
    }
});

test('remessa CNAB gera arquivo para todos os bancos com lib', function () {
    foreach (cnabSupportedBanks() as $bank) {
        withTenant(function () use ($bank) {
            $account = cnabFlowAccount($bank);
            $slip = cnabFlowSlip($account);

            $file = app(CnabRemittanceService::class)->generate(
                $account,
                collect([$slip]),
                CnabRemittanceMovement::Entry,
            );

            expect($file->storage_path)->not->toBeEmpty();
            expect(Storage::disk('local')->exists($file->storage_path))->toBeTrue();
            expect($slip->fresh()->status)->toBe(BankSlipStatus::Remitted);
        });
    }
});

test('endpoint HTTP processa retorno fictício', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $bank = cnabSupportedBanks()[1]; // Bradesco
        $account = cnabFlowAccount($bank);
        $slip = cnabFlowSlip($account);
        $slip->update(['status' => BankSlipStatus::Remitted]);

        $content = Cnab400ReturnFileBuilder::build('237', [
            ['our_number' => $slip->our_number, 'occurrence' => '02', 'amount' => 250.00],
        ]);

        $temp = tempnam(sys_get_temp_dir(), 'cnab');
        file_put_contents($temp, $content);

        return [
            'account_id' => $account->id,
            'path' => $temp,
        ];
    });

    $response = $this->post(route('financial.boletos.returns.store'), [
        'financial_account_id' => $payload['account_id'],
        'return_file' => new UploadedFile(
            $payload['path'],
            'RET_237_registro.RET',
            'text/plain',
            null,
            true,
        ),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
});
