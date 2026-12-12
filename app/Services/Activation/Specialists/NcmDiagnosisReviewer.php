<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Revisor de NCM. Não usa o parecer do especialista: só aceita sucessor
 * quando a evidência cita esse código de 8 dígitos, diferente do emitido.
 */
final class NcmDiagnosisReviewer
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function gate(array $rows): array
    {
        foreach ($rows as $index => $row) {
            if (($row['suggested_code'] ?? '') === '' || $this->suggestionStands($row)) {
                continue;
            }

            unset($rows[$index]['suggested_code']);
            $rows[$index]['reviewer_withheld'] = true;
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $analysis
     * @return array{title: string, agrees: bool, summary: string}
     */
    public function check(array $rows, array $analysis): array
    {
        $accepted = 0;
        $open = 0;

        foreach ($rows as $row) {
            if (($row['missing_in_catalog'] ?? false) !== true) {
                continue;
            }

            if ($this->suggestionStands($row)) {
                $accepted++;
            } else {
                $open++;
            }
        }

        $agrees = (int) ($analysis['accepted_count'] ?? -1) === $accepted
            && (int) ($analysis['unresolved_count'] ?? -1) === $open;
        $verdict = (string) ($analysis['verdict'] ?? '');

        if ($open > 0 && $verdict === 'corrected') {
            $agrees = false;
        }

        if (($accepted + $open) > 0 && $verdict === 'clear') {
            $agrees = false;
        }

        return [
            'title' => 'Revisor de NCM',
            'agrees' => $agrees,
            'summary' => $agrees
                ? 'Releu os códigos fora da tabela. O sucessor citado na evidência confere com o parecer.'
                : 'O parecer não fecha com a releitura: sucessor sem evidência do código, ou código vigente tratado como erro.',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function suggestionStands(array $row): bool
    {
        $code = (string) ($row['code'] ?? '');
        $suggested = (string) ($row['suggested_code'] ?? '');
        $evidence = (string) ($row['evidence'] ?? '');

        if (preg_match('/^\d{8}$/', $code) !== 1 || preg_match('/^\d{8}$/', $suggested) !== 1) {
            return false;
        }

        if ($suggested === $code) {
            return false;
        }

        return str_contains($evidence, $suggested);
    }
}
