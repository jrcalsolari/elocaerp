<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Models\ActivationProject;
use App\Models\Product;
use App\Models\TaxGroup;
use Illuminate\Support\Str;

final class ActivationFiscalProposalBuilder
{
    public function __construct(
        private readonly ActivationFiscalProposalUpsertService $upsert,
        private readonly ActivationTaxGroupMatchService $taxGroupMatch,
        private readonly ActivationTaxGroupBlueprintService $taxGroupBlueprint,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $findings
     * @return int proposals upserted
     */
    public function buildFromFindings(ActivationProject $project, array $findings): int
    {
        $count = 0;
        $projectId = $project->id;
        $defaultGroup = TaxGroup::query()->where('is_default', true)->where('active', true)->first();

        foreach ($findings as $finding) {
            $code = (string) ($finding['code'] ?? '');
            $phase = (string) ($finding['phase'] ?? '');
            $findingId = (string) ($finding['id'] ?? Str::uuid());
            $fileId = $finding['activation_file_id'] ?? null;

            if ($phase === 'aggregate' || str_starts_with($code, 'prerequisite_')) {
                continue;
            }

            if ($code === 'missing_tax_group') {
                $xml = is_array($finding['xml'] ?? null) ? $finding['xml'] : [];
                $productId = $xml['product_id'] ?? null;

                if (! is_string($productId)) {
                    $this->upsertFinding($projectId, $finding, $findingId, $fileId);
                    $count++;

                    continue;
                }

                $product = Product::query()->find($productId);

                if ($product === null) {
                    continue;
                }

                $matchedGroup = $this->taxGroupMatch->findMatchingGroup($xml);

                if ($matchedGroup !== null) {
                    $this->upsert->upsert(
                        $projectId,
                        ActivationProposalKind::ProductTaxGroup,
                        'product_tax_group:'.$product->id,
                        [
                            'action' => 'link_product',
                            'finding_ids' => [$findingId],
                            'risk_summary' => 'Produto sem grupo padrão — vínculo sugerido',
                            'suggested_fix' => "Reutilizar grupo existente «{$matchedGroup->name}» (perfil tributário compatível com o XML).",
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'default_tax_group_id' => $matchedGroup->id,
                            'tax_group_name' => $matchedGroup->name,
                        ],
                        is_string($fileId) ? $fileId : null,
                        [
                            'default_tax_group_id' => $product->default_tax_group_id,
                        ],
                        ActivationProposalMatchStatus::Existing,
                    );
                    $count++;

                    continue;
                }

                $blueprint = $this->taxGroupBlueprint->fromXmlHints($xml);

                if ($blueprint !== null) {
                    $createKey = 'tax_group_create:implantation:'.$blueprint['fingerprint'];

                    $this->upsert->upsert(
                        $projectId,
                        ActivationProposalKind::TaxGroupCreate,
                        $createKey,
                        [
                            'action' => 'create_tax_group',
                            'finding_ids' => [$findingId],
                            'risk_summary' => 'Nenhum grupo compatível — criar perfil sugerido pelo XML',
                            'suggested_fix' => 'Proposta já ajustada pelo diagnóstico. Confirme para gravar o grupo na importação.',
                            'name' => $blueprint['name'],
                            'description' => $blueprint['description'],
                            'active' => $blueprint['active'],
                            'is_default' => $blueprint['is_default'],
                            ...$this->rulePayload($blueprint),
                        ],
                        is_string($fileId) ? $fileId : null,
                        null,
                        ActivationProposalMatchStatus::New,
                    );

                    $this->upsert->upsert(
                        $projectId,
                        ActivationProposalKind::ProductTaxGroup,
                        'product_tax_group:'.$product->id,
                        [
                            'action' => 'link_product',
                            'finding_ids' => [$findingId],
                            'risk_summary' => 'Vincular produto ao grupo sugerido',
                            'suggested_fix' => 'Aprove primeiro a proposta «'.$blueprint['name'].'» em Novos grupos.',
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'tax_group_name' => $blueprint['name'],
                            'tax_group_create_natural_key' => $createKey,
                        ],
                        is_string($fileId) ? $fileId : null,
                        [
                            'default_tax_group_id' => $product->default_tax_group_id,
                        ],
                        ActivationProposalMatchStatus::New,
                    );
                    $count += 2;

                    continue;
                }

                if ($defaultGroup !== null) {
                    $this->upsert->upsert(
                        $projectId,
                        ActivationProposalKind::ProductTaxGroup,
                        'product_tax_group:'.$product->id,
                        [
                            'action' => 'link_product',
                            'finding_ids' => [$findingId],
                            'risk_summary' => 'Produto sem grupo padrão — vínculo sugerido',
                            'suggested_fix' => 'Vincular ao grupo padrão do tenant.',
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'default_tax_group_id' => $defaultGroup->id,
                            'tax_group_name' => $defaultGroup->name,
                        ],
                        is_string($fileId) ? $fileId : null,
                        [
                            'default_tax_group_id' => $product->default_tax_group_id,
                        ],
                        ActivationProposalMatchStatus::New,
                    );
                    $count++;

                    continue;
                }

                $this->upsertFinding($projectId, $finding, $findingId, $fileId);
                $count++;

                continue;
            }

            if (str_ends_with($code, '_mismatch')) {
                $engine = is_array($finding['engine'] ?? null) ? $finding['engine'] : [];
                $taxGroupId = $engine['tax_group_id'] ?? null;
                $xml = is_array($finding['xml'] ?? null) ? $finding['xml'] : [];
                $taxKey = str_replace('_mismatch', '', $code);

                if (! is_string($taxGroupId) || $taxGroupId === '') {
                    $this->upsertFinding($projectId, $finding, $findingId, $fileId);
                    $count++;

                    continue;
                }

                $patch = [];
                if ($taxKey === 'icms') {
                    $patch['icms'] = array_filter([
                        'cst' => $xml['cst'] ?? $engine['cst'] ?? '00',
                        'rate_percent' => $xml['rate'] ?? $engine['rate'] ?? null,
                    ], fn ($v) => $v !== null && $v !== '');
                }

                if (in_array($taxKey, ['ipi', 'pis', 'cofins'], true)) {
                    $patch[$taxKey] = array_filter([
                        'cst' => $this->cstFromXml($xml['cst'] ?? null),
                        'calculation_type' => 'percentual',
                        'rate_percent' => $xml['rate'] ?? 0,
                        'classification_code' => $taxKey === 'ipi' ? ($xml['classification_code'] ?? null) : null,
                    ], fn ($value) => $value !== null && $value !== '');
                }

                if ($taxKey === 'ibs_cbs' || $taxKey === 'ibs' || $taxKey === 'cbs') {
                    $cstCode = trim((string) ($xml['cst'] ?? $xml['cst_code'] ?? ''));
                    $classTrib = trim((string) ($xml['class_trib_code'] ?? $xml['class_trib'] ?? ''));

                    if ($cstCode !== '' && $classTrib !== '') {
                        $patch['ibs_cbs'] = array_filter([
                            'tax_classification' => $cstCode,
                            'cst_code' => $cstCode,
                            'class_trib_code' => $classTrib,
                            'cbs_rate' => $xml['cbs_rate'] ?? null,
                            'ibs_state_rate' => $xml['ibs_state_rate'] ?? null,
                            'ibs_municipal_rate' => $xml['ibs_municipal_rate'] ?? null,
                        ], fn ($value) => $value !== null && $value !== '');
                    }
                }

                if ($patch === []) {
                    $this->upsertFinding($projectId, $finding, $findingId, $fileId);
                    $count++;

                    continue;
                }

                $hash = substr(sha1(json_encode($patch)), 0, 12);

                $this->upsert->upsert(
                    $projectId,
                    ActivationProposalKind::TaxGroupRules,
                    "tax_group_rules:{$taxGroupId}:{$hash}",
                    [
                        'action' => 'sync_rules',
                        'finding_ids' => [$findingId],
                        'risk_summary' => $finding['title'] ?? 'Ajuste tributário sugerido',
                        'suggested_fix' => $finding['message'] ?? '',
                        'tax_group_id' => $taxGroupId,
                        'tax_group_name' => $engine['tax_group_name'] ?? null,
                        ...$patch,
                    ],
                    is_string($fileId) ? $fileId : null,
                    null,
                    ActivationProposalMatchStatus::Existing,
                );
                $count++;

                continue;
            }

            $this->upsertFinding($projectId, $finding, $findingId, $fileId);
            $count++;
        }

        return $count;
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

    private function cstFromXml(mixed $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        if ($digits === '') {
            return '01';
        }

        return strlen($digits) < 2 ? str_pad($digits, 2, '0', STR_PAD_LEFT) : $digits;
    }

    /**
     * @param  array<string, mixed>  $finding
     */
    private function findingNaturalKey(array $finding): string
    {
        $raw = implode('|', [
            (string) ($finding['code'] ?? ''),
            (string) ($finding['message'] ?? ''),
            (string) ($finding['item_number'] ?? ''),
            (string) ($finding['activation_file_id'] ?? ''),
        ]);

        return 'fiscal_finding:'.substr(sha1($raw), 0, 16);
    }

    /**
     * @param  array<string, mixed>  $finding
     */
    private function upsertFinding(string $projectId, array $finding, string $findingId, mixed $fileId): void
    {
        $severity = (string) ($finding['severity'] ?? 'info');

        if (! in_array($severity, ['high', 'medium', 'low', 'info'], true)) {
            $severity = 'info';
        }

        $this->upsert->upsert(
            $projectId,
            ActivationProposalKind::FiscalFinding,
            $this->findingNaturalKey($finding),
            [
                'action' => 'acknowledge',
                'finding_id' => $findingId,
                'severity' => $severity,
                'title' => $finding['title'] ?? 'Achado fiscal',
                'message' => $finding['message'] ?? '',
                'code' => $finding['code'] ?? null,
                'item_number' => $finding['item_number'] ?? null,
                'document_number' => $finding['document_number'] ?? null,
            ],
            is_string($fileId) ? $fileId : null,
            null,
            ActivationProposalMatchStatus::New,
        );
    }
}
