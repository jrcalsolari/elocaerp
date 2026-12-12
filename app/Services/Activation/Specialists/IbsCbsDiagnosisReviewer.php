<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Revisor de IBS/CBS. Só confirma calendário aplicado e recusa par
 * inexistente apresentado como correção.
 */
final class IbsCbsDiagnosisReviewer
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

            if (! str_contains($message, 'IBS/CBS') && ! str_contains($message, 'calendário')) {
                continue;
            }

            $notes[] = $message;

            if (str_contains($message, 'não existe')) {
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
            'title' => 'Revisor de IBS/CBS',
            'agrees' => $agrees,
            'summary' => $agrees
                ? 'Releu classificação e calendário. O parecer de IBS/CBS confere.'
                : 'O parecer de IBS/CBS não confere com a releitura do catálogo ou do calendário.',
        ];
    }
}
