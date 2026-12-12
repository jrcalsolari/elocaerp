<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentEvent;
use App\Services\Operation\SaleFiscalCancellationReversalService;
use InvalidArgumentException;
use NFePHP\Common\Soap\SoapFake;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Tools;
use NFSe\Config\Config;
use NFSe\Services\NFSeClient;

class FiscalEventService
{
    public function __construct(
        private readonly CertificateA1Service $certificateService,
        private readonly FiscalEventResponseParser $eventResponseParser,
        private readonly FiscalEventPrintXmlBuilder $printXmlBuilder,
    ) {}

    public function registerCorrection(FiscalDocument $document, string $correctionText): FiscalDocumentEvent
    {
        $this->assertNfeAuthorized($document);
        $this->assertCorrectionText($correctionText);

        $nSeq = $this->nextCceSequence($document);

        $event = FiscalDocumentEvent::query()->create([
            'fiscal_document_id' => $document->id,
            'event_type' => 'cce',
            'status' => 'pending',
            'metadata' => [
                'correction' => $correctionText,
                'sequence_number' => $nSeq,
            ],
        ]);

        return $this->transmitCce($document, $event, $correctionText, $nSeq);
    }

    public function retryCorrection(FiscalDocumentEvent $event, string $correctionText): FiscalDocumentEvent
    {
        $document = $event->fiscalDocument ?? FiscalDocument::query()->findOrFail($event->fiscal_document_id);
        $this->assertNfeAuthorized($document);
        $this->assertCorrectionText($correctionText);

        if ($event->event_type !== 'cce' || $event->status !== 'rejected') {
            throw new InvalidArgumentException('Somente cartas de correção rejeitadas podem ser retransmitidas.');
        }

        $nSeq = (int) ($event->metadata['sequence_number'] ?? 0);
        if ($nSeq < 1) {
            $nSeq = $this->nextCceSequence($document);
        }

        $event->update([
            'status' => 'pending',
            'protocol' => null,
            'xml_content' => null,
            'metadata' => array_merge($event->metadata ?? [], [
                'correction' => $correctionText,
                'sequence_number' => $nSeq,
            ]),
        ]);

        return $this->transmitCce($document, $event->fresh(), $correctionText, $nSeq);
    }

    public function registerCancellation(FiscalDocument $document, string $reason): FiscalDocumentEvent
    {
        $this->assertAuthorized($document);

        $event = FiscalDocumentEvent::query()->create([
            'fiscal_document_id' => $document->id,
            'event_type' => 'cancelamento',
            'status' => 'pending',
            'metadata' => [
                'reason' => $reason,
                'nfe_protocol' => (string) ($document->protocol ?? ''),
            ],
        ]);

        if (config('fiscal.sefaz.fake', true)) {
            $event = $this->finalizeEvent($event, 'authorized', 'FAKE-CANC-'.now()->format('YmdHis'));
            $document->update(['status' => 'cancelled']);
            $this->applySaleReversalAfterCancellation($document->fresh());

            return $event;
        }

        if (! in_array($document->type, [FiscalDocumentType::Nfe, FiscalDocumentType::Nfce], true)) {
            return $this->cancelNfse($document, $event, $reason);
        }

        $tools = $this->makeTools($document);
        $response = $tools->sefazCancela(
            $document->access_key,
            $reason,
            $document->protocol ?? '',
        );

        $event = $this->handleEventResponse($event, $response);

        if ($event->status === 'authorized') {
            try {
                $authorizedXml = Complements::cancelRegister($document->xml_content ?? '', $event->xml_content ?? $response);
                $document->update([
                    'status' => 'cancelled',
                    'xml_content' => $authorizedXml,
                ]);
            } catch (\Throwable) {
                $document->update(['status' => 'cancelled']);
            }

            $this->applySaleReversalAfterCancellation($document->fresh());
        }

        return $event;
    }

    private function applySaleReversalAfterCancellation(FiscalDocument $document): void
    {
        app(SaleFiscalCancellationReversalService::class)->reverseWhenSaleOrigin($document);
    }

    public function registerInutilization(
        FiscalDocument $document,
        string $justification,
        ?string $series = null,
        ?int $nIni = null,
        ?int $nFin = null,
    ): FiscalDocumentEvent {
        if (in_array($document->status, ['authorized', 'cancelled', 'issued'], true)) {
            throw new InvalidArgumentException('Inutilização disponível somente para faixa ou número não utilizado.');
        }

        $branch = $document->branch;
        $series ??= $document->series ?? '1';
        $nIni ??= (int) ($document->number ?? 1);
        $nFin ??= $nIni;

        $event = FiscalDocumentEvent::query()->create([
            'fiscal_document_id' => $document->id,
            'event_type' => 'inutilizacao',
            'status' => 'pending',
            'metadata' => [
                'justification' => $justification,
                'series' => $series,
                'nIni' => $nIni,
                'nFin' => $nFin,
            ],
        ]);

        if (config('fiscal.sefaz.fake', true)) {
            return $this->finalizeEvent($event, 'authorized', 'FAKE-INUT-'.now()->format('YmdHis'));
        }

        $tools = $this->makeTools($document);
        $response = $tools->sefazInutiliza(
            $series,
            $nIni,
            $nFin,
            $justification,
        );

        return $this->handleEventResponse($event, $response);
    }

    public function registerGovPayment(FiscalDocument $document, array $paymentData): FiscalDocumentEvent
    {
        return FiscalDocumentEvent::query()->create([
            'fiscal_document_id' => $document->id,
            'event_type' => 'pagamento_gov',
            'status' => 'pending',
            'metadata' => $paymentData,
        ]);
    }

    private function cancelNfse(FiscalDocument $document, FiscalDocumentEvent $event, string $reason): FiscalDocumentEvent
    {
        if (! class_exists(NFSeClient::class)) {
            throw new InvalidArgumentException('Pacote NFS-e não instalado.');
        }

        $branch = $document->branch;
        $certificate = $this->certificateService->readCertificate($branch);
        $config = new Config;
        $config->setCertificate($certificate);
        $client = new NFSeClient($config);
        $response = $client->cancelarNFSe($document->access_key ?? '', $reason, 1);

        $authorized = (bool) ($response['sucesso'] ?? false);
        $event->update([
            'status' => $authorized ? 'authorized' : 'rejected',
            'protocol' => $response['protocolo'] ?? null,
            'xml_content' => $response['xml'] ?? null,
            'metadata' => array_merge($event->metadata ?? [], [
                'cStat' => $response['codigo'] ?? null,
                'xMotivo' => $response['mensagem'] ?? null,
            ]),
        ]);

        if ($authorized) {
            $document->update(['status' => 'cancelled']);
        }

        return $event->fresh();
    }

    private function makeTools(FiscalDocument $document): Tools
    {
        $branch = $document->branch;
        $configJson = $this->certificateService->buildToolsConfigJson($branch);
        $certificate = $this->certificateService->readCertificate($branch);
        $tools = new Tools($configJson, $certificate);
        $tools->model($document->type === FiscalDocumentType::Nfce ? '65' : '55');
        $tools->setVerAplic(config('fiscal.ver_aplic', 'GestaoHub/1.0'));

        if (config('fiscal.sefaz.fake', true)) {
            $soap = new SoapFake;
            $soap->disableCertValidation(true);
            $tools->loadSoapClass($soap);
        }

        return $tools;
    }

    private function handleEventResponse(FiscalDocumentEvent $event, string $response): FiscalDocumentEvent
    {
        $parsed = $this->eventResponseParser->parse($response);

        $metadata = array_merge($event->metadata ?? [], [
            'cStat' => $parsed['cStat'],
            'xMotivo' => $parsed['xMotivo'],
        ]);

        if ($parsed['registered_at']) {
            $metadata['sefaz_registered_at'] = $parsed['registered_at'];
        }

        $event->update([
            'status' => $parsed['authorized'] ? 'authorized' : 'rejected',
            'protocol' => $parsed['protocol'] !== '' ? $parsed['protocol'] : null,
            'xml_content' => $response,
            'metadata' => $metadata,
        ]);

        $event = $event->fresh();

        if ($event->status === 'authorized') {
            return $this->printXmlBuilder->persistPrintableXml($event);
        }

        return $event;
    }

    private function transmitCce(
        FiscalDocument $document,
        FiscalDocumentEvent $event,
        string $correctionText,
        int $nSeq,
    ): FiscalDocumentEvent {
        if (config('fiscal.sefaz.fake', true)) {
            return $this->finalizeEvent($event, 'authorized', 'FAKE-CCE-'.now()->format('YmdHis'));
        }

        $tools = $this->makeTools($document);
        $response = $tools->sefazCCe(
            $document->access_key,
            $correctionText,
            $nSeq,
        );

        return $this->handleEventResponse($event, $response);
    }

    private function nextCceSequence(FiscalDocument $document): int
    {
        return $document->events()
            ->where('event_type', 'cce')
            ->where('status', 'authorized')
            ->count() + 1;
    }

    private function assertCorrectionText(string $correctionText): void
    {
        $length = mb_strlen(trim($correctionText));

        if ($length < 15) {
            throw new InvalidArgumentException('A carta de correção deve ter no mínimo 15 caracteres.');
        }

        if ($length > 1000) {
            throw new InvalidArgumentException('A carta de correção pode ter no máximo 1000 caracteres.');
        }
    }

    private function finalizeEvent(FiscalDocumentEvent $event, string $status, string $protocol): FiscalDocumentEvent
    {
        $registeredAt = now()->format('Y-m-d\TH:i:sP');
        $metadata = array_merge($event->metadata ?? [], [
            'cStat' => '135',
            'xMotivo' => 'Evento registrado (ambiente fake)',
            'sefaz_registered_at' => $registeredAt,
        ]);

        $updates = [
            'status' => $status,
            'protocol' => $protocol,
            'metadata' => $metadata,
        ];

        if ($status === 'authorized' && in_array($event->event_type, ['cce', 'cancelamento'], true)) {
            $document = $event->fiscalDocument;
            if (! $document && $event->fiscal_document_id) {
                $document = FiscalDocument::query()->find($event->fiscal_document_id);
            }

            if ($document) {
                $updates['xml_content'] = $this->buildFakeSefazEventResponseXml(
                    $event,
                    $document,
                    $protocol,
                    $registeredAt,
                );
            }
        }

        $event->update($updates);
        $event = $event->fresh();

        if ($event->status === 'authorized' && in_array($event->event_type, ['cce', 'cancelamento'], true)) {
            return $this->printXmlBuilder->persistPrintableXml($event);
        }

        return $event;
    }

    private function buildFakeSefazEventResponseXml(
        FiscalDocumentEvent $event,
        FiscalDocument $document,
        string $protocol,
        string $registeredAt,
    ): string {
        $chNFe = (string) ($document->access_key ?? '');
        $tpEvento = $event->event_type === 'cancelamento' ? '110111' : '110110';
        $nSeq = (string) max(1, (int) ($event->metadata['sequence_number'] ?? 1));
        $tpAmb = $document->environment === 'production' ? '1' : '2';

        $chEscaped = htmlspecialchars($chNFe, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $protocolEscaped = htmlspecialchars($protocol, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $registeredAtEscaped = htmlspecialchars($registeredAt, ENT_XML1 | ENT_COMPAT, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<retEnvEvento versao="1.00" xmlns="http://www.portalfiscal.inf.br/nfe">'
            .'<retEvento versao="1.00">'
            .'<infEvento>'
            .'<cStat>135</cStat>'
            .'<xMotivo>Evento registrado (ambiente fake)</xMotivo>'
            .'<chNFe>'.$chEscaped.'</chNFe>'
            .'<tpEvento>'.$tpEvento.'</tpEvento>'
            .'<nSeqEvento>'.$nSeq.'</nSeqEvento>'
            .'<cOrgao>35</cOrgao>'
            .'<tpAmb>'.$tpAmb.'</tpAmb>'
            .'<dhRegEvento>'.$registeredAtEscaped.'</dhRegEvento>'
            .'<nProt>'.$protocolEscaped.'</nProt>'
            .'</infEvento>'
            .'</retEvento>'
            .'</retEnvEvento>';
    }

    private function assertAuthorized(FiscalDocument $document): void
    {
        if ($document->status !== 'authorized') {
            throw new InvalidArgumentException('Somente documentos autorizados podem ser cancelados.');
        }
    }

    private function assertNfeAuthorized(FiscalDocument $document): void
    {
        $this->assertAuthorized($document);

        if ($document->type !== FiscalDocumentType::Nfe) {
            throw new InvalidArgumentException('Carta de correção disponível apenas para NF-e.');
        }
    }
}
