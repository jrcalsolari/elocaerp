<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Revisor de CST/CSOSN. Reclassifica as notas sozinho e recusa parecer
 * que trate código inexistente como correção já aplicada.
 */
final class CstDiagnosisReviewer
{
    /**
     * @param  list<array<string, mixed>>  $taxFindings
     * @param  array<string, mixed>  $analysis
     * @return array{title: string, agrees: bool, summary: string}
     */
    public function check(array $taxFindings, array $analysis): array
    {
        $notes = $this->notes($taxFindings);
        $unresolved = 0;

        foreach ($notes as $note) {
            if (str_contains($note, 'não existe')) {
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
            'title' => 'Revisor de CST',
            'agrees' => $agrees,
            'summary' => $agrees
                ? 'Releu as notas de CST e CSOSN. A contagem e o que foi corrigido batem com o parecer.'
                : 'O parecer de CST não bate com a releitura: código inexistente ou nota de outro tributo entrou neste especialista.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $taxFindings
     * @return list<string>
     */
    private function notes(array $taxFindings): array
    {
        $notes = [];

        foreach ($taxFindings as $finding) {
            if (($finding['code'] ?? '') !== 'tax_statute_review') {
                continue;
            }

            $message = (string) ($finding['message'] ?? '');

            if ($this->owns($message)) {
                $notes[] = $message;
            }
        }

        return $notes;
    }

    private function owns(string $message): bool
    {
        if (str_contains($message, 'alíquota') || str_contains($message, 'Alíquota') || str_contains($message, 'calendário')) {
            return false;
        }

        if (str_contains($message, 'IBS') || str_contains($message, 'CBS')) {
            return false;
        }

        return str_contains($message, 'CST') || str_contains($message, 'CSOSN') || str_contains($message, 'CRT');
    }
}
