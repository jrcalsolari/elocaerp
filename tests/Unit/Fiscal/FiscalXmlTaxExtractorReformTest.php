<?php

use App\Services\Fiscal\FiscalXmlTaxExtractor;

test('IBS e CBS são lidos dentro de gIBSCBS', function () {
    $imposto = json_decode('{
        "IBSCBS": {
            "CST": "000",
            "cClassTrib": "000001",
            "gIBSCBS": {
                "gIBSUF": {"vBC": "100.00", "pIBSUF": "0.1000", "vIBSUF": "0.10"},
                "gIBSMun": {"vBC": "100.00", "pIBSMun": "0.0000", "vIBSMun": "0.00"},
                "gCBS": {"vBC": "100.00", "pCBS": "0.9000", "vCBS": "0.90"}
            }
        }
    }');

    $taxes = collect((new FiscalXmlTaxExtractor)->extractFromItem($imposto))->keyBy('tax_code');

    expect($taxes['IBS_STATE']['rate'])->toEqual(0.1)
        ->and($taxes['IBS_STATE']['groups']['cst'])->toBe('000')
        ->and($taxes['IBS_STATE']['groups']['class_trib'])->toBe('000001')
        ->and($taxes['IBS_MUNICIPAL']['rate'])->toEqual(0.0)
        ->and($taxes['CBS']['rate'])->toEqual(0.9)
        ->and($taxes['CBS']['groups']['class_trib'])->toBe('000001');
});
