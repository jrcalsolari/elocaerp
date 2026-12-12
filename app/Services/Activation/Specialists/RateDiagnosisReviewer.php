<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Revisor de alíquota. Confere se o parecer não inventou percentual
 * e se nota de IBS/CBS não foi parar neste especialista.
 */
final class RateDiagnosisReviewer
{
    /**
     * @param  list<array<string, mixed>>  $taxFindings
     * @param  array<string, mixed>  $analysis
     * @return array{title: string, agrees: bool, summary: string}
     */
    public function check(array $taxFindings, array $analysis): array
    {
        $notes = [];
        $unresolved = 0;

        foreach ($taxFindings as $finding) {
            if (($finding['code'] ?? '') !== 'tax_statute_review') {
                continue;
            }

            $message = (string) ($finding['message'] ?? '');

            if (! $this->owns($message)) {
                continue;
            }

            $notes[] = $message;

            if (str_contains($message, 'não foi inventada')) {
                $unresolved++;
            }
        }

        $verdict = (string) ($analysis['verdict'] ?? '');
        $agrees = (int) ($analysis['issue_count'] ?? -1) === count($notes)
            && (int) ($analysis['unresolved_count'] ?? -1) === $unresolved;

        if ($unresolved > 0 && $verdict === 'corrected') {
            $agrees = false;
        }

        if ($notes !== [] && $verdict === 'clear') {
            $agrees = false;
        }

        if ($notes === [] && $verdict !== 'clear') {
            $agrees = false;
        }

        return [
            'title' => 'Revisor de alíquotas',
            'agrees' => $agrees,
            'summary' => $agrees
                ? 'Releu PIS e COFINS. Nenhuma alíquota foi inventada e o parecer cobre as mesmas notas.'
                : 'O parecer de alíquota não fecha: ou trata percentual ausente como corrigido, ou mistura IBS/CBS.',
        ];
    }

    private function owns(string $message): bool
    {
        if (str_contains($message, 'IBS') || str_contains($message, 'CBS') || str_contains($message, 'calendário')) {
            return false;
        }

        return str_contains($message, 'alíquota') || str_contains($message, 'Alíquota');
    }
}
