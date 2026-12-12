<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Especialista de situação tributária: CST e CSOSN contra as tabelas do sistema.
 */
final class CstDiagnosisSpecialist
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

            $fixed = ! str_contains($message, 'não existe');

            if ($fixed) {
                $corrected++;
            } else {
                $unresolved++;
            }

            $items[] = [
                'title' => $fixed ? 'Código reescrito antes do grupo' : 'Código fora da tabela',
                'detail' => $message,
                'count' => null,
            ];
        }

        $issues = $corrected + $unresolved;

        return [
            'key' => 'cst',
            'title' => 'CST e CSOSN',
            'mandate' => 'Não copia CST de regime normal para o Simples e descarta código que não existe na tabela oficial.',
            'verdict' => $issues === 0 ? 'clear' : ($unresolved > 0 ? 'attention' : 'corrected'),
            'issue_count' => $issues,
            'unresolved_count' => $unresolved,
            'summary' => $issues === 0
                ? 'Nenhum CST ou CSOSN do XML contraria a tabela oficial.'
                : $corrected.' ajuste(s) aplicado(s) no grupo e '.$unresolved.' código(s) descartado(s) por não existirem.',
            'items' => array_slice($items, 0, 8),
        ];
    }

    private function owns(string $message): bool
    {
        if (str_contains($message, 'alíquota') || str_contains($message, 'Alíquota') || str_contains($message, 'calendário')) {
            return false;
        }

        if (str_contains($message, 'IBS/CBS') || str_contains($message, 'cClassTrib')) {
            return false;
        }

        return str_contains($message, 'CST') || str_contains($message, 'CSOSN') || str_contains($message, 'CRT');
    }
}
