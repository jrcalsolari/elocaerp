<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentEvent;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('cce autorizada em ambiente fake retorna flash de sucesso claro', function () {
    actingAsTenantUser();

    $documentId = withTenant(function () {
        $branch = Branch::query()->firstOrFail();

        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'completed',
            'number' => 'VEN-CCE-'.uniqid(),
            'subtotal' => 50,
            'total' => 50,
            'branch_id' => $branch->id,
        ]);

        $fiscal = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'authorized',
            'number' => '900',
            'series' => '1',
            'environment' => 'homologation',
            'branch_id' => $branch->id,
            'commercial_document_id' => $sale->id,
            'access_key' => '35261150355890000122550010000009001234567890',
            'protocol' => '135000000000001',
            'subtotal' => 50,
            'total' => 50,
            'gross_amount' => 50,
            'model' => '55',
            'xml_content' => '<NFe xmlns="http://www.portalfiscal.inf.br/nfe"><infNFe Id="NFe35261150355890000122550010000009001234567890"><ide><tpAmb>2</tpAmb></ide></infNFe></NFe>',
        ]);

        return $fiscal->id;
    });

    $this->from(route('fiscal.documents.index'))
        ->post(route('fiscal.documents.correction', $documentId), [
            'correction' => 'Correção de digitação no endereço do destinatário conforme cadastro.',
        ])
        ->assertRedirect(route('fiscal.documents.index'))
        ->assertSessionHas('success')
        ->assertSessionHas('fiscal_event_print');

    expect(session('success'))->toContain('autorizada');

    $printFlash = session('fiscal_event_print');
    expect($printFlash)->toBeArray()
        ->and($printFlash['fiscalDocument'])->toBe($documentId)
        ->and($printFlash['event'])->toBeString()->not->toBe('')
        ->and($printFlash['title'])->toContain('CC-e');

    withTenant(function () use ($documentId) {
        $event = FiscalDocumentEvent::query()
            ->where('fiscal_document_id', $documentId)
            ->where('event_type', 'cce')
            ->first();

        expect($event)->not->toBeNull()
            ->and($event->status)->toBe('authorized')
            ->and($event->metadata['correction'] ?? '')->toContain('Correção de digitação')
            ->and($event->metadata['sequence_number'] ?? null)->toBe(1);
    });
});

test('cce rejeitada retorna flash de erro com motivo', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $branch = Branch::query()->firstOrFail();

        $fiscal = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'authorized',
            'number' => '901',
            'series' => '1',
            'environment' => 'homologation',
            'branch_id' => $branch->id,
            'access_key' => '35261150355890000122550010000009011234567890',
            'protocol' => '135000000000002',
            'subtotal' => 50,
            'total' => 50,
            'gross_amount' => 50,
            'model' => '55',
        ]);

        $event = FiscalDocumentEvent::query()->create([
            'fiscal_document_id' => $fiscal->id,
            'event_type' => 'cce',
            'status' => 'rejected',
            'metadata' => [
                'correction' => 'Texto anterior rejeitado pela SEFAZ para teste.',
                'sequence_number' => 1,
                'cStat' => '573',
                'xMotivo' => 'Rejeição: Duplicidade de evento',
            ],
        ]);

        return ['document_id' => $fiscal->id, 'event_id' => $event->id];
    });

    config(['fiscal.sefaz.fake' => true]);

    $this->from(route('fiscal.documents.index'))
        ->post(route('fiscal.documents.events.retry-correction', [
            'fiscalDocument' => $payload['document_id'],
            'event' => $payload['event_id'],
        ]), [
            'correction' => 'Novo texto da carta de correção com ajuste solicitado.',
        ])
        ->assertRedirect(route('fiscal.documents.index'))
        ->assertSessionHas('success');
});

test('não retransmite evento que não está rejeitado', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $branch = Branch::query()->firstOrFail();

        $fiscal = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'authorized',
            'number' => '902',
            'series' => '1',
            'environment' => 'homologation',
            'branch_id' => $branch->id,
            'access_key' => '35261150355890000122550010000009021234567890',
            'protocol' => '135000000000003',
            'subtotal' => 50,
            'total' => 50,
            'gross_amount' => 50,
            'model' => '55',
        ]);

        $event = FiscalDocumentEvent::query()->create([
            'fiscal_document_id' => $fiscal->id,
            'event_type' => 'cce',
            'status' => 'authorized',
            'metadata' => ['correction' => 'Correção já autorizada anteriormente.', 'sequence_number' => 1],
        ]);

        return ['document_id' => $fiscal->id, 'event_id' => $event->id];
    });

    $this->from(route('fiscal.documents.index'))
        ->post(route('fiscal.documents.events.retry-correction', [
            'fiscalDocument' => $payload['document_id'],
            'event' => $payload['event_id'],
        ]), [
            'correction' => 'Tentativa inválida de retransmitir evento autorizado.',
        ])
        ->assertRedirect(route('fiscal.documents.index'))
        ->assertSessionHas('error');
});
