<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Especialista de consistência: o mesmo item não pode ter dois perfis tributários incompatíveis.
 */
final class TaxConsistencyDiagnosisSpecialist
{
    /**
     * @param  list<array<string, mixed>>  $taxFindings
     * @return array<string, mixed>
     */
    public function review(array $taxFindings): array
    {
        $items = [];

        foreach ($taxFindings as $finding) {
            if (($finding['code'] ?? '') !== 'intra_batch_tax_variance') {
                continue;
            }

            $items[] = [
                'title' => (string) ($finding['title'] ?? 'Perfil divergente'),
                'detail' => (string) ($finding['message'] ?? ''),
                'count' => null,
            ];
        }

        $count = count($items);

        return [
            'key' => 'consistency',
            'title' => 'Consistência do lote',
            'mandate' => 'Separa grupo quando o mesmo produto, CFOP e NCM mudam de tributo ou repetem duas alíquotas de ICMS na mesma UF.',
            'verdict' => $count === 0 ? 'clear' : 'attention',
            'issue_count' => $count,
            'summary' => $count === 0
                ? 'Nenhum item repete perfil tributário incompatível dentro do lote.'
                : $count.' combinação(ões) com tributação divergente. O grupo sugerido não mistura essas regras.',
            'items' => array_slice($items, 0, 6),
        ];
    }
}
