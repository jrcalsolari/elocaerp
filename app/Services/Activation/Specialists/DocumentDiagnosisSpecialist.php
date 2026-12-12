<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Especialista de coerência do documento: CFOP, totais e datas, sem repetir o parecer de NCM.
 */
final class DocumentDiagnosisSpecialist
{
    /**
     * @param  list<array<string, mixed>>  $auditFindings
     * @return array<string, mixed>
     */
    public function review(array $auditFindings): array
    {
        /** @var array<string, array{title: string, detail: string, count: int}> $grouped */
        $grouped = [];

        foreach ($auditFindings as $finding) {
            if (($finding['phase'] ?? '') !== 'xml_intrinsic') {
                continue;
            }

            $code = (string) ($finding['code'] ?? '');

            if ($code === '' || $code === 'ncm_unknown') {
                continue;
            }

            if (! isset($grouped[$code])) {
                $grouped[$code] = [
                    'title' => (string) ($finding['title'] ?? $code),
                    'detail' => (string) ($finding['message'] ?? ''),
                    'count' => 0,
                ];
            }

            $grouped[$code]['count']++;
        }

        $items = [];

        foreach ($grouped as $group) {
            $items[] = [
                'title' => $group['title'].' ('.$group['count'].')',
                'detail' => $group['detail'],
                'count' => $group['count'],
            ];
        }

        usort($items, fn (array $a, array $b): int => ($b['count'] ?? 0) <=> ($a['count'] ?? 0));

        $count = count($grouped);

        return [
            'key' => 'document',
            'title' => 'Coerência da nota',
            'mandate' => 'Olha CFOP contra o tipo da nota, total contra a soma dos itens e data de emissão.',
            'verdict' => $count === 0 ? 'clear' : 'attention',
            'issue_count' => $count,
            'summary' => $count === 0
                ? 'CFOP, totais e datas das notas estão coerentes.'
                : $count.' tipo(s) de inconsistência no documento. NCM fica no especialista próprio.',
            'items' => array_slice($items, 0, 6),
        ];
    }
}
