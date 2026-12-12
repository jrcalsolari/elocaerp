<?php

use App\Enums\WebhookEvent;

test('catálogo de eventos de webhook tem rótulos em português', function () {
    expect(WebhookEvent::PartnerCreated->label())->toBe('Parceiro criado');
    expect(WebhookEvent::CommercialDocumentCreated->label())->toBe('Documento comercial criado');
    expect(WebhookEvent::ReturnCreated->label())->toBe('Retorno criado');

    $options = WebhookEvent::options();

    expect($options)->toHaveCount(count(WebhookEvent::cases()));
    expect(collect($options)->pluck('value')->all())->toContain(
        'partner.created',
        'partner.updated',
        'commercial_document.created',
        'service.created',
        'return.created',
    );
});

test('eventos de webhook são agrupados para a modal', function () {
    $groups = WebhookEvent::groupedOptions();

    expect($groups)->not->toBeEmpty();
    expect(collect($groups)->pluck('key')->all())->toContain('partners', 'operations');

    $partnerGroup = collect($groups)->firstWhere('key', 'partners');
    expect(collect($partnerGroup['events'])->pluck('value')->all())->toContain(
        'partner.created',
        'partner.deleted',
    );
});
