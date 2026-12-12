<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Revisor da consistência do lote. Conta de novo só divergência real de perfil.
 */
final class TaxConsistencyDiagnosisReviewer
{
    /**
     * @param  list<array<string, mixed>>  $taxFindings
     * @param  array<string, mixed>  $analysis
     * @return array{title: string, agrees: bool, summary: string}
     */
    public function check(array $taxFindings, array $analysis): array
    {
        $conflicts = 0;

        foreach ($taxFindings as $finding) {
            if (($finding['code'] ?? '') === 'intra_batch_tax_variance') {
                $conflicts++;
            }
        }

        $verdict = (string) ($analysis['verdict'] ?? '');
        $expected = $conflicts === 0 ? 'clear' : 'attention';
        $agrees = (int) ($analysis['issue_count'] ?? -1) === $conflicts && $verdict === $expected;

        return [
            'title' => 'Revisor de consistência',
            'agrees' => $agrees,
            'summary' => $agrees
                ? 'Recontou os perfis incompatíveis. O número fecha com o parecer.'
                : 'A contagem de perfis divergentes não fecha com o parecer.',
        ];
    }
}
