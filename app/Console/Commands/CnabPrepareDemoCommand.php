<?php

namespace App\Console\Commands;

use App\Cnab\CnabBankAdapterFactory;
use App\Cnab\Support\Cnab400ReturnFileBuilder;
use App\Enums\BankSlipStatus;
use App\Enums\FinancialTitleType;
use App\Models\BankSlip;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Services\Cnab\BankSlipGenerationService;
use App\Services\Cnab\CnabRemittanceService;
use App\Support\Storage\UserFileStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CnabPrepareDemoCommand extends Command
{
    protected $signature = 'cnab:prepare-demo
                            {--tenant=demo : ID do tenant}
                            {--fresh : Recria contas e boletos demo}';

    protected $description = 'Prepara contas CNAB, boletos e arquivos .RET fictícios para testes manuais no browser';

    /** @var list<array{slug: string, code: string, name: string, config: array<string, mixed>}> */
    private array $banks = [
        [
            'slug' => 'Bb',
            'code' => '001',
            'name' => 'BB Cobrança Demo',
            'config' => [
                'agency' => '1234',
                'agency_digit' => '5',
                'account_number' => '1234567',
                'account_digit' => '8',
                'wallet' => '17',
                'wallet_variation' => '019',
                'convenio' => '1234567',
            ],
        ],
        [
            'slug' => 'Bradesco',
            'code' => '237',
            'name' => 'Bradesco Cobrança Demo',
            'config' => [
                'agency' => '1234',
                'agency_digit' => '5',
                'account_number' => '1234567',
                'account_digit' => '8',
                'wallet' => '09',
                'beneficiary_code' => '1234567',
                'client_code' => '7654321',
            ],
        ],
        [
            'slug' => 'Itau',
            'code' => '341',
            'name' => 'Itaú Cobrança Demo',
            'config' => [
                'agency' => '1234',
                'account_number' => '12345',
                'account_digit' => '6',
                'wallet' => '109',
            ],
        ],
        [
            'slug' => 'Santander',
            'code' => '033',
            'name' => 'Santander Cobrança Demo',
            'config' => [
                'agency' => '1234',
                'account_number' => '1234567',
                'account_digit' => '8',
                'wallet' => '101',
                'beneficiary_code' => '1234567',
                'transmission_code' => '1234567',
                'ios' => '0',
            ],
        ],
        [
            'slug' => 'Caixa',
            'code' => '104',
            'name' => 'Caixa Cobrança Demo',
            'config' => [
                'agency' => '1234',
                'account_number' => '123456789012',
                'wallet' => '11',
                'beneficiary_code' => '123456',
            ],
        ],
        [
            'slug' => 'Hsbc',
            'code' => '399',
            'name' => 'HSBC Cobrança Demo',
            'config' => [
                'agency' => '1234',
                'account_number' => '1234567',
                'wallet' => 'CSB',
                'posto' => '1',
            ],
        ],
    ];

    public function handle(): int
    {
        $tenantId = (string) $this->option('tenant');
        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            $this->error("Tenant {$tenantId} não encontrado.");

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        $this->info("Tenant: {$tenantId}");
        $this->newLine();

        $manifest = [];

        foreach ($this->banks as $bank) {
            $this->line("→ {$bank['name']} ({$bank['code']})");

            try {
                $manifest[] = $this->prepareBank($bank);
            } catch (\Throwable $e) {
                $this->warn("  Falhou: {$e->getMessage()}");
                $manifest[] = [
                    'bank_code' => $bank['code'],
                    'bank_name' => $bank['name'],
                    'error' => $e->getMessage(),
                ];
            }
        }

        $this->writeManifest($manifest);
        $this->listPendingBanks();

        $this->newLine();
        $this->info('Arquivos em: storage/app/cnab-demo/ e public/demo/cnab/');
        $this->info('Hub: /financial/boletos');

        return self::SUCCESS;
    }

    /**
     * @param  array{slug: string, code: string, name: string, config: array<string, mixed>}  $bank
     * @return array<string, mixed>
     */
    private function prepareBank(array $bank): array
    {
        $adapter = CnabBankAdapterFactory::forBankCode($bank['code']);

        if ($adapter->capability()->pendingLayout) {
            throw new \RuntimeException('Layout pendente — use apenas bancos da lib.');
        }

        $account = $this->resolveAccount($bank);
        $partner = Partner::query()->where('is_client', true)->first()
            ?? Partner::query()->create([
                'name' => 'Cliente CNAB Demo',
                'type' => 'pj',
                'document' => '12345678000199',
                'is_client' => true,
            ]);

        $method = PaymentMethod::query()->firstOrCreate(
            ['name' => "Boleto {$bank['code']} Demo"],
            [
                'type' => 'bank_slip',
                'active' => true,
                'financial_account_id' => $account->id,
                'generates_bank_slip' => true,
            ],
        );
        $method->update(['financial_account_id' => $account->id, 'generates_bank_slip' => true]);

        $title = FinancialTitle::query()->firstOrCreate(
            ['description' => "CNAB Demo — {$bank['name']}"],
            [
                'type' => FinancialTitleType::Receivable->value,
                'status' => 'open',
                'amount' => 250.00,
                'due_date' => now()->addDays(15)->toDateString(),
                'issue_date' => now()->toDateString(),
                'partner_id' => $partner->id,
                'payment_method_id' => $method->id,
            ],
        );
        $title->update(['payment_method_id' => $method->id, 'status' => 'open', 'paid_amount' => 0]);

        $slipService = app(BankSlipGenerationService::class);

        if ($this->option('fresh')) {
            BankSlip::query()->where('financial_title_id', $title->id)->delete();
        }

        $slip = $title->currentBankSlip() ?? $slipService->generateForTitle($title->fresh(), $account, $method);

        $returnKey = Cnab400ReturnFileBuilder::normalizeOurNumberForReturn($bank['code'], $slip->our_number);
        $slip->update(['our_number' => $returnKey]);

        $registeredContent = Cnab400ReturnFileBuilder::build($bank['code'], [
            ['our_number' => $returnKey, 'occurrence' => '02', 'amount' => (float) $title->amount],
        ], $bank['name']);

        $paidContent = Cnab400ReturnFileBuilder::build($bank['code'], [
            ['our_number' => $returnKey, 'occurrence' => '06', 'amount' => (float) $title->amount],
        ], $bank['name']);

        $this->validateReturnParse($bank['code'], $registeredContent);

        $paths = $this->writeFiles($bank, $registeredContent, $paidContent);

        $remittancePath = null;
        $remittanceError = null;

        try {
            $slip->update(['status' => BankSlipStatus::Draft]);
            $file = app(CnabRemittanceService::class)->generate($account, collect([$slip->fresh()]));
            $remittancePath = $file->storage_path;
            $this->line("  Remessa: {$file->original_name}");
        } catch (\Throwable $e) {
            $remittanceError = $e->getMessage();
            $this->warn("  Remessa não gerada: {$remittanceError}");
        }

        $this->line("  Boleto: nosso número {$returnKey}");
        $this->line("  RET registro: {$paths['registered']}");
        $this->line("  RET liquidação: {$paths['paid']}");

        return [
            'bank_code' => $bank['code'],
            'bank_name' => $bank['name'],
            'account_id' => $account->id,
            'account_name' => $account->name,
            'title_id' => $title->id,
            'slip_id' => $slip->id,
            'our_number' => $returnKey,
            'amount' => (float) $title->amount,
            'return_registered' => $paths['registered_public'],
            'return_paid' => $paths['paid_public'],
            'remittance' => $remittancePath,
            'remittance_error' => $remittanceError,
            'print_url' => url("/financial/boletos?ids={$title->id}&print=1"),
        ];
    }

    /**
     * @param  array{slug: string, code: string, name: string, config: array<string, mixed>}  $bank
     */
    private function resolveAccount(array $bank): FinancialAccount
    {
        $account = FinancialAccount::query()->firstOrCreate(
            ['name' => $bank['name']],
            array_merge([
                'type' => 'bank',
                'bank_code' => $bank['code'],
                'cnab_layout' => '400',
                'cnab_enabled' => true,
                'active' => true,
                'next_our_number' => 1,
                'next_remittance_number' => 1,
            ], $bank['config']),
        );

        $account->update(array_merge([
            'bank_code' => $bank['code'],
            'cnab_enabled' => true,
            'cnab_layout' => '400',
            'active' => true,
        ], $bank['config']));

        return $account->fresh();
    }

    private function validateReturnParse(string $bankCode, string $content): void
    {
        $adapter = CnabBankAdapterFactory::forBankCode($bankCode);
        $items = $adapter->parseReturn($content);

        if ($items === []) {
            throw new \RuntimeException('Arquivo de retorno gerado não parseou nenhum item.');
        }
    }

    /**
     * @param  array{slug: string, code: string, name: string}  $bank
     * @return array{registered: string, paid: string, registered_public: string, paid_public: string}
     */
    private function writeFiles(array $bank, string $registeredContent, string $paidContent): array
    {
        $slug = strtolower($bank['slug']);
        $registeredName = "RET_{$bank['code']}_{$slug}_registro.RET";
        $paidName = "RET_{$bank['code']}_{$slug}_liquidacao.RET";

        $storageDir = 'cnab-demo/returns';
        UserFileStorage::put("{$storageDir}/{$registeredName}", $registeredContent);
        UserFileStorage::put("{$storageDir}/{$paidName}", $paidContent);

        $publicDir = public_path('demo/cnab/returns');
        File::ensureDirectoryExists($publicDir);
        File::put("{$publicDir}/{$registeredName}", $registeredContent);
        File::put("{$publicDir}/{$paidName}", $paidContent);

        $fixturesDir = base_path('tests/fixtures/cnab/returns');
        File::ensureDirectoryExists($fixturesDir);
        File::put("{$fixturesDir}/{$registeredName}", $registeredContent);
        File::put("{$fixturesDir}/{$paidName}", $paidContent);

        return [
            'registered' => "{$storageDir}/{$registeredName}",
            'paid' => "{$storageDir}/{$paidName}",
            'registered_public' => "/demo/cnab/returns/{$registeredName}",
            'paid_public' => "/demo/cnab/returns/{$paidName}",
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $manifest
     */
    private function writeManifest(array $manifest): void
    {
        $json = json_encode([
            'generated_at' => now()->toIso8601String(),
            'banks' => $manifest,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        UserFileStorage::put('cnab-demo/manifest.json', $json);
        File::ensureDirectoryExists(public_path('demo/cnab'));
        File::put(public_path('demo/cnab/manifest.json'), $json);

        File::ensureDirectoryExists(base_path('tests/fixtures/cnab'));
        File::put(base_path('tests/fixtures/cnab/manifest.json'), $json);
    }

    private function listPendingBanks(): void
    {
        $this->newLine();
        $this->comment('Bancos pending_layout (sem remessa/retorno nesta entrega):');

        foreach (CnabBankAdapterFactory::all() as $adapter) {
            if ($adapter->capability()->pendingLayout) {
                $cap = $adapter->capability();
                $this->line("  · {$cap->bankCode} {$cap->name}");
            }
        }
    }
}
