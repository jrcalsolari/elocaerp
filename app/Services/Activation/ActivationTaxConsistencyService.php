<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;

final class ActivationTaxConsistencyService
{
    public function __construct(
        private readonly ActivationTaxProfileRollupService $rollup,
        private readonly ActivationFiscalAuditService $audit,
        private readonly ActivationFiscalProposalBuilder $proposalBuilder,
    ) {}

    /**
     * @return array{matrix: list<array<string, mixed>>, findings: list<array<string, mixed>>, proposals: int}
     */
    public function analyze(ActivationProject $project): array
    {
        $matrix = $this->rollup->buildMatrix($project);
        $findings = [];

        $bySlice = [];

        foreach ($matrix as $row) {
            $sliceKey = implode('|', [
                $row['branch_id'],
                $row['product_key'],
                $row['cfop'],
                $row['ncm'],
                $row['direction'],
            ]);

            $bySlice[$sliceKey] ??= [
                'slice' => $row,
                'profiles' => [],
            ];
            $bySlice[$sliceKey]['profiles'][] = $row;
        }

        foreach ($this->statuteFindings($matrix) as $finding) {
            $findings[] = $finding;
        }

        foreach ($bySlice as $sliceKey => $bundle) {
            $conflict = $this->sliceConflict($bundle['profiles']);

            if ($conflict === null) {
                continue;
            }

            $findings[] = [
                'id' => substr(sha1('intra_batch_tax_variance|'.$sliceKey), 0, 16),
                'code' => 'intra_batch_tax_variance',
                'phase' => 'post_collection',
                'severity' => 'high',
                'title' => 'Perfil tributário divergente no lote',
                'message' => sprintf(
                    'Mesmo filial/produto/CFOP/NCM (%s) %s.',
                    $sliceKey,
                    $conflict,
                ),
                'suggested_fix' => 'O grupo sugerido separa o que não cabe na mesma regra. Confira antes de aprovar.',
                'source' => 'post_collection_tax',
            ];
        }

        $audit = $this->audit->auditProject($project);
        $taxFindings = array_values(array_filter(
            $audit['findings'],
            static fn (array $f): bool => ($f['phase'] ?? '') !== 'xml_intrinsic',
        ));

        foreach ($taxFindings as $finding) {
            $finding['source'] = 'post_collection_tax';
            $findings[] = $finding;
        }

        $proposals = $this->proposalBuilder->buildFromFindings($project, $findings);

        return [
            'matrix' => $matrix,
            'findings' => $findings,
            'proposals' => $proposals,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $matrix
     * @return list<array<string, mixed>>
     */
    private function statuteFindings(array $matrix): array
    {
        /** @var array<string, int> $counts */
        $counts = [];

        foreach ($matrix as $row) {
            $notes = $row['tax_rules']['review_notes'] ?? [];

            if (! is_array($notes)) {
                continue;
            }

            foreach ($notes as $note) {
                if (! is_string($note) || $note === '') {
                    continue;
                }

                $counts[$note] = ($counts[$note] ?? 0) + (int) ($row['occurrence_count'] ?? 1);
            }
        }

        $findings = [];

        foreach ($counts as $note => $count) {
            $findings[] = [
                'id' => substr(sha1('tax_statute|'.$note), 0, 16),
                'code' => 'tax_statute_review',
                'phase' => 'post_collection',
                'severity' => 'high',
                'title' => 'Tributo do XML revisto pela tabela oficial',
                'message' => $note.' Ocorrências no lote: '.$count.'.',
                'suggested_fix' => 'A proposta de grupo já sai com a correção. Confirme na etapa Propostas.',
                'source' => 'post_collection_tax',
            ];
        }

        return $findings;
    }

    /**
     * ICMS diferente só por UF de destino vira state_rules, não achado.
     * Achado fica quando o mesmo item muda PIS/IPI/IBS ou a mesma UF tem duas alíquotas.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function sliceConflict(array $rows): ?string
    {
        /** @var list<array{profile: array<string, mixed>, uf: string, rate: string}> $entries */
        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $rules = is_array($row['tax_rules'] ?? null) ? $row['tax_rules'] : [];
            $entries[] = [
                'profile' => [
                    'icms' => $rules['icms']['cst'] ?? $row['icms_cst'] ?? null,
                    'ipi' => $rules['ipi']['cst'] ?? null,
                    'ipi_rate' => $rules['ipi']['rate_percent'] ?? null,
                    'pis' => $rules['pis']['cst'] ?? null,
                    'pis_rate' => $rules['pis']['rate_percent'] ?? null,
                    'cofins' => $rules['cofins']['cst'] ?? null,
                    'cofins_rate' => $rules['cofins']['rate_percent'] ?? null,
                    'ibs' => $rules['ibs_cbs']['cst_code'] ?? null,
                    'class_trib' => $rules['ibs_cbs']['class_trib_code'] ?? null,
                ],
                'uf' => (string) ($rules['destination_state'] ?? ''),
                'rate' => (string) ($rules['icms']['rate_percent'] ?? $row['icms_rate'] ?? ''),
            ];
        }

        $clusters = [];

        foreach ($entries as $entry) {
            $placed = false;

            foreach ($clusters as $index => $cluster) {
                if ($this->profilesCompatible($cluster['profile'], $entry['profile'])) {
                    $clusters[$index]['profile'] = $this->richerProfile($cluster['profile'], $entry['profile']);
                    $clusters[$index]['rates'][$entry['uf']][$entry['rate']] = true;
                    $placed = true;
                    break;
                }
            }

            if (! $placed) {
                $clusters[] = [
                    'profile' => $entry['profile'],
                    'rates' => [$entry['uf'] => [$entry['rate'] => true]],
                ];
            }
        }

        if (count($clusters) > 1) {
            return 'tem '.count($clusters).' perfis tributários distintos no XML';
        }

        foreach ($clusters as $cluster) {
            foreach ($cluster['rates'] as $uf => $rates) {
                if (count($rates) > 1) {
                    $where = $uf !== '' ? "na UF {$uf}" : 'sem UF de destino';

                    return 'tem '.count($rates)." alíquotas de ICMS {$where}";
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     */
    private function profilesCompatible(array $left, array $right): bool
    {
        foreach ($left as $key => $value) {
            $other = $right[$key] ?? null;

            if ($value === null || $other === null) {
                continue;
            }

            if ((string) $value !== (string) $other) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     * @return array<string, mixed>
     */
    private function richerProfile(array $left, array $right): array
    {
        foreach ($right as $key => $value) {
            if ($value !== null) {
                $left[$key] = $value;
            }
        }

        return $left;
    }
}
