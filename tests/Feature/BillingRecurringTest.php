<?php

use App\Exceptions\BillingBlockedException;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Services\Fiscal\BillingCalendarService;
use App\Services\Fiscal\BillingRecurringService;
use App\Services\Fiscal\BillingService;
use App\Support\Fiscal\BillingCycleSchedule;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('faturamento recorrente gera fatura quando atinge dias antes do vencimento', function () {
    actingAsTenantUser();

    $result = withTenant(function () {
        $rental = CommercialDocument::query()
            ->where('type', 'rental')
            ->whereHas('billingCycles')
            ->first();

        expect($rental)->not->toBeNull();

        $rental->update([
            'metadata' => array_merge($rental->metadata ?? [], [
                'invoice_generate_days_before' => 5,
                'billing_repeat_mode' => 'forever',
                'billing_frequency' => '1 month',
            ]),
        ]);

        $cycle = $rental->billingCycles()->where('status', 'pending')->first();
        expect($cycle)->not->toBeNull();

        $generateDate = BillingCycleSchedule::invoiceGenerateDate(
            $cycle,
            BillingCycleSchedule::resolveMetadata($rental->fresh()->metadata),
        );

        $cycle->update(['due_date' => $generateDate->copy()->addDays(5)]);

        $stats = app(BillingRecurringService::class)->process($generateDate);

        $cycle->refresh();

        return [
            'invoices_generated' => $stats['invoices_generated'],
            'status' => $cycle->status,
        ];
    });

    expect($result['invoices_generated'])->toBeGreaterThanOrEqual(1);
    expect($result['status'])->toBe('invoiced');
});

test('faturamento recorrente cria próximo ciclo quando o pendente foi faturado', function () {
    actingAsTenantUser();

    $result = withTenant(function () {
        $rental = CommercialDocument::query()
            ->where('type', 'rental')
            ->whereHas('billingCycles')
            ->first();

        // Lote B (2026-12-14): só contrato sem data de fim recebe ciclo novo pela rotina; com fim, os ciclos já nascem todos.
        $rental->update([
            'status' => 'active',
            'end_date' => null,
            'metadata' => array_merge($rental->metadata ?? [], [
                'billing_next_due_date' => now()->addMonth()->toDateString(),
                'billing_repeat_mode' => 'forever',
                'billing_frequency' => '1 month',
                'invoice_generate_days_before' => 0,
            ]),
        ]);

        $cycle = $rental->billingCycles()->orderByDesc('cycle_number')->first();
        $cycle->update(['status' => 'invoiced']);

        $before = $rental->billingCycles()->count();
        $stats = app(BillingRecurringService::class)->process(now());
        $after = $rental->fresh()->billingCycles()->count();

        return [
            'before' => $before,
            'after' => $after,
            'cycles_created' => $stats['cycles_created'],
        ];
    });

    expect($result['after'])->toBe($result['before'] + 1);
    expect($result['cycles_created'])->toBe(1);
});

test('calendário de faturamento retorna eventos do mês', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $cycle = BillingCycle::query()->whereNotNull('due_date')->firstOrFail();

        return app(BillingCalendarService::class)
            ->calendar($cycle->due_date->format('Y-m'));
    });

    expect($payload['month'])->toMatch('/\d{4}-\d{2}/');
    expect($payload['days'])->not->toBeEmpty();
    expect(collect($payload['items'])->pluck('due_date')->filter()->count())->toBeGreaterThan(0);
});

test('calendário conta badges do dia sem duplicar faturado em vencimento', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'cancelled',
            'total' => 500,
            'number' => 'LOC-CAL-TEST',
            'metadata' => ['invoice_generate_days_before' => 0],
        ]);

        $dueDate = '2026-10-15';

        BillingCycle::query()->create([
            'commercial_document_id' => $rental->id,
            'cycle_number' => 1,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'due_date' => $dueDate,
            'amount' => 500,
            'status' => 'invoiced',
        ]);

        BillingCycle::query()->create([
            'commercial_document_id' => $rental->id,
            'cycle_number' => 2,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'due_date' => $dueDate,
            'amount' => 500,
            'status' => 'pending',
        ]);

        $day = collect(app(BillingCalendarService::class)->calendar('2026-10')['days'])
            ->firstWhere('date', $dueDate);

        expect($day['generate_count'])->toBe(0);
        expect($day['due_count'])->toBe(0);
        expect($day['cancelled_count'])->toBe(1);
        expect($day['blocked_count'])->toBe(0);
        expect($day['invoiced_count'])->toBe(1);
    });
});

test('calendário separa ciclo cancelado de vencimento pendente', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'cancelled',
            'total' => 500,
            'number' => 'LOC-CAL-CANC',
            'metadata' => ['invoice_generate_days_before' => 0],
        ]);

        $dueDate = '2026-11-20';

        BillingCycle::query()->create([
            'commercial_document_id' => $rental->id,
            'cycle_number' => 1,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => $dueDate,
            'amount' => 500,
            'status' => 'cancelled',
        ]);

        $day = collect(app(BillingCalendarService::class)->calendar('2026-11')['days'])
            ->firstWhere('date', $dueDate);

        expect($day['due_count'])->toBe(0);
        expect($day['cancelled_count'])->toBe(1);
        expect($day['blocked_count'])->toBe(0);
    });
});

test('calendário conta locação em rascunho como bloqueada e não como cancelada', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'draft',
            'total' => 180,
            'number' => 'LOC-CAL-DRAFT',
            'metadata' => ['invoice_generate_days_before' => 0],
        ]);

        $dueDate = '2026-11-18';

        BillingCycle::query()->create([
            'commercial_document_id' => $rental->id,
            'cycle_number' => 1,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => $dueDate,
            'amount' => 180,
            'status' => 'pending',
        ]);

        $day = collect(app(BillingCalendarService::class)->calendar('2026-11')['days'])
            ->firstWhere('date', $dueDate);

        expect($day['due_count'])->toBe(0);
        expect($day['cancelled_count'])->toBe(0);
        expect($day['blocked_count'])->toBe(1);
    });
});

test('não fatura ciclo pendente de locação cancelada manualmente', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = CommercialDocument::query()
            ->where('type', 'rental')
            ->whereHas('billingCycles', fn ($query) => $query->where('status', 'pending'))
            ->first();

        expect($rental)->not->toBeNull();

        $rental->update(['status' => 'cancelled']);

        $cycle = $rental->billingCycles()->where('status', 'pending')->first();
        expect($cycle)->not->toBeNull();

        expect(fn () => app(BillingService::class)->generateFromCycle($cycle))
            ->toThrow(BillingBlockedException::class);
    });
});

test('faturamento recorrente ignora ciclos pendentes de locação cancelada', function () {
    actingAsTenantUser();

    $result = withTenant(function () {
        $rental = CommercialDocument::query()
            ->where('type', 'rental')
            ->whereHas('billingCycles')
            ->first();

        $rental->update([
            'status' => 'cancelled',
            'metadata' => array_merge($rental->metadata ?? [], [
                'invoice_generate_days_before' => 0,
                'billing_repeat_mode' => 'forever',
                'billing_frequency' => '1 month',
            ]),
        ]);

        $cycle = $rental->billingCycles()->where('status', 'pending')->first();
        expect($cycle)->not->toBeNull();

        $stats = app(BillingRecurringService::class)->process(now());

        return [
            'invoices_generated' => $stats['invoices_generated'],
            'cycle_status' => $cycle->fresh()->status,
        ];
    });

    expect($result['invoices_generated'])->toBe(0);
    expect($result['cycle_status'])->toBe('pending');
});

test('cancelar locação cancela ciclos de faturamento pendentes', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => 'active',
            'total' => 500,
            'metadata' => [
                'billing_frequency' => '1 month',
                'billing_repeat_mode' => 'forever',
            ],
        ]);

        BillingCycle::query()->create([
            'commercial_document_id' => $rental->id,
            'cycle_number' => 1,
            'period_start' => now()->startOfMonth(),
            'period_end' => now()->endOfMonth(),
            'due_date' => now()->addDays(10),
            'amount' => 500,
            'status' => 'pending',
        ]);

        test()->post(route('commercial.documents.cancel', $rental), ['reason' => 'Cliente desistiu da obra'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $statuses = BillingCycle::query()
            ->where('commercial_document_id', $rental->id)
            ->pluck('status')
            ->unique()
            ->all();

        expect($statuses)->not->toContain('pending');
        expect($statuses)->toContain('cancelled');
    });
});

test('ciclo faturado fica marcado e não é faturado de novo', function () {
    actingAsTenantUser();

    $result = withTenant(function () {
        $cycle = BillingCycle::query()
            ->where('status', 'pending')
            ->whereHas('document', fn ($query) => $query->where('status', 'active'))
            ->firstOrFail();

        app(BillingService::class)->generateFromCycle($cycle);

        $blocked = null;

        try {
            app(BillingService::class)->generateFromCycle($cycle->fresh());
        } catch (BillingBlockedException $exception) {
            $blocked = $exception->getMessage();
        }

        return [
            'status' => $cycle->fresh()->status,
            'titles' => $cycle->fresh()->financialTitles()->count(),
            'blocked' => $blocked,
        ];
    });

    expect($result['status'])->toBe('invoiced')
        ->and($result['titles'])->toBe(1)
        ->and($result['blocked'])->toBe('Ciclo já faturado.');
});

test('1ª fatura gerada na aprovação não é cobrada de novo pela rotina diária', function () {
    actingAsTenantUser();

    [$rentalId, $cycleId, $today] = withTenant(function () {
        $rental = CommercialDocument::query()
            ->where('type', 'rental')
            ->whereHas('billingCycles', fn ($query) => $query->where('status', 'pending'))
            ->firstOrFail();

        $rental->update([
            'status' => 'draft',
            'metadata' => array_merge($rental->metadata ?? [], [
                'generate_first_invoice' => true,
                'invoice_generate_days_before' => 5,
                'billing_repeat_mode' => 'forever',
                'billing_frequency' => '1 month',
            ]),
        ]);

        $cycle = $rental->billingCycles()->where('status', 'pending')->orderBy('cycle_number')->firstOrFail();
        $cycle->update(['due_date' => now()->addDays(3)]);

        return [$rental->id, $cycle->id, now()->startOfDay()];
    });

    $this->post(route('commercial.rentals.transition', $rentalId), ['status' => 'approved'])
        ->assertSessionHasNoErrors();

    $result = withTenant(function () use ($cycleId, $today) {
        $statusAfterApproval = BillingCycle::query()->findOrFail($cycleId)->status;
        app(BillingRecurringService::class)->process($today);
        $cycle = BillingCycle::query()->findOrFail($cycleId);

        return [
            'status_after_approval' => $statusAfterApproval,
            'titles' => $cycle->financialTitles()->count(),
        ];
    });

    expect($result['status_after_approval'])->toBe('invoiced')
        ->and($result['titles'])->toBe(1);
});
