<?php

use App\Models\CashFlowEntry;
use App\Models\ChartOfAccount;
use App\Services\Financial\DreService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('dre classifica receita, dedução e custo e ignora movimento de caixa', function () {
    $revenue = ChartOfAccount::query()->create([
        'code' => 'T.DRE.REC',
        'name' => 'Vendas do teste',
        'type' => 'revenue',
        'active' => true,
    ]);
    $deduction = ChartOfAccount::query()->create([
        'code' => 'T.DRE.DEV',
        'name' => 'Devolução de vendas teste',
        'type' => 'expense',
        'active' => true,
    ]);
    $cost = ChartOfAccount::query()->create([
        'code' => 'T.DRE.CUS',
        'name' => 'Custo de equipamentos teste',
        'type' => 'expense',
        'active' => true,
    ]);
    $cash = ChartOfAccount::query()->create([
        'code' => 'T.DRE.CX',
        'name' => 'Abertura de caixa teste',
        'type' => 'asset',
        'active' => true,
    ]);

    CashFlowEntry::query()->create([
        'chart_of_account_id' => $revenue->id,
        'type' => 'in',
        'amount' => 1000,
        'entry_date' => '2020-03-10',
        'description' => 'Venda',
    ]);
    CashFlowEntry::query()->create([
        'chart_of_account_id' => $revenue->id,
        'type' => 'in',
        'amount' => 800,
        'entry_date' => '2020-02-10',
        'description' => 'Venda anterior',
    ]);
    CashFlowEntry::query()->create([
        'chart_of_account_id' => $deduction->id,
        'type' => 'out',
        'amount' => 100,
        'entry_date' => '2020-03-12',
        'description' => 'Devolução',
    ]);
    CashFlowEntry::query()->create([
        'chart_of_account_id' => $cost->id,
        'type' => 'out',
        'amount' => 300,
        'entry_date' => '2020-03-15',
        'description' => 'Custo',
    ]);
    CashFlowEntry::query()->create([
        'chart_of_account_id' => $cash->id,
        'type' => 'in',
        'amount' => 500,
        'entry_date' => '2020-03-01',
        'description' => 'Abertura',
    ]);

    $dashboard = app(DreService::class)->dashboard('2020-03', 'previous_month');
    $kpis = collect($dashboard['kpis'])->keyBy('key');

    expect($kpis['revenue']['value'])->toBe(1000.0)
        ->and($kpis['revenue']['delta'])->toBe(25.0)
        ->and($kpis['deduction']['value'])->toBe(100.0)
        ->and($kpis['net_revenue']['value'])->toBe(900.0)
        ->and($kpis['cost']['value'])->toBe(300.0)
        ->and($kpis['net_income']['value'])->toBe(600.0)
        ->and(collect($dashboard['statement'])->firstWhere('id', 'revenue')['children'][0]['label'])->toBe('Vendas do teste')
        ->and(collect($dashboard['waterfall'])->contains(fn (array $step) => $step['label'] === 'Lucro líquido' && $step['total'] === true))->toBeTrue();
});
