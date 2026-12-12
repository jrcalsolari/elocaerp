<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\Ncm;
use App\Services\Fiscal\PurchaseXmlImportService;
use App\Support\Activation\ActivationFileChunkWalker;
use App\Support\Activation\ActivationProcessedFileStates;
use App\Support\Activation\ActivationXmlProductIdentity;

final class ActivationTaxProfileRollupService
{
    private const RATE_TOLERANCE = 0.02;

    public function __construct(
        private readonly ActivationBranchResolver $branches,
        private readonly ActivationTaxGroupBlueprintService $taxGroupBlueprint,
        private readonly PurchaseXmlImportService $xmlImport,
        private readonly ActivationTaxStatuteReview $statute,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function buildMatrix(ActivationProject $project): array
    {
        $groups = [];

        ActivationFileChunkWalker::forProject(
            (string) $project->id,
            ActivationProcessedFileStates::successStateValues(),
            80,
            ['normalized'],
            function (ActivationFile $file) use (&$groups, $project) {
                $this->accumulateFile($project, $file, $groups);
            },
        );

        foreach ($groups as &$group) {
            $rates = array_keys($group['rate_profiles'] ?? []);
            $group['intra_batch_variance'] = count($rates) > 1;
            $group['distinct_rate_count'] = count($rates);
            $group['occurrence_count'] = (int) ($group['occurrence_count'] ?? 0);
            unset($group['rate_profiles']);
        }
        unset($group);

        return array_values($groups);
    }

    /**
     * @param  array<string, array<string, mixed>>  $groups
     */
    private function accumulateFile(ActivationProject $project, ActivationFile $file, array &$groups): void
    {
        $normalized = $file->normalized;

        if (! is_array($normalized)) {
            return;
        }

        $branchResolution = $this->branches->resolveForDocument($normalized);
        $branchId = $branchResolution['branch']?->id ?? 'pending';
        $tpNf = (string) ($normalized['document']['tp_nf'] ?? '1');
        $direction = $tpNf === '0' ? 'entrada' : 'saida';
        $destinationState = (string) ($normalized['participants']['recipient']['address']['state'] ?? '');
        $items = $this->itemsWithReformTaxes($normalized);

        foreach ($items as $item) {
            $cfop = (string) ($item['cfop'] ?? '');
            $ncm = Ncm::normalizeCode((string) ($item['ncm'] ?? '')) ?? '';
            $description = mb_substr((string) ($item['description'] ?? ''), 0, 120);
            $productKey = ActivationXmlProductIdentity::key($item);

            $profile = $this->taxProfileSignature($item);
            $destination = strtoupper(trim($destinationState));
            $key = implode('|', [$branchId, $productKey, $cfop, $ncm, $direction, $profile, $destination]);

            $icms = $this->icmsHint($item);
            $issueYear = (int) substr((string) ($normalized['document']['issue_date'] ?? ''), 0, 4);
            $taxRules = $this->statute->apply(
                $this->taxGroupBlueprint->hintFromItem($item, $destinationState),
                [
                    'crt' => (string) ($normalized['participants']['issuer']['crt'] ?? ''),
                    'year' => $issueYear,
                ],
            );

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'branch_id' => $branchId,
                    'product_key' => $productKey,
                    'product_label' => $description !== '' ? $description : $productKey,
                    'cfop' => $cfop,
                    'ncm' => $ncm,
                    'direction' => $direction,
                    'tax_profile' => $profile,
                    'icms_cst' => $icms['cst'],
                    'icms_rate' => $icms['rate'],
                    'destination_state' => $taxRules['destination_state'] ?? null,
                    'tax_rules' => $taxRules,
                    'rate_profiles' => [],
                    'file_ids' => [],
                    'occurrence_count' => 0,
                ];
            }

            $groups[$key]['occurrence_count']++;
            $groups[$key]['rate_profiles'][$profile] = true;

            $fileId = (string) $file->id;

            if (! in_array($fileId, $groups[$key]['file_ids'], true)) {
                $groups[$key]['file_ids'][] = $fileId;
            }
        }
    }

    /**
     * XMLs já gravados antes da leitura de gIBSCBS não têm IBS/CBS no JSON.
     * O XML original fica em extensions.xml_content e é relido só nesse caso.
     *
     * @param  array<string, mixed>  $normalized
     * @return list<array<string, mixed>>
     */
    private function itemsWithReformTaxes(array $normalized): array
    {
        $items = is_array($normalized['items'] ?? null) ? array_values($normalized['items']) : [];
        $xml = (string) ($normalized['extensions']['xml_content'] ?? '');

        if ($xml === '' || ! str_contains($xml, 'IBSCBS') || $this->itemsHaveReform($items)) {
            return $items;
        }

        try {
            $parsed = $this->xmlImport->parse($xml);
        } catch (\Throwable) {
            return $items;
        }

        $fresh = $parsed['items'] ?? null;

        if (! is_array($fresh) || count($fresh) !== count($items)) {
            return $items;
        }

        foreach ($items as $index => $item) {
            if (! is_array($fresh[$index]['taxes'] ?? null)) {
                continue;
            }

            $items[$index]['taxes'] = $fresh[$index]['taxes'];

            if (isset($fresh[$index]['cst_icms'])) {
                $items[$index]['cst_icms'] = $fresh[$index]['cst_icms'];
            }
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function itemsHaveReform(array $items): bool
    {
        foreach ($items as $item) {
            foreach ($item['taxes'] ?? [] as $tax) {
                if (in_array(strtoupper((string) ($tax['tax_code'] ?? '')), ['CBS', 'IBS_STATE', 'IBS_MUNICIPAL'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function taxProfileSignature(array $item): string
    {
        $parts = [];

        foreach ($item['taxes'] ?? [] as $tax) {
            $code = (string) ($tax['tax_code'] ?? '');
            $rate = (string) ($tax['rate'] ?? '0');
            $parts[] = $code.':'.$rate;
        }

        sort($parts);

        return $parts === [] ? 'none' : implode(';', $parts);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{cst: string|null, rate: string|null}
     */
    private function icmsHint(array $item): array
    {
        $cst = $item['cst_icms'] ?? null;
        $rate = null;

        foreach ($item['taxes'] ?? [] as $tax) {
            if (strtoupper((string) ($tax['tax_code'] ?? '')) !== 'ICMS') {
                continue;
            }

            $rate = isset($tax['rate']) ? (string) $tax['rate'] : null;
            break;
        }

        $cstString = $cst === null || $cst === '' ? null : (string) $cst;

        return [
            'cst' => $cstString,
            'rate' => $rate,
        ];
    }
}
