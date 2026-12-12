<?php

use App\Models\FinancialTitle;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('filtra títulos financeiros por type e per_page', function () {
    $user = actingAsTenantUser();

    FinancialTitle::query()->create([
        'type' => 'payable',
        'description' => 'Conta a pagar API',
        'amount' => 150,
        'due_date' => now()->addDays(5)->toDateString(),
        'status' => 'open',
    ]);

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'description' => 'Conta a receber API',
        'amount' => 90,
        'due_date' => now()->addDays(5)->toDateString(),
        'status' => 'open',
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/financial-titles?type=payable&per_page=100');

    $response->assertOk();

    $types = collect($response->json('data'))->pluck('type')->map(fn ($type) => is_array($type) ? ($type['value'] ?? $type) : $type);

    expect($types->unique()->values()->all())->toBe(['payable'])
        ->and($response->json('meta.total'))->toBeGreaterThanOrEqual(1);

    $payable = collect($response->json('data'))->firstWhere('description', 'Conta a pagar API');

    expect($payable)->not->toBeNull()
        ->and($payable['amount'])->not->toBeString()
        ->and((float) $payable['amount'])->toBe(150.0);

    $payable = collect($response->json('data'))->firstWhere('description', 'Conta a pagar API');

    expect($payable['status'])->toBe('open')
        ->and($payable['status_label'])->toBe('Em aberto')
        ->and($payable['type'])->toBe('payable')
        ->and($payable['type_label'])->toBe('Conta a pagar');
});

it('usa o rótulo atrasado quando o título financeiro está vencido', function () {
    $user = actingAsTenantUser();

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'description' => 'Título vencido API',
        'amount' => 80,
        'due_date' => now()->subDays(3)->toDateString(),
        'status' => 'open',
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/financial-titles?per_page=100');

    $response->assertOk();

    $overdue = collect($response->json('data'))->firstWhere('description', 'Título vencido API');

    expect($overdue['status'])->toBe('open')
        ->and($overdue['status_label'])->toBe('Atrasado');
});

it('filtra títulos financeiros por vencimento e devolve o nome do parceiro', function () {
    $user = actingAsTenantUser();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Cliente Filtro API',
        'is_client' => true,
    ]);

    $inside = FinancialTitle::query()->create([
        'type' => 'receivable',
        'description' => 'Dentro do período API',
        'amount' => 40,
        'due_date' => '2026-09-15',
        'status' => 'open',
        'partner_id' => $partner->id,
    ]);

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'description' => 'Fora do período API',
        'amount' => 80,
        'due_date' => '2026-01-10',
        'status' => 'open',
    ]);

    $token = $user->createSanctumToken('test', ['api'])->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/financial-titles?type=receivable&due_date_from=2026-09-01&due_date_to=2026-09-30&per_page=100');

    $response->assertOk();

    $rows = collect($response->json('data'));

    expect($rows->pluck('description')->all())->toContain('Dentro do período API')
        ->and($rows->pluck('description')->all())->not->toContain('Fora do período API');

    $match = $rows->firstWhere('id', $inside->id);

    expect($match['partner_name'])->toBe('Cliente Filtro API');
});
