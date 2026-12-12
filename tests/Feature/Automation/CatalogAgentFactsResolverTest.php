<?php

declare(strict_types=1);

use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Enums\CommercialDocumentType;
use App\Enums\TicketOccurrenceType;
use App\Enums\TicketOccurrenceVisibility;
use App\Models\CommercialDocument;
use App\Models\TicketOccurrence;
use App\Services\Automation\CatalogAgentFactsRegistry;
use App\Services\Automation\CatalogAgentFactsResolver;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    actingAsTenantUser();
});

it('cobre todos os catalog_keys com provedor de fatos', function () {
    $resolver = app(CatalogAgentFactsResolver::class);

    foreach (CatalogAgentFactsRegistry::catalogKeys() as $key) {
        expect($resolver->supports($key))->toBeTrue("Falta provedor para {$key}");
        $resolver->resolve($key);
    }

    expect(DefaultAgentsCatalog::agents())->not->toBeEmpty();
});

it('chamado sem interação usa timeline e não updated_at recente', function () {
    $stale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-PARADO-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
        'created_at' => now()->subDays(10),
        'updated_at' => now(),
    ]);

    TicketOccurrence::query()->create([
        'commercial_document_id' => $stale->id,
        'type' => TicketOccurrenceType::Comment,
        'body' => 'Follow-up',
        'visibility' => TicketOccurrenceVisibility::Internal,
        'occurred_at' => now()->subDays(8),
    ]);

    $active = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-OK-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);

    TicketOccurrence::query()->create([
        'commercial_document_id' => $active->id,
        'type' => TicketOccurrenceType::Comment,
        'body' => 'Atual',
        'visibility' => TicketOccurrenceVisibility::Internal,
        'occurred_at' => now()->subDay(),
    ]);

    $result = app(CatalogAgentFactsResolver::class)->resolve('chamado-sem-atualizacao');

    expect($result->count)->toBeGreaterThanOrEqual(1)
        ->and($result->requiredIdentifiers)->toContain($stale->number)
        ->and($result->requiredIdentifiers)->not->toContain($active->number);
});

it('sla_event antigo não conta como interação no chamado', function () {
    $ticket = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-SLA-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
        'created_at' => now()->subDays(10),
        'updated_at' => now(),
    ]);

    TicketOccurrence::query()->create([
        'commercial_document_id' => $ticket->id,
        'type' => TicketOccurrenceType::SlaEvent,
        'body' => 'SLA',
        'visibility' => TicketOccurrenceVisibility::Internal,
        'occurred_at' => now()->subDays(9),
    ]);

    $ticket->forceFill(['created_at' => now()->subDays(10)])->save();

    $result = app(CatalogAgentFactsResolver::class)->resolve('chamado-sem-atualizacao', $ticket->fresh());

    expect($result->count)->toBe(1)
        ->and($result->summaryText)->toContain($ticket->number)
        ->and($result->summaryText)->toContain('sem interação');
});

it('fato de chamado em contexto traz número do registro', function () {
    $ticket = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-CTX-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
    ]);

    $result = app(CatalogAgentFactsResolver::class)->resolve('chamado-sem-atualizacao', $ticket);

    expect($result->summaryText)->toContain($ticket->number);
});
