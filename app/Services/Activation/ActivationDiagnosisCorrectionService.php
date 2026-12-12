<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Ncm;
use App\Support\Activation\ActivationXmlProductIdentity;

/**
 * Aplica no payload das propostas o que o diagnóstico fiscal já consegue corrigir
 * a partir do XML, antes de o usuário confirmar a importação.
 */
final class ActivationDiagnosisCorrectionService
{
    public function __construct(
        private readonly ActivationFiscalProposalUpsertService $upsert,
        private readonly ActivationTaxGroupBlueprintService $blueprint,
        private readonly ActivationTaxGroupMatchService $taxGroupMatch,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $ncmRows
     * @param  list<array<string, mixed>>  $matrix
     * @return array{products_ncm_corrected: int, tax_groups_proposed: int, products_tax_annotated: int}
     */
    public function apply(ActivationProject $project, array $ncmRows, array $matrix): array
    {
        $ncmCorrected = $this->correctProductNcms($project, $ncmRows);
        $tax = $this->proposeTaxGroupsFromMatrix($project, $matrix);

        return [
            'products_ncm_corrected' => $ncmCorrected,
            'tax_groups_proposed' => $tax['groups'],
            'products_tax_annotated' => $tax['products'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $ncmRows
     */
    private function correctProductNcms(ActivationProject $project, array $ncmRows): int
    {
        $suggestions = [];

        foreach ($ncmRows as $row) {
            $emitted = Ncm::normalizeCode((string) ($row['code'] ?? '')) ?? '';
            $suggested = Ncm::normalizeCode((string) ($row['suggested_code'] ?? '')) ?? '';

            if ($emitted === '' || $suggested === '' || $emitted === $suggested) {
                continue;
            }

            if (! Ncm::query()->where('code', $suggested)->exists()) {
                continue;
            }

            $suggestions[$emitted] = [
                'code' => $suggested,
                'evidence' => (string) ($row['evidence'] ?? 'NCM ajustado na leitura fiscal do XML.'),
            ];
        }

        if ($suggestions === []) {
            return 0;
        }

        $corrected = 0;

        ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', ActivationProposalKind::Product)
            ->where('status', ActivationProposalStatus::Pending)
            ->orderBy('id')
            ->each(function (ActivationProposal $proposal) use ($suggestions, &$corrected): void {
                $payload = $proposal->payload;
                $emitted = Ncm::normalizeCode((string) ($payload['ncm_as_emitted'] ?? $payload['ncm'] ?? '')) ?? '';
                $suggestion = $suggestions[$emitted] ?? null;

                if ($suggestion === null) {
                    return;
                }

                if (($payload['ncm'] ?? null) === $suggestion['code'] && isset($payload['ncm_as_emitted'])) {
                    return;
                }

                $snapshot = $proposal->current_snapshot ?? [];

                if (! array_key_exists('ncm', $snapshot)) {
                    $snapshot['ncm'] = (string) ($payload['ncm'] ?? $emitted);
                }

                $payload['ncm_as_emitted'] = (string) ($payload['ncm_as_emitted'] ?? $payload['ncm'] ?? $emitted);
                $payload['ncm'] = $suggestion['code'];
                $payload['diagnosis_note'] = $suggestion['evidence'];

                $proposal->update([
                    'payload' => $payload,
                    'current_snapshot' => $snapshot,
                ]);

                $corrected++;
            });

        return $corrected;
    }

    /**
     * @param  list<array<string, mixed>>  $matrix
     * @return array{groups: int, products: int}
     */
    private function proposeTaxGroupsFromMatrix(ActivationProject $project, array $matrix): array
    {
        /** @var array<string, array{blueprint: array<string, mixed>, occurrences: int, file_id: string|null, existing_id: string|null, existing_name: string|null}> $profiles */
        $profiles = [];
        /** @var array<string, array{fingerprint: string, occurrences: int}> $byProduct */
        $byProduct = [];

        foreach ($this->blueprint->profilesFromMatrix($matrix) as $profile) {
            $fingerprint = $profile['fingerprint'];
            $existing = $this->taxGroupMatch->findMatchingGroup($profile['blueprint']);

            $profiles[$fingerprint] = [
                'blueprint' => $profile['blueprint'],
                'occurrences' => $profile['occurrences'],
                'file_id' => $profile['file_id'],
                'existing_id' => $existing?->id,
                'existing_name' => $existing?->name,
            ];

            foreach ($profile['products'] as $productKey => $occurrences) {
                $current = $byProduct[$productKey] ?? null;

                if ($current === null || $occurrences > $current['occurrences']) {
                    $byProduct[$productKey] = [
                        'fingerprint' => $fingerprint,
                        'occurrences' => $occurrences,
                    ];
                }
            }
        }

        $projectId = (string) $project->id;

        foreach ($profiles as $fingerprint => $profile) {
            if ($profile['existing_id'] !== null) {
                continue;
            }

            $blueprint = $profile['blueprint'];

            $this->upsert->upsert(
                $projectId,
                ActivationProposalKind::TaxGroupCreate,
                'tax_group_create:implantation:'.$fingerprint,
                [
                    'action' => 'create_tax_group',
                    'source' => 'fiscal_diagnosis',
                    'risk_summary' => 'Perfil tributário lido no XML (ICMS, IPI, PIS, COFINS e IBS/CBS quando existirem).',
                    'suggested_fix' => 'Proposta já ajustada. Confirme para gravar o grupo na importação.',
                    'name' => $blueprint['name'],
                    'description' => $blueprint['description'],
                    'active' => $blueprint['active'],
                    'is_default' => $blueprint['is_default'],
                    'occurrences' => $profile['occurrences'],
                    ...$this->rulePayload($blueprint),
                ],
                $profile['file_id'],
            );
        }

        $annotated = 0;

        if ($byProduct !== []) {
            ActivationProposal::query()
                ->where('activation_project_id', $project->id)
                ->where('kind', ActivationProposalKind::Product)
                ->where('status', ActivationProposalStatus::Pending)
                ->orderBy('id')
                ->each(function (ActivationProposal $proposal) use ($byProduct, $profiles, &$annotated): void {
                    $payload = $proposal->payload;
                    $keys = array_values(array_unique(array_filter([
                        ActivationXmlProductIdentity::key([
                            'barcode' => $payload['gtin'] ?? null,
                            'supplier_code' => $payload['supplier_code'] ?? null,
                            'description' => $payload['name'] ?? null,
                            'ncm' => $payload['ncm'] ?? null,
                        ]),
                        (string) ($payload['gtin'] ?? ''),
                        (string) ($payload['supplier_code'] ?? ''),
                        (string) ($payload['name'] ?? ''),
                    ])));

                    $match = null;

                    foreach ($keys as $key) {
                        if (isset($byProduct[$key])) {
                            $match = $byProduct[$key];
                            break;
                        }
                    }

                    if ($match === null) {
                        return;
                    }

                    $profile = $profiles[$match['fingerprint']] ?? null;

                    if ($profile === null) {
                        return;
                    }

                    $payload['suggested_tax_group_name'] = $profile['existing_name'] ?? $profile['blueprint']['name'];
                    $payload['suggested_tax_group_natural_key'] = $profile['existing_id'] !== null
                        ? null
                        : 'tax_group_create:implantation:'.$match['fingerprint'];
                    $payload['suggested_tax_group_id'] = $profile['existing_id'];
                    $payload['icms_cst_emitted'] = $profile['blueprint']['icms']['cst'] ?? null;
                    $payload['icms_rate_emitted'] = $profile['blueprint']['icms']['rate_percent'] ?? null;
                    $payload['tax_profile_emitted'] = $this->rulePayload($profile['blueprint']);

                    $proposal->update(['payload' => $payload]);
                    $annotated++;
                });
        }

        return [
            'groups' => count(array_filter($profiles, fn (array $profile): bool => $profile['existing_id'] === null)),
            'products' => $annotated,
        ];
    }

    /**
     * @param  array<string, mixed>  $blueprint
     * @return array<string, mixed>
     */
    private function rulePayload(array $blueprint): array
    {
        $rules = [];

        foreach (['icms', 'ipi', 'pis', 'cofins', 'ibs_cbs', 'state_rules'] as $key) {
            if (! isset($blueprint[$key]) || $blueprint[$key] === [] || $blueprint[$key] === null) {
                continue;
            }

            $rules[$key] = $blueprint[$key];
        }

        return $rules;
    }
}
