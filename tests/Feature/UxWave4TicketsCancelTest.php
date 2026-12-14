<?php

use App\Enums\TicketStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\SlaPolicy;
use App\Models\TenantSetting;
use App\Services\Operation\TicketService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('cancelar chamado via HandlesModelCancellation marca como cancelado', function () {
    $ticket = withTenant(function () {
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            ['name' => 'Padrão', 'use_business_hours' => true, 'targets' => SlaPolicy::defaultTargets()],
        );

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        return app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'Cancelar pela lista',
        ]);
    });

    actingAsTenantUser();

    $this->post(route('operation.tickets.cancel', $ticket))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($ticket) {
        expect($ticket->fresh()->status)->toBe(TicketStatus::Cancelled->value)
            ->and(CommercialDocument::query()->find($ticket->id))->not->toBeNull();
    });
});

test('listagem de chamados aceita filtro sla_card e devolve sla_state', function () {
    actingAsTenantUser();

    $this->get(route('operation.tickets.index', ['sla_card' => 'open']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Tickets/Index')
            ->where('filters.sla_card', 'open')
            ->has('stats.open')
            ->has('dashboard.kpis', 4)
            ->has('dashboard.charts', 2)
            ->has('dashboard.charts.1.categories', 14)
            ->has('dashboard.insights')
            ->has('items.data'));
});

test('settings PDV nao gravam modo de NFC-e (configuracao por filial)', function () {
    actingAsTenantUser();

    $this->put(route('settings.pdv-settings.update'), [
        'emit_nfce_mode' => '2',
    ])->assertSessionHasNoErrors();

    expect(TenantSetting::query()->where('key', 'pdv.emit_nfce_mode')->exists())->toBeFalse();
});
