<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocumentEvent;
use NFePHP\NFe\Common\Standardize;

class FiscalEventResponseParser
{
    public function __construct(
        private readonly FiscalEventPrintXmlBuilder $printXmlBuilder,
    ) {}

    /** @var list<string> */
    private const AUTHORIZED_STATS = ['135', '136', '155'];

    /**
     * @return array{cStat: string, xMotivo: string, protocol: string, authorized: bool, registered_at: ?string}
     */
    public function parse(string $response): array
    {
        $xml = $this->normalizeXml($response);

        if ($xml === '') {
            return [
                'cStat' => '',
                'xMotivo' => '',
                'protocol' => '',
                'authorized' => false,
                'registered_at' => null,
            ];
        }

        $std = new Standardize($xml);
        $ret = $std->toStd();

        $infEvento = $this->resolveInfEvento($ret);

        $cStat = (string) ($infEvento?->cStat ?? $ret->cStat ?? '');
        $xMotivo = (string) ($infEvento?->xMotivo ?? $ret->xMotivo ?? '');
        $protocol = (string) ($infEvento?->nProt ?? $ret->nProt ?? '');
        $registeredAt = isset($infEvento?->dhRegEvento) ? (string) $infEvento->dhRegEvento : null;

        return [
            'cStat' => $cStat,
            'xMotivo' => $xMotivo,
            'protocol' => $protocol,
            'authorized' => in_array($cStat, self::AUTHORIZED_STATS, true),
            'registered_at' => $registeredAt,
        ];
    }

    /**
     * Corrige eventos gravados com status/motivo do lote (cStat 128) em vez do evento.
     */
    public function repairFromStoredXml(FiscalDocumentEvent $event): FiscalDocumentEvent
    {
        if (blank($event->xml_content)) {
            return $event;
        }

        $parsed = $this->parse((string) $event->xml_content);

        if ($parsed['cStat'] === '') {
            return $event;
        }

        $storedEventStat = (string) ($event->metadata['cStat'] ?? '');
        $needsRepair = $event->status === 'rejected' && $parsed['authorized'];
        $needsRepair = $needsRepair || ($storedEventStat === '128' && $parsed['cStat'] !== '128');
        $needsRepair = $needsRepair || ($parsed['xMotivo'] !== '' && ($event->metadata['xMotivo'] ?? '') !== $parsed['xMotivo']);

        if (! $needsRepair && $event->status === ($parsed['authorized'] ? 'authorized' : 'rejected')) {
            if ($event->status === 'authorized') {
                return $this->printXmlBuilder->persistPrintableXml($event);
            }

            return $event;
        }

        $metadata = array_merge($event->metadata ?? [], [
            'cStat' => $parsed['cStat'],
            'xMotivo' => $parsed['xMotivo'],
        ]);

        if ($parsed['registered_at']) {
            $metadata['sefaz_registered_at'] = $parsed['registered_at'];
        }

        $event->update([
            'status' => $parsed['authorized'] ? 'authorized' : 'rejected',
            'protocol' => $parsed['protocol'] !== '' ? $parsed['protocol'] : $event->protocol,
            'metadata' => $metadata,
        ]);

        $event = $event->fresh();

        if ($event->status === 'authorized') {
            return $this->printXmlBuilder->persistPrintableXml($event);
        }

        return $event;
    }

    private function normalizeXml(string $response): string
    {
        $response = trim($response);

        if ($response === '') {
            return '';
        }

        if (str_contains($response, '<retEnvEvento')) {
            if (preg_match('/<retEnvEvento[\s\S]*<\/retEnvEvento>/', $response, $matches)) {
                return $matches[0];
            }
        }

        if (str_contains($response, '<procEventoNFe')) {
            if (preg_match('/<procEventoNFe[\s\S]*<\/procEventoNFe>/', $response, $matches)) {
                return $matches[0];
            }
        }

        if (str_contains($response, '<retEvento')) {
            if (preg_match('/<retEvento[\s\S]*<\/retEvento>/', $response, $matches)) {
                return $matches[0];
            }
        }

        return $response;
    }

    private function resolveInfEvento(object $ret): ?object
    {
        if (isset($ret->retEvento)) {
            $retEvento = is_array($ret->retEvento) ? ($ret->retEvento[0] ?? null) : $ret->retEvento;
            if ($retEvento && isset($retEvento->infEvento)) {
                return $retEvento->infEvento;
            }
        }

        if (isset($ret->infEvento)) {
            return is_array($ret->infEvento) ? ($ret->infEvento[0] ?? null) : $ret->infEvento;
        }

        if (isset($ret->retEvento->infEvento)) {
            return $ret->retEvento->infEvento;
        }

        return null;
    }
}
