<?php

namespace App\Services\Organization;

use App\Enums\PaymentMethodType;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;

class TenantFinancialMinimumBootstrap
{
    public function ensure(): void
    {
        CostCenter::query()->firstOrCreate(
            ['code' => 'CC01'],
            ['name' => 'Operacional', 'active' => true],
        );

        $bankAccount = FinancialAccount::query()->firstOrCreate(
            ['name' => 'Conta principal'],
            ['type' => 'bank', 'balance' => 0, 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '3.1.01'],
            ['name' => 'Receitas operacionais', 'type' => 'revenue', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '4.1.01'],
            ['name' => 'Despesas operacionais', 'type' => 'expense', 'active' => true],
        );

        PaymentMethod::query()->firstOrCreate(
            ['name' => 'PIX'],
            ['type' => 'pix', 'active' => true],
        );

        PaymentMethod::query()->firstOrCreate(
            ['name' => 'Boleto'],
            ['type' => PaymentMethodType::BankSlip->value, 'active' => true],
        );

        PaymentMethod::query()->firstOrCreate(
            ['name' => 'Dinheiro'],
            [
                'type' => 'cash',
                'active' => true,
                'auto_confirm' => 'always',
                'financial_account_id' => $bankAccount->id,
            ],
        );
    }
}
