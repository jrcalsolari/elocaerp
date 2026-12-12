<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Revisor da coerência da nota. Garante que NCM desconhecido não volte
 * para este parecer e que a contagem de tipos feche.
 */
final class DocumentDiagnosisReviewer
{
    /**
     * @param  list<array<string, mixed>>  $auditFindings
     * @param  array<string, mixed>  $analysis
     * @return array{title: string, agrees: bool, summary: string}
     */
    public function check(array $auditFindings, array $analysis): array
    {
        $codes = [];

        foreach ($auditFindings as $finding) {
            if (($finding['phase'] ?? '') !== 'xml_intrinsic') {
                continue;
            }

            $code = (string) ($finding['code'] ?? '');

            if ($code === '' || $code === 'ncm_unknown') {
                continue;
            }

            $codes[$code] = true;
        }

        $leakedNcm = false;

        foreach ($analysis['items'] ?? [] as $item) {
            if (str_contains((string) ($item['title'] ?? ''), 'NCM não encontrado')) {
                $leakedNcm = true;
            }
        }

        $expected = count($codes) === 0 ? 'clear' : 'attention';
        $verdict = (string) ($analysis['verdict'] ?? '');
        $agrees = ! $leakedNcm
            && (int) ($analysis['issue_count'] ?? -1) === count($codes)
            && $verdict === $expected;

        return [
            'title' => 'Revisor da nota',
            'agrees' => $agrees,
            'summary' => $agrees
                ? 'Releu CFOP, totais e datas. O parecer não mistura classificação de NCM.'
                : 'O parecer da nota não fecha: contagem diferente ou NCM misturado neste especialista.',
        ];
    }
}
