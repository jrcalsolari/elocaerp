<?php

declare(strict_types=1);

use App\Support\Automation\AutomationTriggerEventCatalog;

it('expõe eventos created updated deleted por escopo de filtro', function (): void {
    $labels = AutomationTriggerEventCatalog::labels();

    expect($labels)->toHaveKey('partner.created')
        ->and($labels)->toHaveKey('product.updated')
        ->and($labels)->toHaveKey('sale.created')
        ->and($labels)->toHaveKey('commercial.sale.updated');
});

it('identifica eventos de documento comercial para varredura', function (): void {
    expect(AutomationTriggerEventCatalog::isCommercialDocumentPeriodicEvent('sale.updated'))->toBeTrue()
        ->and(AutomationTriggerEventCatalog::isCommercialDocumentPeriodicEvent('partner.created'))->toBeFalse();
});
