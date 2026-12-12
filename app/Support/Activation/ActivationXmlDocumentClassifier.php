<?php

declare(strict_types=1);

namespace App\Support\Activation;

final class ActivationXmlDocumentClassifier
{
    public const KIND_NFE = 'nfe';

    public const KIND_NFCE = 'nfce';

    public const KIND_NFSE = 'nfse';

    public const KIND_CTE = 'cte';

    public const KIND_MDFE = 'mdfe';

    public const KIND_UNKNOWN = 'unknown';

    public const KIND_INUTILIZATION = 'inutilization';

    public const KIND_EVENT_CANCEL = 'event_cancel';

    public const KIND_EVENT_CCE = 'event_cce';

    public const KIND_EVENT_OTHER = 'event_other';

    public const KIND_DENIED = 'denied';

    /**
     * @return list<string>
     */
    public static function skippedKinds(): array
    {
        $kinds = [
            self::KIND_INUTILIZATION,
            self::KIND_EVENT_CANCEL,
            self::KIND_EVENT_CCE,
            self::KIND_EVENT_OTHER,
            self::KIND_DENIED,
        ];

        if (! config('activation.parsers.nfse', true)) {
            $kinds[] = self::KIND_NFSE;
        }

        if (! config('activation.parsers.cte', true)) {
            $kinds[] = self::KIND_CTE;
        }

        if (! config('activation.parsers.mdfe', true)) {
            $kinds[] = self::KIND_MDFE;
        }

        return $kinds;
    }

    public static function isSkippedKind(string $kind): bool
    {
        return in_array($kind, self::skippedKinds(), true);
    }

    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            self::KIND_INUTILIZATION => 'Inutilização de numeração',
            self::KIND_EVENT_CANCEL => 'Cancelamento de NF-e',
            self::KIND_EVENT_CCE => 'Carta de correção',
            self::KIND_EVENT_OTHER => 'Evento fiscal',
            self::KIND_DENIED => 'NF-e denegada',
            self::KIND_NFSE => 'NFS-e',
            self::KIND_CTE => 'CT-e',
            self::KIND_MDFE => 'MDF-e',
            self::KIND_UNKNOWN => 'XML não reconhecido',
            default => $kind,
        };
    }

    /**
     * @return array{kind: string, message: string|null}
     */
    public static function classify(string $xmlContent): array
    {
        $snippet = substr($xmlContent, 0, 12000);

        if (preg_match('/<(?:[\w:]+:)?ProcInutNFe\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?inutNFe\b/i', $snippet) === 1) {
            return [
                'kind' => self::KIND_INUTILIZATION,
                'message' => 'Evento de inutilização de numeração — não gera cadastro histórico na implantação.',
            ];
        }

        $eventKind = self::classifyFiscalEvent($snippet);

        if ($eventKind !== null) {
            return $eventKind;
        }

        if (preg_match('/<(?:[\w:]+:)?NFSe\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?CompNfse\b/i', $snippet) === 1) {
            return [
                'kind' => self::KIND_NFSE,
                'message' => config('activation.parsers.nfse', true)
                    ? null
                    : 'NFS-e reconhecida; processamento deste tipo ainda não está habilitado neste ambiente.',
            ];
        }

        if (preg_match('/<(?:[\w:]+:)?cteProc\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?CTe\b/i', $snippet) === 1) {
            return [
                'kind' => self::KIND_CTE,
                'message' => config('activation.parsers.cte', true)
                    ? null
                    : 'CT-e reconhecido; processamento deste tipo ainda não está habilitado neste ambiente.',
            ];
        }

        if (preg_match('/<(?:[\w:]+:)?mdfeProc\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?MDFe\b/i', $snippet) === 1) {
            return [
                'kind' => self::KIND_MDFE,
                'message' => 'MDF-e reconhecido. V1 registra o arquivo para métricas; cadastro completo em onda futura.',
            ];
        }

        if (preg_match('/<(?:[\w:]+:)?nfeProc\b/i', $snippet) !== 1
            && preg_match('/<(?:[\w:]+:)?NFe\b/i', $snippet) !== 1) {
            return [
                'kind' => self::KIND_UNKNOWN,
                'message' => 'XML não reconhecido como NF-e/NFC-e suportada.',
            ];
        }

        if (self::looksDenied($snippet)) {
            return [
                'kind' => self::KIND_DENIED,
                'message' => 'NF-e denegada — numeração consumida sem documento autorizado; arquivo ignorado na implantação.',
            ];
        }

        $model = null;

        if (preg_match('/<mod>(\d{2})<\/mod>/', $snippet, $matches) === 1) {
            $model = $matches[1];
        }

        if ($model === '65') {
            return ['kind' => self::KIND_NFCE, 'message' => null];
        }

        return ['kind' => self::KIND_NFE, 'message' => null];
    }

    /**
     * @return array{kind: string, message: string|null}|null
     */
    private static function classifyFiscalEvent(string $snippet): ?array
    {
        $isEventEnvelope = preg_match('/<(?:[\w:]+:)?procEventoNFe\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?procCancNFe\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?cancNFe\b/i', $snippet) === 1
            || (preg_match('/<(?:[\w:]+:)?retEvento\b/i', $snippet) === 1
                && preg_match('/<(?:[\w:]+:)?nfeProc\b/i', $snippet) !== 1);

        if (! $isEventEnvelope) {
            return null;
        }

        $tpEvento = null;

        if (preg_match('/<tpEvento>(\d+)<\/tpEvento>/', $snippet, $matches) === 1) {
            $tpEvento = $matches[1];
        }

        if ($tpEvento === '110111' || preg_match('/<(?:[\w:]+:)?procCancNFe\b/i', $snippet) === 1) {
            return [
                'kind' => self::KIND_EVENT_CANCEL,
                'message' => 'Evento de cancelamento de NF-e — não gera cadastro histórico na implantação.',
            ];
        }

        if ($tpEvento === '110110') {
            return [
                'kind' => self::KIND_EVENT_CCE,
                'message' => 'Carta de correção (CC-e) — não gera cadastro histórico na implantação.',
            ];
        }

        $suffix = $tpEvento !== null ? " (tpEvento {$tpEvento})" : '';

        return [
            'kind' => self::KIND_EVENT_OTHER,
            'message' => "Evento fiscal{$suffix} — não gera cadastro histórico na implantação.",
        ];
    }

    private static function looksDenied(string $snippet): bool
    {
        if (preg_match('/<xMotivo>[^<]*[Dd]enegad[^<]*<\/xMotivo>/', $snippet) === 1) {
            return true;
        }

        return preg_match('/<protNFe[\s\S]{0,8000}?<cStat>110<\/cStat>/', $snippet) === 1;
    }
}
