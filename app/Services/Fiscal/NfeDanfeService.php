<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\FiscalDocument;
use App\Support\Http\LambdaPayload;
use InvalidArgumentException;
use NFePHP\DA\NFe\Danfce;
use Symfony\Component\HttpFoundation\Response;

class NfeDanfeService
{
    public function __construct(
        private readonly LambdaPayload $payload,
    ) {}

    public function supports(FiscalDocument $document): bool
    {
        if (blank($document->xml_content)) {
            return false;
        }

        return in_array($document->type, [
            FiscalDocumentType::Nfe,
            FiscalDocumentType::Nfce,
            FiscalDocumentType::NfPurchase,
        ], true);
    }

    public function render(FiscalDocument $document): string
    {
        if (! $this->supports($document)) {
            throw new InvalidArgumentException('Documento fiscal não possui XML para geração de DANFE.');
        }

        $xml = $this->xmlForDelivery($document);

        if ($document->type === FiscalDocumentType::Nfce) {
            $danfce = new Danfce($xml);
            $danfce->debugMode(false);
            $danfce->creditsIntegratorFooter((string) config('app.name', 'Gestão Hub'), false);

            return $danfce->render();
        }

        return $this->renderXml($xml);
    }

    /**
     * XML entregue ao usuário. Se a NF-e está autorizada e o arquivo gravado
     * ainda não tem o protocolo, anexa o protNFe com os dados já persistidos.
     */
    public function xmlForDelivery(FiscalDocument $document): string
    {
        $xml = (string) $document->xml_content;

        if ($xml === '' || $document->status !== 'authorized') {
            return $xml;
        }

        if (str_contains($xml, '<nfeProc') || str_contains($xml, '<protNFe')) {
            return $xml;
        }

        if (blank($document->protocol) || blank($document->access_key)) {
            return $xml;
        }

        $nfe = preg_replace('/^\s*<\?xml[^>]*\?>\s*/', '', $xml) ?? $xml;
        $tpAmb = str_contains($nfe, '<tpAmb>1</tpAmb>') ? '1' : '2';
        $receivedAt = $document->authorized_at?->format('Y-m-d\TH:i:sP') ?? now()->format('Y-m-d\TH:i:sP');
        $reason = htmlspecialchars((string) ($document->status_message ?: 'Autorizado o uso da NF-e'), ENT_XML1);
        $protocol = htmlspecialchars((string) $document->protocol, ENT_XML1);
        $statusCode = preg_replace('/\D/', '', (string) ($document->status_code ?: '100')) ?: '100';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<nfeProc versao="4.00" xmlns="http://www.portalfiscal.inf.br/nfe">'
            .$nfe
            .'<protNFe versao="4.00"><infProt>'
            .'<tpAmb>'.$tpAmb.'</tpAmb>'
            .'<verAplic>'.e(config('fiscal.ver_aplic', 'GestaoHub/1.0')).'</verAplic>'
            .'<chNFe>'.$document->access_key.'</chNFe>'
            .'<dhRecbto>'.$receivedAt.'</dhRecbto>'
            .'<nProt>'.$protocol.'</nProt>'
            .'<cStat>'.$statusCode.'</cStat>'
            .'<xMotivo>'.$reason.'</xMotivo>'
            .'</infProt></protNFe></nfeProc>';
    }

    public function renderXml(string $xml): string
    {
        if (blank($xml)) {
            throw new InvalidArgumentException('XML da NF-e vazio.');
        }

        $danfe = new GestaoHubDanfe($xml);
        $danfe->debugMode(false);

        return $danfe->render();
    }

    /**
     * PDF na tela. Acima do limite de resposta do Lambda vai pelo bucket
     * temporário e o navegador abre a URL assinada, também em linha.
     */
    public function inlinePdf(string $pdf, string $filename): Response
    {
        return $this->payload->fromContents($pdf, $this->safeFilename($filename), 'application/pdf', inline: true);
    }

    public function toResponse(FiscalDocument $document, bool $download = false): Response
    {
        $pdf = $this->render($document);
        $prefix = $document->type === FiscalDocumentType::Nfce ? 'danfce' : 'danfe';
        $filename = sprintf(
            '%s-%s.pdf',
            $prefix,
            $document->access_key ?: ($document->number ?: $document->id),
        );

        return $this->payload->fromContents($pdf, $filename, 'application/pdf', inline: ! $download);
    }

    /**
     * QA2-COM-077: download do XML gravado (NF-e, NFC-e e NF de compra), com o protocolo quando autorizado.
     */
    public function xmlResponse(FiscalDocument $document): Response
    {
        if (! $this->supports($document)) {
            throw new InvalidArgumentException('Este documento fiscal não possui XML para baixar.');
        }

        $prefix = match ($document->type) {
            FiscalDocumentType::Nfce => 'nfce',
            FiscalDocumentType::NfPurchase => 'nf-compra',
            default => 'nfe',
        };
        $filename = sprintf('%s-%s.xml', $prefix, $document->access_key ?: ($document->number ?: $document->id));

        return $this->payload->fromContents(
            $this->xmlForDelivery($document),
            $this->safeFilename($filename),
            'application/xml; charset=UTF-8',
        );
    }

    private function safeFilename(string $filename): string
    {
        return str_replace(['"', "\r", "\n"], '', $filename);
    }
}
