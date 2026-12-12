<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Especialista de classificação fiscal: NCM do XML contra a tabela vigente.
 */
final class NcmDiagnosisSpecialist
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function review(array $rows): array
    {
        $checked = count($rows);
        $items = [];
        $unresolved = 0;
        $corrected = 0;

        foreach ($rows as $row) {
            if (($row['missing_in_catalog'] ?? false) !== true) {
                continue;
            }

            $code = (string) ($row['code'] ?? '');
            $suggested = (string) ($row['suggested_code'] ?? '');
            $replaced = $suggested !== '' && $suggested !== $code;

            if ($replaced) {
                $corrected++;
            } else {
                $unresolved++;
            }

            $items[] = [
                'title' => $replaced ? $code.' → '.$suggested : $code.' sem sucessor seguro',
                'detail' => (string) ($row['evidence'] ?? 'NCM fora da tabela vigente.'),
                'count' => (int) ($row['occurrences'] ?? 0),
            ];
        }

        $issues = $corrected + $unresolved;

        return [
            'key' => 'ncm',
            'title' => 'NCM',
            'mandate' => 'Confere cada código com a tabela vigente e só troca quando a posição oficial tem um sucessor seguro.',
            'verdict' => $this->verdict($issues, $unresolved, $corrected),
            'accepted_count' => $corrected,
            'unresolved_count' => $unresolved,
            'summary' => $this->summary($checked, $corrected, $unresolved),
            'items' => array_slice($items, 0, 8),
        ];
    }

    private function verdict(int $issues, int $unresolved, int $corrected): string
    {
        if ($issues === 0) {
            return 'clear';
        }

        return $unresolved > 0 ? 'attention' : ($corrected > 0 ? 'corrected' : 'attention');
    }

    private function summary(int $checked, int $corrected, int $unresolved): string
    {
        if ($checked === 0) {
            return 'Nenhum NCM de mercadoria encontrado nos XML.';
        }

        if ($corrected === 0 && $unresolved === 0) {
            return $checked.' código(s) conferido(s). Todos constam na tabela vigente.';
        }

        $parts = [$checked.' código(s) conferido(s).'];

        if ($corrected > 0) {
            $parts[] = $corrected.' extinto(s) com sucessor aplicado nas propostas.';
        }

        if ($unresolved > 0) {
            $parts[] = $unresolved.' extinto(s) sem troca segura — a descrição não bastou.';
        }

        return implode(' ', $parts);
    }
}
