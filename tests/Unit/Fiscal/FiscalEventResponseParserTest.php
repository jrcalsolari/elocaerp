<?php

use App\Services\Fiscal\FiscalEventResponseParser;

test('interpreta cStat do evento dentro do lote SOAP e não o cStat 128 do envelope', function () {
    $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://www.w3.org/2003/05/soap-envelope"><soap:Body><nfeResultMsg xmlns="http://www.portalfiscal.inf.br/nfe/wsdl/NFeRecepcaoEvento4"><retEnvEvento versao="1.00" xmlns="http://www.portalfiscal.inf.br/nfe"><cStat>128</cStat><xMotivo>Lote de Evento Processado</xMotivo><retEvento versao="1.00"><infEvento><cStat>135</cStat><xMotivo>Evento registrado e vinculado a NF-e</xMotivo><nProt>135260009750327</nProt><dhRegEvento>2026-11-02T11:23:17-03:00</dhRegEvento></infEvento></retEvento></retEnvEvento></nfeResultMsg></soap:Body></soap:Envelope>
XML;

    $parsed = app(FiscalEventResponseParser::class)->parse($xml);

    expect($parsed['authorized'])->toBeTrue()
        ->and($parsed['cStat'])->toBe('135')
        ->and($parsed['xMotivo'])->toBe('Evento registrado e vinculado a NF-e')
        ->and($parsed['protocol'])->toBe('135260009750327')
        ->and($parsed['registered_at'])->toBe('2026-11-02T11:23:17-03:00');
});

test('interpreta rejeição real do evento', function () {
    $xml = <<<'XML'
<retEnvEvento xmlns="http://www.portalfiscal.inf.br/nfe"><cStat>128</cStat><xMotivo>Lote de Evento Processado</xMotivo><retEvento><infEvento><cStat>573</cStat><xMotivo>Rejeição: Duplicidade de evento</xMotivo></infEvento></retEvento></retEnvEvento>
XML;

    $parsed = app(FiscalEventResponseParser::class)->parse($xml);

    expect($parsed['authorized'])->toBeFalse()
        ->and($parsed['cStat'])->toBe('573')
        ->and($parsed['xMotivo'])->toContain('Duplicidade');
});
