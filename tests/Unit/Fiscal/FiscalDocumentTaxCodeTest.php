<?php

use App\Support\Fiscal\FiscalDocumentTaxCode;

test('códigos reforma longos são aceitos na persistência', function () {
    expect(FiscalDocumentTaxCode::forStorage('IBS_MUNICIPAL'))->toBe('IBS_MUNICIPAL')
        ->and(strlen(FiscalDocumentTaxCode::forStorage('ibs_municipal')))->toBeLessThanOrEqual(FiscalDocumentTaxCode::MAX_LENGTH)
        ->and(FiscalDocumentTaxCode::forStorage('ICMS'))->toBe('ICMS');
});
