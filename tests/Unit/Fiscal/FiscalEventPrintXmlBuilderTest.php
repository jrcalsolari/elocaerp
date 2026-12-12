<?php

use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentEvent;
use App\Services\Fiscal\FiscalEventPrintXmlBuilder;
use App\Services\Fiscal\NfeDaeventoService;

test('monta procEventoNFe a partir da resposta SOAP da SEFAZ para impressão', function () {
    $soap = <<<'XML'
<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://www.w3.org/2003/05/soap-envelope"><soap:Body><nfeResultMsg><retEnvEvento versao="1.00" xmlns="http://www.portalfiscal.inf.br/nfe"><retEvento versao="1.00"><infEvento><cStat>135</cStat><xMotivo>Evento registrado e vinculado a NF-e</xMotivo><chNFe>35261150355890000122550010000003331261254349</chNFe><tpEvento>110110</tpEvento><nSeqEvento>1</nSeqEvento><cOrgao>35</cOrgao><tpAmb>2</tpAmb><dhRegEvento>2026-11-02T11:23:17-03:00</dhRegEvento><nProt>135260009750327</nProt></infEvento></retEvento></retEnvEvento></nfeResultMsg></soap:Body></soap:Envelope>
XML;

    $event = new FiscalDocumentEvent([
        'event_type' => 'cce',
        'status' => 'authorized',
        'xml_content' => $soap,
        'metadata' => [
            'correction' => 'O nome do responsável é Junior não JUnior',
        ],
    ]);

    $proc = app(FiscalEventPrintXmlBuilder::class)->resolve($event);

    expect($proc)->not->toBeNull()
        ->and($proc)->toContain('procEventoNFe')
        ->and($proc)->toContain('<xCorrecao>')
        ->and($proc)->toContain('Junior não JUnior')
        ->and($proc)->toContain('<retEvento');
});

test('monta procEventoNFe de cancelamento a partir da resposta SOAP', function () {
    $soap = <<<'XML'
<retEnvEvento xmlns="http://www.portalfiscal.inf.br/nfe"><retEvento versao="1.00"><infEvento><cStat>135</cStat><xMotivo>Evento registrado e vinculado a NF-e</xMotivo><chNFe>35261150355890000122550010000003331261254349</chNFe><tpEvento>110111</tpEvento><nSeqEvento>1</nSeqEvento><cOrgao>35</cOrgao><tpAmb>2</tpAmb><dhRegEvento>2026-11-02T12:00:00-03:00</dhRegEvento><nProt>135260009750399</nProt></infEvento></retEvento></retEnvEvento>
XML;

    $document = new FiscalDocument([
        'number' => '333',
        'protocol' => '135260009750322',
    ]);

    $event = new FiscalDocumentEvent([
        'event_type' => 'cancelamento',
        'status' => 'authorized',
        'xml_content' => $soap,
        'metadata' => [
            'reason' => 'Cancelamento por erro operacional na emissão do documento.',
            'nfe_protocol' => '135260009750322',
        ],
    ]);
    $event->setRelation('fiscalDocument', $document);

    $proc = app(FiscalEventPrintXmlBuilder::class)->resolve($event);

    expect($proc)->not->toBeNull()
        ->and($proc)->toContain('procEventoNFe')
        ->and($proc)->toContain('<xJust>')
        ->and($proc)->toContain('Cancelamento por erro operacional')
        ->and($proc)->toContain('<nProt>135260009750322</nProt>');
});

test('gera PDF da CC-e a partir da resposta SOAP', function () {
    $soap = <<<'XML'
<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://www.w3.org/2003/05/soap-envelope"><soap:Body><retEnvEvento xmlns="http://www.portalfiscal.inf.br/nfe"><retEvento versao="1.00"><infEvento><cStat>135</cStat><xMotivo>Evento registrado e vinculado a NF-e</xMotivo><chNFe>35261150355890000122550010000003331261254349</chNFe><tpEvento>110110</tpEvento><nSeqEvento>1</nSeqEvento><cOrgao>35</cOrgao><tpAmb>2</tpAmb><dhRegEvento>2026-11-02T11:23:17-03:00</dhRegEvento><nProt>135260009750327</nProt></infEvento></retEvento></retEnvEvento></soap:Body></soap:Envelope>
XML;

    $branch = new Branch([
        'name' => 'SAO CAETANO MATERIAIS PARA CONSTRUCAO',
        'document_digits' => '50355890000122',
        'address' => [
            'street' => 'RUA BENEDITO DIAS DE ALMEIDA',
            'number' => '276',
            'neighborhood' => 'CENTRO',
            'city' => 'ITATINGA',
            'state' => 'SP',
            'zip_code' => '18690073',
        ],
        'phone' => '1438489300',
        'email' => 'test@example.com',
    ]);

    $document = new FiscalDocument(['number' => '333']);
    $document->setRelation('branch', $branch);

    $event = new FiscalDocumentEvent([
        'event_type' => 'cce',
        'status' => 'authorized',
        'xml_content' => $soap,
        'metadata' => ['correction' => 'O nome do responsável é Junior não JUnior'],
    ]);
    $event->setRelation('fiscalDocument', $document);

    $pdf = app(NfeDaeventoService::class)->render($event);

    expect(strlen($pdf))->toBeGreaterThan(1000);
});
