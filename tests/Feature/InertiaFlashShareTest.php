<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('inertia compartilha flash success error e status', function () {
    actingAsTenantUser();

    $this->withSession([
        'success' => 'Cliente salvo',
        'error' => 'Não foi possível confirmar',
        'status' => 'verification-link-sent',
        'fiscal_event_print' => [
            'fiscalDocument' => 'doc-id',
            'event' => 'event-id',
            'title' => 'CC-e — NF 1',
        ],
        'sale_bill_result' => [
            'outcome' => 'rejected',
            'sale_id' => 'sale-id',
            'title' => 'NF-e rejeitada pela SEFAZ',
            'detail' => '573 — Rejeição teste',
        ],
    ])->get(route('cockpit.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('flash.success', 'Cliente salvo')
            ->where('flash.error', 'Não foi possível confirmar')
            ->where('flash.status', 'verification-link-sent')
            ->where('flash.fiscal_event_print.title', 'CC-e — NF 1')
            ->where('flash.sale_bill_result.detail', '573 — Rejeição teste')
            ->missing('flash.once')
        );
});

test('cache da aba não guarda flash de uso único', function () {
    $tabs = file_get_contents(resource_path('js/contexts/WorkspaceTabsContext.jsx'));
    $toast = file_get_contents(resource_path('js/Components/FlashToast.jsx'));
    $helper = file_get_contents(resource_path('js/utils/ephemeralFlash.js'));

    expect($tabs)->toContain('stripEphemeralPageProps')
        ->and($toast)->toContain('visitDeliversFlash')
        ->and($toast)->not->toContain('consumeEphemeralFlash')
        ->and($helper)->toContain('fiscal_event_print')
        ->and($helper)->toContain('sale_bill_result')
        ->and($helper)->toContain('workspace_modal')
        ->and($helper)->not->toContain('once');
});

test('criar cliente dispara flash.success ja existente no controller', function () {
    actingAsTenantUser();

    $this->post(route('partners.clients.store'), [
        'type' => 'pj',
        'name' => 'Cliente Toast QA',
        'legal_name' => 'Cliente Toast QA LTDA',
        'email' => 'cliente-toast-qa@test.com',
        'document' => '10088001000193',
    ])->assertRedirect(route('partners.clients.index'))
        ->assertSessionHas('success');

    $this->get(route('partners.clients.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('flash.success', fn ($message) => is_string($message) && str_contains($message, 'Cliente'))
        );
});
