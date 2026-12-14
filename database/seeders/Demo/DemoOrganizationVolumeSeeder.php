<?php

namespace Database\Seeders\Demo;

use App\Enums\PaymentMethodType;
use App\Enums\PriceTablePurpose;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ContractTemplate;
use App\Models\CostCenter;
use App\Models\EmailTemplate;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use App\Models\PriceTable;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Organization\BranchAttendanceService;
use Illuminate\Database\Seeder;

class DemoOrganizationVolumeSeeder extends Seeder
{
    use GeneratesBrazilianDemoDocuments;

    public function run(DemoConstructionRentalContext $context): void
    {
        $context->mainBranch = Branch::query()->where('is_main', true)->firstOrFail();
        $context->mainBranch->fill([
            'trade_name' => 'Obra Fácil',
            'document' => $this->demoCnpj(1),
            'email' => 'matriz@obrafacil.com.br',
            'phone' => '1133334400',
            'cnae' => '7732201',
            'municipal_registration' => '12345678',
            'address' => [
                'street' => 'Av. Engenheiro Luís Carlos Berrini',
                'number' => '1500',
                'neighborhood' => 'Brooklin',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '04571000',
                'ibge_code' => '3550308',
            ],
        ])->save();

        app(BranchAttendanceService::class)->seedDefaults($context->mainBranch);

        $branchesData = [
            ['name' => 'Filial Campinas', 'city' => 'Campinas', 'ibge' => '3509502', 'seed' => 2],
            ['name' => 'Filial Guarulhos', 'city' => 'Guarulhos', 'ibge' => '3518800', 'seed' => 3],
            ['name' => 'Filial Sorocaba', 'city' => 'Sorocaba', 'ibge' => '3552205', 'seed' => 4],
            ['name' => 'Filial Ribeirão Preto', 'city' => 'Ribeirão Preto', 'ibge' => '3543402', 'seed' => 5],
        ];

        $context->branches = collect([$context->mainBranch]);

        foreach ($branchesData as $index => $data) {
            $branch = Branch::query()->firstOrCreate(
                ['name' => $data['name']],
                [
                    'trade_name' => 'Obra Fácil '.$data['city'],
                    'is_main' => false,
                    'active' => true,
                    'crt' => 3,
                    'tax_regime' => 'lucro_presumido',
                    'state_registration' => 'ISENTO',
                    'ibge_code' => $data['ibge'],
                    'fiscal_environment' => 'homologation',
                    'rental_billing_mode' => 'invoice_and_nfse',
                    'document' => $this->demoCnpj($data['seed']),
                    'email' => strtolower(str_replace(' ', '', $data['city'])).'@obrafacil.com.br',
                    'phone' => '11'.str_pad((string) (90000000 + $index), 8, '0', STR_PAD_LEFT),
                    'address' => [
                        'city' => $data['city'],
                        'state' => 'SP',
                        'ibge_code' => $data['ibge'],
                    ],
                ],
            );

            app(BranchAttendanceService::class)->seedDefaults($branch);
            $context->branches->push($branch);
        }

        $context->warehouses = collect();
        foreach ($context->branches as $branchIndex => $branch) {
            $code = 'DEP'.str_pad((string) ($branchIndex + 1), 2, '0', STR_PAD_LEFT);
            $warehouse = Warehouse::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'code' => $code],
                ['name' => 'Depósito '.$branch->name, 'active' => true],
            );
            $context->warehouses->push($warehouse);
        }

        $context->slaPolicy = SlaPolicy::query()->where('is_default', true)->firstOrFail();

        SlaPolicy::query()->firstOrCreate(
            ['name' => 'Obra urgente'],
            [
                'is_default' => false,
                'pause_on_waiting' => true,
                'use_business_hours' => true,
                'targets' => SlaPolicy::normalizeTargets([
                    ['priority' => 'critical', 'first_response_minutes' => 15, 'resolution_minutes' => 120],
                    ['priority' => 'high', 'first_response_minutes' => 30, 'resolution_minutes' => 240],
                    ['priority' => 'medium', 'first_response_minutes' => 60, 'resolution_minutes' => 480],
                    ['priority' => 'low', 'first_response_minutes' => 120, 'resolution_minutes' => 960],
                ]),
            ],
        );

        $context->costCenter = CostCenter::query()->firstOrCreate(
            ['code' => 'CC01'],
            ['name' => 'Operacional', 'active' => true],
        );

        foreach ([
            ['code' => 'CC02', 'name' => 'Comercial'],
            ['code' => 'CC03', 'name' => 'Manutenção'],
            ['code' => 'CC04', 'name' => 'Administrativo'],
        ] as $center) {
            CostCenter::query()->firstOrCreate(['code' => $center['code']], array_merge($center, ['active' => true]));
        }

        foreach ([
            ['code' => '3.1.01', 'name' => 'Receita de locação', 'type' => 'revenue'],
            ['code' => '3.1.02', 'name' => 'Receita de vendas', 'type' => 'revenue'],
            ['code' => '3.1.03', 'name' => 'Receita de serviços', 'type' => 'revenue'],
            ['code' => '4.1.01', 'name' => 'Compras de equipamentos', 'type' => 'expense'],
            ['code' => '4.1.02', 'name' => 'Manutenção de frota', 'type' => 'expense'],
            ['code' => '4.1.03', 'name' => 'Frete e logística', 'type' => 'expense'],
            ['code' => '1.9.01', 'name' => 'Abertura de caixa', 'type' => 'asset'],
            ['code' => '1.9.02', 'name' => 'Suprimento de caixa', 'type' => 'asset'],
            ['code' => '1.9.03', 'name' => 'Sangria de caixa', 'type' => 'asset'],
            ['code' => '1.9.04', 'name' => 'Fechamento de caixa', 'type' => 'asset'],
            ['code' => '3.9.01', 'name' => 'Sobra de caixa', 'type' => 'revenue'],
            ['code' => '4.9.01', 'name' => 'Ajuste de caixa', 'type' => 'expense'],
            ['code' => '4.9.02', 'name' => 'Falta de caixa', 'type' => 'expense'],
        ] as $account) {
            ChartOfAccount::query()->firstOrCreate(
                ['code' => $account['code']],
                array_merge($account, ['active' => true]),
            );
        }

        $context->financialAccount = FinancialAccount::query()->firstOrCreate(
            ['name' => 'Conta Corrente Principal'],
            ['type' => 'bank', 'balance' => 250000, 'active' => true],
        );

        FinancialAccount::query()->firstOrCreate(
            ['name' => 'Conta Poupança'],
            ['type' => 'bank', 'balance' => 80000, 'active' => true],
        );

        FinancialAccount::query()->firstOrCreate(
            ['name' => 'Caixa Filiais'],
            ['type' => 'cash', 'balance' => 15000, 'active' => true],
        );

        $cashAccount = FinancialAccount::query()->where('name', 'Caixa Filiais')->firstOrFail();

        $paymentMethods = [
            ['name' => 'PIX', 'type' => 'pix'],
            ['name' => 'Boleto bancário', 'type' => PaymentMethodType::BankSlip->value],
            ['name' => 'Cartão de crédito', 'type' => 'card'],
            ['name' => 'Cartão de débito', 'type' => 'card'],
            [
                'name' => 'Dinheiro',
                'type' => 'cash',
                'auto_confirm' => 'always',
                'financial_account_id' => $cashAccount->id,
                'available_pdv' => true,
            ],
            ['name' => 'Transferência', 'type' => 'transfer'],
        ];

        $context->paymentMethods = collect();
        foreach ($paymentMethods as $method) {
            $context->paymentMethods->push(
                PaymentMethod::query()->updateOrCreate(
                    ['name' => $method['name']],
                    array_merge([
                        'active' => true,
                        'auto_confirm' => 'never',
                        'financial_account_id' => null,
                    ], $method),
                ),
            );
        }

        $context->priceTable = PriceTable::query()->firstOrCreate(
            ['name' => 'Tabela Padrão 2026'],
            [
                'currency' => 'BRL',
                'active' => true,
                'purpose' => PriceTablePurpose::Sale,
                'is_default' => true,
                'valid_from' => now()->startOfYear(),
            ],
        );

        $context->priceTable->update([
            'purpose' => PriceTablePurpose::Sale,
            'is_default' => true,
        ]);

        PriceTable::query()
            ->where('id', '!=', $context->priceTable->id)
            ->where('purpose', PriceTablePurpose::Sale)
            ->where('is_default', true)
            ->update(['is_default' => false]);

        $context->rentalPriceTable = PriceTable::query()->firstOrCreate(
            ['name' => 'Tabela Locação Padrão 2026'],
            [
                'currency' => 'BRL',
                'active' => true,
                'purpose' => PriceTablePurpose::Rental,
                'is_default' => true,
                'period_brackets' => [7, 15, 30],
                'valid_from' => now()->startOfYear(),
            ],
        );

        $context->rentalPriceTable->update([
            'purpose' => PriceTablePurpose::Rental,
            'is_default' => true,
            'period_brackets' => [7, 15, 30],
        ]);

        foreach ([
            'Tabela Obra Residencial',
            'Tabela Grandes Obras',
            'Tabela Promoção Verão',
        ] as $tableName) {
            PriceTable::query()->firstOrCreate(
                ['name' => $tableName],
                [
                    'currency' => 'BRL',
                    'active' => true,
                    'purpose' => PriceTablePurpose::Sale,
                    'valid_from' => now()->startOfYear(),
                ],
            );
        }

        ContractTemplate::query()->firstOrCreate(
            ['name' => 'Contrato Locação Residencial'],
            ['type' => 'rental', 'content' => 'Contrato residencial {{cliente}} {{valor}}', 'active' => true],
        );

        ContractTemplate::query()->firstOrCreate(
            ['name' => 'Contrato Locação Obra'],
            ['type' => 'rental', 'content' => 'Contrato obra {{cliente}} {{valor}} {{endereco}}', 'active' => true],
        );

        EmailTemplate::query()->firstOrCreate(
            ['name' => 'Cobrança locação'],
            ['subject' => 'Fatura de locação', 'body' => 'Olá {{nome}}, segue fatura {{numero}}.', 'event' => 'billing.created', 'active' => true],
        );

        $context->adminUser = User::query()->where('email', 'admin@gestaohub.test')->first();
    }
}
