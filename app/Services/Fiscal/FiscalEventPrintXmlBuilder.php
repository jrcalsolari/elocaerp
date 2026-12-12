<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocumentEvent;
use DOMDocument;
use Illuminate\Support\Facades\Log;

class FiscalEventPrintXmlBuilder
{
    private const NS = 'http://www.portalfiscal.inf.br/nfe';

    private const CCE_X_COND_USO = 'A Carta de Correcao e disciplinada pelo paragrafo '
        .'1o-A do art. 7o do Convenio S/N, de 15 de dezembro de 1970 '
        .'e pode ser utilizada para regularizacao de erro ocorrido '
        .'na emissao de documento fiscal, desde que o erro nao esteja '
        .'relacionado com: I - as variaveis que determinam o valor '
        .'do imposto tais como: base de calculo, aliquota, '
        .'diferenca de preco, quantidade, valor da operacao ou da '
        .'prestacao; II - a correcao de dados cadastrais que implique '
        .'mudanca do remetente ou do destinatario; III - a data de '
        .'emissao ou de saida.';

    public function canBuild(FiscalDocumentEvent $event): bool
    {
        if ($event->status !== 'authorized' || blank($event->xml_content)) {
            return false;
        }

        return $this->resolve($event) !== null;
    }

    public function resolve(FiscalDocumentEvent $event): ?string
    {
        $raw = (string) $event->xml_content;

        if (str_contains($raw, 'procEventoNFe')) {
            if (preg_match('/<procEventoNFe[\s\S]*<\/procEventoNFe>/', $raw, $matches)) {
                return $matches[0];
            }

            return $raw;
        }

        return $this->buildProcFromSefazResponse($event, $raw);
    }

    public function persistPrintableXml(FiscalDocumentEvent $event): FiscalDocumentEvent
    {
        $proc = $this->resolve($event);

        if ($proc === null || str_contains((string) $event->xml_content, 'procEventoNFe')) {
            return $event;
        }

        $metadata = $event->metadata ?? [];
        if (! isset($metadata['sefaz_response_xml'])) {
            $metadata['sefaz_response_xml'] = (string) $event->xml_content;
        }

        $event->update([
            'xml_content' => $proc,
            'metadata' => $metadata,
        ]);

        return $event->fresh();
    }

    private function buildProcFromSefazResponse(FiscalDocumentEvent $event, string $raw): ?string
    {
        return match ($event->event_type) {
            'cce' => $this->buildCceProcFromSefazResponse($event, $raw),
            'cancelamento' => $this->buildCancellationProcFromSefazResponse($event, $raw),
            default => null,
        };
    }

    private function buildCceProcFromSefazResponse(FiscalDocumentEvent $event, string $raw): ?string
    {
        $correction = trim((string) ($event->metadata['correction'] ?? ''));
        if ($correction === '') {
            return null;
        }

        $context = $this->parseRetEventoContext($event, $raw, '110110', '1');
        if ($context === null) {
            return null;
        }

        $xCorrecao = htmlspecialchars($correction, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $xCondUso = htmlspecialchars(self::CCE_X_COND_USO, ENT_XML1 | ENT_COMPAT, 'UTF-8');

        $detEvento = '<descEvento>Carta de Correcao</descEvento>'
            .'<xCorrecao>'.$xCorrecao.'</xCorrecao>'
            .'<xCondUso>'.$xCondUso.'</xCondUso>';

        return $this->assembleProcEvento($context, $detEvento, $event);
    }

    private function buildCancellationProcFromSefazResponse(FiscalDocumentEvent $event, string $raw): ?string
    {
        $reason = trim((string) ($event->metadata['reason'] ?? ''));
        if ($reason === '') {
            return null;
        }

        $context = $this->parseRetEventoContext($event, $raw, '110111', '1');
        if ($context === null) {
            return null;
        }

        $document = $event->fiscalDocument;
        $nProt = trim((string) ($event->metadata['nfe_protocol'] ?? $document?->protocol ?? ''));
        if ($nProt === '') {
            return null;
        }

        $xJust = htmlspecialchars($reason, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $nProtXml = htmlspecialchars($nProt, ENT_XML1 | ENT_COMPAT, 'UTF-8');

        $detEvento = '<descEvento>Cancelamento</descEvento>'
            .'<nProt>'.$nProtXml.'</nProt>'
            .'<xJust>'.$xJust.'</xJust>';

        return $this->assembleProcEvento($context, $detEvento, $event);
    }

    /**
     * @return array{
     *     chNFe: string,
     *     tpEvento: string,
     *     nSeqEvento: string,
     *     cOrgao: string,
     *     tpAmb: string,
     *     dhEvento: string,
     *     cnpj: string,
     *     retEventoXml: string,
     * }|null
     */
    private function parseRetEventoContext(
        FiscalDocumentEvent $event,
        string $raw,
        string $defaultTpEvento,
        string $defaultSeq,
    ): ?array {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;

        if (@$dom->loadXML($raw) === false) {
            return null;
        }

        $retEventoNode = $dom->getElementsByTagName('retEvento')->item(0);
        if ($retEventoNode === null) {
            return null;
        }

        $retInf = $this->firstChildElement($retEventoNode, 'infEvento');
        if ($retInf === null) {
            return null;
        }

        $chNFe = $this->elementText($retInf, 'chNFe');
        $tpEvento = $this->elementText($retInf, 'tpEvento') ?: $defaultTpEvento;
        $nSeqEvento = $this->elementText($retInf, 'nSeqEvento')
            ?: (string) ($event->metadata['sequence_number'] ?? $defaultSeq);
        $cOrgao = $this->elementText($retInf, 'cOrgao') ?: '35';
        $tpAmb = $this->elementText($retInf, 'tpAmb') ?: '2';
        $dhEvento = $this->elementText($retInf, 'dhRegEvento')
            ?: (string) ($event->metadata['sefaz_registered_at'] ?? now()->format('Y-m-d\TH:i:sP'));

        $document = $event->fiscalDocument;
        $branch = $document?->branch;
        $cnpj = preg_replace('/\D/', '', (string) ($branch?->document_digits ?? ''));
        if ($cnpj === '' && strlen($chNFe) >= 20) {
            $cnpj = substr($chNFe, 6, 14);
        }

        if ($chNFe === '' || $cnpj === '') {
            return null;
        }

        $retEventoXml = $dom->saveXML($retEventoNode);
        if ($retEventoXml === false) {
            return null;
        }

        return [
            'chNFe' => $chNFe,
            'tpEvento' => $tpEvento,
            'nSeqEvento' => $nSeqEvento,
            'cOrgao' => $cOrgao,
            'tpAmb' => $tpAmb,
            'dhEvento' => $dhEvento,
            'cnpj' => $cnpj,
            'retEventoXml' => $retEventoXml,
        ];
    }

    /**
     * @param  array{
     *     chNFe: string,
     *     tpEvento: string,
     *     nSeqEvento: string,
     *     cOrgao: string,
     *     tpAmb: string,
     *     dhEvento: string,
     *     cnpj: string,
     *     retEventoXml: string,
     * }  $context
     */
    private function assembleProcEvento(array $context, string $detEventoInner, FiscalDocumentEvent $event): ?string
    {
        $seqPadded = str_pad((string) ((int) $context['nSeqEvento']), 2, '0', STR_PAD_LEFT);
        $eventId = 'ID'.$context['tpEvento'].$context['chNFe'].$seqPadded;

        $eventoXml = '<evento xmlns="'.self::NS.'" versao="1.00">'
            .'<infEvento Id="'.$eventId.'">'
            .'<cOrgao>'.$context['cOrgao'].'</cOrgao>'
            .'<tpAmb>'.$context['tpAmb'].'</tpAmb>'
            .'<CNPJ>'.$context['cnpj'].'</CNPJ>'
            .'<chNFe>'.$context['chNFe'].'</chNFe>'
            .'<dhEvento>'.$context['dhEvento'].'</dhEvento>'
            .'<tpEvento>'.$context['tpEvento'].'</tpEvento>'
            .'<nSeqEvento>'.$context['nSeqEvento'].'</nSeqEvento>'
            .'<verEvento>1.00</verEvento>'
            .'<detEvento versao="1.00">'
            .$detEventoInner
            .'</detEvento>'
            .'</infEvento>'
            .'</evento>';

        $proc = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<procEventoNFe versao="1.00" xmlns="'.self::NS.'">'
            .$eventoXml
            .$context['retEventoXml']
            .'</procEventoNFe>';

        try {
            $check = new DOMDocument('1.0', 'UTF-8');
            if (@$check->loadXML($proc) === false) {
                return null;
            }
        } catch (\Throwable $exception) {
            Log::warning('Falha ao montar procEventoNFe para impressão.', [
                'event_id' => $event->id,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        return $proc;
    }

    private function firstChildElement(\DOMNode $parent, string $localName): ?\DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $localName) {
                return $child;
            }
        }

        return null;
    }

    private function elementText(\DOMElement $parent, string $localName): string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $localName) {
                return trim($child->textContent ?? '');
            }
        }

        return '';
    }
}
