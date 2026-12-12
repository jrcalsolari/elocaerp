<?php

use App\Support\Activation\ActivationXmlSignatureInspector;

test('inspector detecta ausência de assinatura em xml simples', function () {
    $xml = '<?xml version="1.0"?><root><mod>55</mod></root>';
    $result = ActivationXmlSignatureInspector::inspect($xml);

    expect($result['present'])->toBeFalse();
});
