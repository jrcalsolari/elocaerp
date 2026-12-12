<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Especialista da reforma: par CST + cClassTrib e calendário de IBS/CBS.
 */
final class IbsCbsDiagnosisSpecialist
{
    /**
     * @param  list<array<string, mixed>>  $taxFindings
     * @return array<string, mixed>
     */
    public function review(array $taxFindings): array
    {
        $items = [];
        $unresolved = 0;
        $corrected = 0;

        foreach ($taxFindings as $finding) {
            if (($finding['code'] ?? '') !== 'tax_statute_review') {
                continue;
            }

            $message = (string) ($finding['message'] ?? '');

            if (! str_contains($message, 'IBS/CBS') && ! str_contains($message, 'calendário')) {
                continue;
            }

            $invalid = str_contains($message, 'não existe');

            if ($invalid) {
                $unresolved++;
            } else {
                $corrected++;
            }

            $items[] = [
                'title' => $invalid ? 'Classificação fora do catálogo' : 'Alíquota alinhada ao calendário',
                'detail' => $message,
                'count' => null,
            ];
        }

        $issues = $corrected + $unresolved;

        return [
            'key' => 'ibs_cbs',
            'title' => 'IBS e CBS',
            'mandate' => 'Só propõe o par CST + classificação tributária que existe no catálogo e usa o calendário do ano da nota.',
            'verdict' => $issues === 0 ? 'clear' : ($unresolved > 0 ? 'attention' : 'corrected'),
            'issue_count' => $issues,
            'unresolved_count' => $unresolved,
            'summary' => $issues === 0
                ? 'IBS/CBS do XML está no catálogo oficial, ou as notas não trouxeram a reforma.'
                : $corrected.' calendário(s) aplicado(s) e '.$unresolved.' par(es) descartado(s).',
            'items' => array_slice($items, 0, 8),
        ];
    }
}
