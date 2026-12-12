<?php

use App\Enums\CommercialDocumentType;
use App\Enums\TicketStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\SlaPolicy;
use App\Models\TicketStageInterval;
use App\Services\Operation\TicketDashboard;
use App\Services\Operation\TicketService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('cockpit não trata como violado o chamado que ainda está dentro do prazo', function () {
    actingAsTenantUser();

    SlaPolicy::query()->where('is_default', true)->update(['use_business_hours' => false]);

    $before = app(TicketDashboard::class)->stats()['breached'];
    $branch = Branch::query()->where('active', true)->first();
    $partner = Partner::query()->where('is_client', true)->first();

    $atRisk = app(TicketService::class)->create([
        'branch_id' => $branch->id,
        'partner_id' => $partner->id,
        'subject' => 'QA perto do prazo',
    ]);
    $atRisk->ticketDetails->update([
        'first_response_due_at' => now()->addMinutes(30),
        'first_responded_at' => null,
    ]);

    $this->get(route('cockpit.tabs.show', 'geral'))
        ->assertOk()
        ->assertInertia(function ($page) use ($before) {
            $overview = $page->toArray()['props']['tabPayload']['overview'];
            $module = collect($overview['modules'])->firstWhere('id', 'atendimento');
            $stat = collect($module['stats'])->firstWhere('label', 'SLA violado');
            $alert = collect($overview['alerts'])->firstWhere('id', 'atendimento');

            expect($stat['value'])->toBe($before)
                ->and((string) ($alert['message'] ?? ''))->not->toContain('em risco');
        });
});

test('usuário autenticado pode listar chamados', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.tickets.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Tickets/Index')
        ->has('createFormProps.partners')
        ->has('stats')
    );
});

test('chamado persiste como documento comercial type ticket e número CH-', function () {
    actingAsTenantUser();

    [$branch, $partner] = withTenant(function () {
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            ['name' => 'Padrão', 'use_business_hours' => true, 'targets' => SlaPolicy::defaultTargets()],
        );

        return [
            Branch::query()->where('active', true)->first(),
            Partner::query()->where('is_client', true)->first(),
        ];
    });

    $response = $this->post(route('operation.tickets.store'), [
        'branch_id' => $branch->id,
        'partner_id' => $partner->id,
        'subject' => 'Equipamento parou',
        'description' => 'Cliente reportou falha na locação.',
        'category' => 'equipment_failure',
        'priority' => 'high',
        'channel' => 'internal',
    ]);

    $response->assertRedirect(route('operation.tickets.index'));

    withTenant(function () use ($partner, $branch) {
        $ticket = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->latest()
            ->first();

        expect($ticket)->not->toBeNull()
            ->and($ticket->number)->toStartWith('CH-')
            ->and($ticket->status)->toBe(TicketStatus::Open->value)
            ->and($ticket->branch_id)->toBe($branch->id)
            ->and($ticket->ticketDetails)->not->toBeNull()
            ->and($ticket->ticketDetails->first_response_due_at)->not->toBeNull()
            ->and($ticket->parties()->where('partner_id', $partner->id)->exists())->toBeTrue();
    });
});

test('transição de situação registra intervalo de tempo por etapa', function () {
    actingAsTenantUser();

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
            'subject' => 'Teste SLA',
            'description' => 'Intervalo de etapa',
        ]);
    });

    $response = $this->post(route('operation.tickets.transition', $ticket), [
        'status' => TicketStatus::InProgress->value,
    ]);

    $response->assertRedirect();

    withTenant(function () use ($ticket) {
        $fresh = CommercialDocument::query()->find($ticket->id);

        expect($fresh->status)->toBe(TicketStatus::InProgress->value)
            ->and(TicketStageInterval::query()->where('commercial_document_id', $ticket->id)->count())->toBeGreaterThan(1)
            ->and($fresh->ticketDetails->first_responded_at)->not->toBeNull();
    });
});

test('chamado pode gerar ordem de serviço filha sem encerrar', function () {
    actingAsTenantUser();

    $ticket = withTenant(function () {
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            ['name' => 'Padrão', 'use_business_hours' => true, 'targets' => SlaPolicy::defaultTargets()],
        );

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();
        $ticket = app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'Converter O.S.',
        ]);

        app(TicketService::class)->transition($ticket, TicketStatus::InProgress);

        return $ticket->fresh();
    });

    $response = $this->post(route('operation.tickets.convert-service-order', $ticket));

    $response->assertRedirect();

    withTenant(function () use ($ticket) {
        $fresh = CommercialDocument::query()->with('serviceOrderChild')->find($ticket->id);

        expect($fresh->serviceOrderChild)->not->toBeNull()
            ->and($fresh->serviceOrderChild->number)->toStartWith('OS-')
            ->and($fresh->serviceOrderChild->parent_id)->toBe($ticket->id)
            ->and($fresh->status)->not->toBe(TicketStatus::Closed->value);
    });
});

test('lista expõe widgets de SLA em risco e violado', function () {
    actingAsTenantUser();

    withTenant(function () {
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            ['name' => 'Padrão', 'use_business_hours' => false, 'targets' => SlaPolicy::defaultTargets()],
        );

        SlaPolicy::query()->where('is_default', true)->update(['use_business_hours' => false]);

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        $breachedTicket = app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'SLA violado',
        ]);

        $breachedTicket->ticketDetails->update([
            'first_response_due_at' => now()->subHour(),
        ]);

        $atRiskTicket = app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'SLA em risco',
        ]);

        $openedAt = now()->subHours(9);
        $atRiskTicket->forceFill(['created_at' => $openedAt, 'updated_at' => $openedAt])->save();
        $atRiskTicket->ticketDetails->update([
            'first_response_due_at' => now()->addMinutes(30),
            'first_responded_at' => null,
        ]);
    });

    $response = $this->get(route('operation.tickets.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Tickets/Index')
        ->where('stats.breached', fn ($count) => $count >= 1)
        ->where('stats.at_risk', fn ($count) => $count >= 1)
        ->has('dashboard.kpis', 4)
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
    );
});

test('detalhe do chamado expõe SLA e timeline', function () {
    actingAsTenantUser();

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
            'subject' => 'Detalhe',
            'description' => 'Conteúdo do chamado',
        ]);
    });

    $response = $this->get(route('operation.tickets.show', $ticket));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Tickets/Show')
        ->has('ticket')
        ->has('sla')
        ->has('stageBreakdown')
        ->has('unifiedAttachments')
    );
});

test('listagem de chamados no modo kanban agrupa por situação', function () {
    actingAsTenantUser();

    withTenant(function () {
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            ['name' => 'Padrão', 'use_business_hours' => true, 'targets' => SlaPolicy::defaultTargets()],
        );

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();
        $service = app(TicketService::class);

        $service->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'Kanban aberto',
            'description' => 'Card na coluna aberto.',
        ]);
    });

    $response = $this->get(route('operation.tickets.index', ['view' => 'kanban']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Tickets/Index')
        ->where('filters.view', 'kanban')
        ->has('kanban.columns')
        ->where('kanban.columns.0.key', 'open')
        ->where('kanban.columns.0.count', fn ($count) => $count >= 1)
        ->has('kanban.columns.0.items')
    );
});

test('primeira resposta atrasada permanece breached e nao vira met', function () {
    actingAsTenantUser();

    $ticket = withTenant(function () {
        SlaPolicy::query()->where('is_default', true)->update(['use_business_hours' => false]);
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            ['name' => 'Padrão', 'use_business_hours' => false, 'targets' => SlaPolicy::defaultTargets()],
        );

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        $ticket = app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'Resposta atrasada',
            'description' => 'SLA de 1ª resposta já vencido.',
        ]);

        $ticket->ticketDetails->update([
            'first_response_due_at' => now()->subHour(),
            'first_responded_at' => null,
            'resolution_due_at' => now()->addDays(2),
        ]);

        return $ticket->fresh(['ticketDetails', 'branch']);
    });

    $this->post(route('operation.tickets.occurrences.store', $ticket), [
        'body' => 'Primeira resposta depois do prazo.',
        'visibility' => 'public',
    ])->assertRedirect();

    $this->get(route('operation.tickets.show', $ticket))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Tickets/Show')
            ->where('sla.first_response', 'breached')
            ->where('sla.first_responded_at', fn ($value) => filled($value))
        );
});

test('resolucao nao fica paused em chamado aberto fora do expediente', function () {
    actingAsTenantUser();

    $this->travelTo(Carbon::parse('2026-09-12 10:00:00'));

    $ticket = withTenant(function () {
        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            [
                'name' => 'Padrão',
                'use_business_hours' => true,
                'pause_on_waiting' => true,
                'targets' => SlaPolicy::defaultTargets(),
            ],
        );
        SlaPolicy::query()->where('is_default', true)->update([
            'use_business_hours' => true,
            'pause_on_waiting' => true,
        ]);

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        $ticket = app(TicketService::class)->create([
            'branch_id' => $branch->id,
            'partner_id' => $partner->id,
            'subject' => 'Aberto no sábado',
            'description' => 'Resolução não deve pausar só por estar fora do expediente.',
        ]);

        $ticket->ticketDetails->update([
            'first_response_due_at' => now()->addDay(),
            'resolution_due_at' => now()->addDays(5),
            'first_responded_at' => null,
            'resolved_at' => null,
        ]);

        return $ticket->fresh(['ticketDetails', 'branch']);
    });

    $this->get(route('operation.tickets.show', $ticket))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Tickets/Show')
            ->where('ticket.status', TicketStatus::Open->value)
            ->where('sla.resolution', fn ($state) => $state !== 'paused')
        );
});

test('lookup de contratos do chamado usa label pt-BR da situação', function () {
    actingAsTenantUser();

    [$partner, $rental] = withTenant(function () {
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente Contrato QA',
            'status' => 'active',
            'is_client' => true,
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'partially_shipped',
            'number' => 'LOC-DEMO-PARTIALLY_SHIPPED-QA',
            'total' => 100,
        ]);

        $rental->parties()->create([
            'partner_id' => $partner->id,
            'role' => 'customer',
        ]);

        return [$partner, $rental];
    });

    $response = $this->getJson(route('api.lookup.partners.active-rentals', $partner))
        ->assertOk()
        ->json('rentals');

    $row = collect($response)->firstWhere('id', $rental->id);

    expect($row)->not->toBeNull()
        ->and($row['status'])->toBe('partially_shipped')
        ->and($row['status_label'])->toBe('Parcialmente enviada')
        ->and($row['label'])->toContain('Parcialmente enviada')
        ->and($row['label'])->not->toContain('partially_shipped');
});

test('cancelar chamado usa o mesmo endpoint de transicao', function () {
    actingAsTenantUser();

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
            'subject' => 'Cancelar UX',
            'description' => 'Transição irreversível com confirmação na UI.',
        ]);
    });

    $this->post(route('operation.tickets.transition', $ticket), [
        'status' => TicketStatus::Cancelled->value,
    ])->assertRedirect();

    withTenant(function () use ($ticket) {
        expect($ticket->fresh()->status)->toBe(TicketStatus::Cancelled->value);
    });
});

test('gerar os continua no endpoint convert-service-order', function () {
    actingAsTenantUser();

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
            'subject' => 'Gerar OS UX',
        ]);
    });

    $this->post(route('operation.tickets.convert-service-order', $ticket))->assertRedirect();

    withTenant(function () use ($ticket) {
        $fresh = CommercialDocument::query()->with('serviceOrderChild')->find($ticket->id);

        expect($fresh->serviceOrderChild)->not->toBeNull()
            ->and($fresh->status)->toBe(TicketStatus::InProgress->value);
    });
});

test('kanban de chamados respeita filtro TQL de situação', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.tickets.index', [
        'view' => 'kanban',
        'tql' => 'status = "cancelled"',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.view', 'kanban')
        ->has('kanban.columns')
        ->where('kanban.columns.0.key', 'open')
        ->where('kanban.columns.0.count', 0)
    );
});
