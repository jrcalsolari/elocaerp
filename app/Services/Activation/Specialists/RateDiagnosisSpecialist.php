<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Especialista de alíquota de PIS, COFINS e dos casos em que a tabela zera o percentual.
 */
final class RateDiagnosisSpecialist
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

            if (! $this->owns($message)) {
                continue;
            }

            $invented = str_contains($message, 'não foi inventada');

            if ($invented) {
                $unresolved++;
            } else {
                $corrected++;
            }

            $items[] = [
                'title' => $invented ? 'Alíquota ausente — não inventada' : 'Alíquota ajustada pela tabela',
                'detail' => $message,
                'count' => null,
            ];
        }

        $issues = $corrected + $unresolved;

        return [
            'key' => 'rates',
            'title' => 'Alíquotas',
            'mandate' => 'Zera PIS/COFINS quando o CST é isento ou sem incidência. Não inventa 0,65% nem 1,65%.',
            'verdict' => $issues === 0 ? 'clear' : ($unresolved > 0 ? 'attention' : 'corrected'),
            'issue_count' => $issues,
            'unresolved_count' => $unresolved,
            'summary' => $issues === 0
                ? 'Nenhuma alíquota de PIS ou COFINS contradiz o CST informado no XML.'
                : $corrected.' alíquota(s) corrigida(s) e '.$unresolved.' caso(s) em que o XML não trouxe percentual.',
            'items' => array_slice($items, 0, 8),
        ];
    }

    private function owns(string $message): bool
    {
        if (str_contains($message, 'IBS/CBS') || str_contains($message, 'calendário')) {
            return false;
        }

        return str_contains($message, 'alíquota') || str_contains($message, 'Alíquota');
    }
}
