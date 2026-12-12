<?php

declare(strict_types=1);

namespace App\Services\Activation;

/**
 * Monta o payload de tax_group_create no formato de TaxGroupRulesService:
 * ICMS padrão, ICMS por UF, IPI, PIS, COFINS e IBS/CBS a partir do XML.
 */
final class ActivationTaxGroupBlueprintService
{
    /**
     * @param  array<string, mixed>  $xmlHints
     * @return array<string, mixed>|null
     */
    public function fromXmlHints(array $xmlHints): ?array
    {
        $hint = $this->hintFromLegacy($xmlHints);

        if ($hint === null) {
            return null;
        }

        $profiles = $this->profilesFromHints([
            [
                'hint' => $hint,
                'occurrence_count' => 1,
                'file_id' => null,
                'product_key' => '',
            ],
        ]);

        return $profiles[0]['blueprint'] ?? null;
    }

    /**
     * @param  list<array<string, mixed>>  $matrix
     * @return list<array{fingerprint: string, blueprint: array<string, mixed>, occurrences: int, file_id: string|null, products: array<string, int>}>
     */
    public function profilesFromMatrix(array $matrix): array
    {
        $entries = [];

        foreach ($matrix as $row) {
            if (! is_array($row)) {
                continue;
            }

            $hint = is_array($row['tax_rules'] ?? null)
                ? $this->normalizeHint($row['tax_rules'])
                : $this->hintFromLegacy($row);

            if ($hint === null) {
                continue;
            }

            $fileIds = is_array($row['file_ids'] ?? null) ? $row['file_ids'] : [];

            $entries[] = [
                'hint' => $hint,
                'occurrence_count' => (int) ($row['occurrence_count'] ?? 1),
                'file_id' => isset($fileIds[0]) && is_string($fileIds[0]) ? $fileIds[0] : null,
                'product_key' => (string) ($row['product_key'] ?? ''),
            ];
        }

        return $this->profilesFromHints($entries);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    public function hintFromItem(array $item, ?string $destinationState = null): ?array
    {
        /** @var array<string, array<string, mixed>> $byCode */
        $byCode = [];

        foreach ($item['taxes'] ?? [] as $tax) {
            if (! is_array($tax)) {
                continue;
            }

            $code = strtoupper((string) ($tax['tax_code'] ?? ''));

            if ($code !== '') {
                $byCode[$code] = $tax;
            }
        }

        $icmsTax = $byCode['ICMS'] ?? null;
        $icmsGroups = is_array($icmsTax['groups'] ?? null) ? $icmsTax['groups'] : [];
        $cst = $this->cst($icmsGroups['cst'] ?? $item['cst_icms'] ?? null);

        $hint = [
            'destination_state' => $this->state($destinationState),
            'icms' => array_filter([
                'cst' => $cst,
                'rate_percent' => $this->rate($icmsTax['rate'] ?? null),
                'fcp_rate' => $this->rate($byCode['FCP']['rate'] ?? null),
                'st_mva_percent' => $this->rate($icmsGroups['p_mvast'] ?? null),
                'st_rate' => $this->rate($byCode['ST']['rate'] ?? null),
            ], fn (mixed $value): bool => $value !== null),
        ];

        $ipi = $this->simpleRule($byCode['IPI'] ?? null, classification: true);
        $pis = $this->simpleRule($byCode['PIS'] ?? null);
        $cofins = $this->simpleRule($byCode['COFINS'] ?? null);

        if ($ipi !== null) {
            $hint['ipi'] = $ipi;
        }

        if ($pis !== null) {
            $hint['pis'] = $pis;
        }

        if ($cofins !== null) {
            $hint['cofins'] = $cofins;
        }

        $ibs = $this->ibsRule($byCode);

        if ($ibs !== null) {
            $hint['ibs_cbs'] = $ibs;
        }

        if (($hint['icms']['cst'] ?? null) === null && $ipi === null && $pis === null && $cofins === null && $ibs === null) {
            return null;
        }

        if (($hint['icms']['cst'] ?? null) === null) {
            unset($hint['icms']);
        }

        return $hint;
    }

    /**
     * @param  list<array{hint: array<string, mixed>, occurrence_count: int, file_id: string|null, product_key: string}>  $entries
     * @return list<array{fingerprint: string, blueprint: array<string, mixed>, occurrences: int, file_id: string|null, products: array<string, int>}>
     */
    private function profilesFromHints(array $entries): array
    {
        /** @var array<string, list<array{hint: array<string, mixed>, occurrence_count: int, file_id: string|null, product_key: string}>> $clusters */
        $clusters = [];

        foreach ($entries as $entry) {
            $clusters[$this->nationalKey($entry['hint'])][] = $entry;
        }

        $profiles = [];

        foreach ($clusters as $cluster) {
            foreach ($this->splitByConflictingState($cluster) as $slice) {
                $profile = $this->buildProfile($slice);

                if ($profile !== null) {
                    $profiles[] = $profile;
                }
            }
        }

        return $profiles;
    }

    /**
     * @param  list<array{hint: array<string, mixed>, occurrence_count: int, file_id: string|null, product_key: string}>  $entries
     * @return list<list<array{hint: array<string, mixed>, occurrence_count: int, file_id: string|null, product_key: string}>>
     */
    private function splitByConflictingState(array $entries): array
    {
        /** @var array<string, array<string, true>> $variantsByState */
        $variantsByState = [];

        foreach ($entries as $entry) {
            $state = (string) ($entry['hint']['destination_state'] ?? '');
            $variantsByState[$state][$this->icmsVariant($entry['hint'])] = true;
        }

        foreach ($variantsByState as $variants) {
            if (count($variants) > 1) {
                $slices = [];

                foreach ($entries as $entry) {
                    $slices[$this->icmsVariant($entry['hint'])][] = $entry;
                }

                return array_values($slices);
            }
        }

        return [$entries];
    }

    /**
     * @param  list<array{hint: array<string, mixed>, occurrence_count: int, file_id: string|null, product_key: string}>  $entries
     * @return array{fingerprint: string, blueprint: array<string, mixed>, occurrences: int, file_id: string|null, products: array<string, int>}|null
     */
    private function buildProfile(array $entries): ?array
    {
        if ($entries === []) {
            return null;
        }

        $base = $entries[0]['hint'];
        $occurrences = 0;
        $fileId = null;
        /** @var array<string, int> $products */
        $products = [];
        /** @var array<string, array{rule: array<string, mixed>, occurrences: int}> $states */
        $states = [];
        /** @var array<string, int> $rateWeight */
        $rateWeight = [];

        foreach ($entries as $entry) {
            $occurrences += $entry['occurrence_count'];
            $fileId ??= $entry['file_id'];
            $productKey = $entry['product_key'];

            if ($productKey !== '') {
                $products[$productKey] = ($products[$productKey] ?? 0) + $entry['occurrence_count'];
            }

            $variant = $this->icmsVariant($entry['hint']);
            $rateWeight[$variant] = ($rateWeight[$variant] ?? 0) + $entry['occurrence_count'];

            $state = (string) ($entry['hint']['destination_state'] ?? '');

            if ($state === '' || ! isset($entry['hint']['icms']) || ! is_array($entry['hint']['icms'])) {
                continue;
            }

            $current = $states[$state] ?? null;

            if ($current === null || $entry['occurrence_count'] > $current['occurrences']) {
                $states[$state] = [
                    'rule' => $this->stateRule($state, $entry['hint']['icms']),
                    'occurrences' => $entry['occurrence_count'],
                ];
            }
        }

        arsort($rateWeight);
        $defaultVariant = (string) array_key_first($rateWeight);
        $defaultIcms = $base['icms'] ?? [];

        foreach ($entries as $entry) {
            if ($this->icmsVariant($entry['hint']) === $defaultVariant && isset($entry['hint']['icms'])) {
                $defaultIcms = $entry['hint']['icms'];
                break;
            }
        }

        $stateRules = array_values(array_map(
            fn (array $state): array => $state['rule'],
            $states,
        ));

        $blueprint = [
            'name' => $this->name($base, is_array($defaultIcms) ? $defaultIcms : []),
            'description' => $this->description($base, $stateRules, $occurrences),
            'active' => true,
            'is_default' => false,
        ];

        if (is_array($defaultIcms) && $defaultIcms !== []) {
            $blueprint['icms'] = $defaultIcms;
        }

        foreach (['ipi', 'pis', 'cofins', 'ibs_cbs'] as $block) {
            if (isset($base[$block]) && is_array($base[$block]) && $base[$block] !== []) {
                $blueprint[$block] = $base[$block];
            }
        }

        if ($stateRules !== []) {
            $blueprint['state_rules'] = $stateRules;
        }

        $fingerprint = substr(sha1((string) json_encode($this->fingerprintSource($blueprint))), 0, 12);
        $blueprint['fingerprint'] = $fingerprint;

        return [
            'fingerprint' => $fingerprint,
            'blueprint' => $blueprint,
            'occurrences' => $occurrences,
            'file_id' => $fileId,
            'products' => $products,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function hintFromLegacy(array $row): ?array
    {
        if (isset($row['ipi']) || isset($row['pis']) || isset($row['cofins']) || isset($row['ibs_cbs']) || isset($row['icms'])) {
            return $this->normalizeHint($row);
        }

        $cst = $this->cst($row['cst'] ?? $row['cst_icms'] ?? $row['icms_cst'] ?? null);
        $rate = $this->rate($row['rate'] ?? $row['rate_percent'] ?? $row['icms_rate'] ?? null);

        if ($cst === null && $rate === null) {
            return null;
        }

        return [
            'destination_state' => $this->state($row['destination_state'] ?? null),
            'icms' => array_filter([
                'cst' => $cst ?? '00',
                'rate_percent' => $rate ?? 0.0,
            ], fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * @param  array<string, mixed>  $hint
     * @return array<string, mixed>|null
     */
    private function normalizeHint(array $hint): ?array
    {
        $normalized = [
            'destination_state' => $this->state($hint['destination_state'] ?? null),
        ];

        if (isset($hint['icms']) && is_array($hint['icms'])) {
            $cst = $this->cst($hint['icms']['cst'] ?? null);

            if ($cst !== null) {
                $normalized['icms'] = array_filter([
                    'cst' => $cst,
                    'rate_percent' => $this->rate($hint['icms']['rate_percent'] ?? null),
                    'fcp_rate' => $this->rate($hint['icms']['fcp_rate'] ?? null),
                    'st_mva_percent' => $this->rate($hint['icms']['st_mva_percent'] ?? null),
                    'st_rate' => $this->rate($hint['icms']['st_rate'] ?? null),
                ], fn (mixed $value): bool => $value !== null);
            }
        }

        foreach (['ipi', 'pis', 'cofins'] as $block) {
            if (! isset($hint[$block]) || ! is_array($hint[$block])) {
                continue;
            }

            $rule = $this->normalizeSimple($hint[$block], $block === 'ipi');

            if ($rule !== null) {
                $normalized[$block] = $rule;
            }
        }

        if (isset($hint['ibs_cbs']) && is_array($hint['ibs_cbs'])) {
            $ibs = $this->normalizeIbs($hint['ibs_cbs']);

            if ($ibs !== null) {
                $normalized['ibs_cbs'] = $ibs;
            }
        }

        if (! isset($normalized['icms']) && ! isset($normalized['ipi']) && ! isset($normalized['pis']) && ! isset($normalized['cofins']) && ! isset($normalized['ibs_cbs'])) {
            return null;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>|null  $tax
     * @return array<string, mixed>|null
     */
    private function simpleRule(?array $tax, bool $classification = false): ?array
    {
        if ($tax === null) {
            return null;
        }

        $groups = is_array($tax['groups'] ?? null) ? $tax['groups'] : [];

        return $this->normalizeSimple([
            'cst' => $groups['cst'] ?? null,
            'rate_percent' => $tax['rate'] ?? null,
            'classification_code' => $groups['c_enq'] ?? null,
        ], $classification);
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>|null
     */
    private function normalizeSimple(array $rule, bool $classification): ?array
    {
        $cst = $this->cst($rule['cst'] ?? null);

        if ($cst === null) {
            return null;
        }

        $payload = [
            'cst' => $cst,
            'calculation_type' => 'percentual',
            'rate_percent' => $this->rate($rule['rate_percent'] ?? null) ?? 0.0,
        ];

        if ($classification) {
            $code = trim((string) ($rule['classification_code'] ?? ''));

            if ($code !== '') {
                $payload['classification_code'] = mb_substr($code, 0, 20);
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, array<string, mixed>>  $byCode
     * @return array<string, mixed>|null
     */
    private function ibsRule(array $byCode): ?array
    {
        $source = $byCode['CBS'] ?? $byCode['IBS_STATE'] ?? $byCode['IBS_MUNICIPAL'] ?? null;

        if ($source === null) {
            return null;
        }

        $groups = is_array($source['groups'] ?? null) ? $source['groups'] : [];

        return $this->normalizeIbs([
            'cst_code' => $groups['cst'] ?? null,
            'class_trib_code' => $groups['class_trib'] ?? null,
            'cbs_rate' => $byCode['CBS']['rate'] ?? null,
            'ibs_state_rate' => $byCode['IBS_STATE']['rate'] ?? null,
            'ibs_municipal_rate' => $byCode['IBS_MUNICIPAL']['rate'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $ibs
     * @return array<string, mixed>|null
     */
    private function normalizeIbs(array $ibs): ?array
    {
        $cst = $this->code($ibs['cst_code'] ?? $ibs['tax_classification'] ?? null);
        $classTrib = $this->code($ibs['class_trib_code'] ?? null);

        if ($cst === null || $classTrib === null) {
            return null;
        }

        return array_filter([
            'tax_classification' => $cst,
            'cst_code' => $cst,
            'class_trib_code' => $classTrib,
            'cbs_rate' => $this->rate($ibs['cbs_rate'] ?? null),
            'ibs_state_rate' => $this->rate($ibs['ibs_state_rate'] ?? null),
            'ibs_municipal_rate' => $this->rate($ibs['ibs_municipal_rate'] ?? null),
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $icms
     * @return array<string, mixed>
     */
    private function stateRule(string $state, array $icms): array
    {
        return array_filter([
            'state_code' => $state,
            'cst' => $icms['cst'] ?? null,
            'rate_percent' => $icms['rate_percent'] ?? null,
            'fcp_rate' => $icms['fcp_rate'] ?? null,
            'st_mva_percent' => $icms['st_mva_percent'] ?? null,
            'st_rate' => $icms['st_rate'] ?? null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $hint
     */
    private function nationalKey(array $hint): string
    {
        $icms = is_array($hint['icms'] ?? null) ? $hint['icms'] : [];
        unset($icms['rate_percent'], $icms['fcp_rate'], $icms['st_mva_percent'], $icms['st_rate']);

        return (string) json_encode([
            'icms' => $icms,
            'ipi' => $hint['ipi'] ?? null,
            'pis' => $hint['pis'] ?? null,
            'cofins' => $hint['cofins'] ?? null,
            'ibs_cbs' => $hint['ibs_cbs'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $hint
     */
    private function icmsVariant(array $hint): string
    {
        $icms = is_array($hint['icms'] ?? null) ? $hint['icms'] : [];

        return implode('|', [
            (string) ($icms['rate_percent'] ?? ''),
            (string) ($icms['fcp_rate'] ?? ''),
            (string) ($icms['st_mva_percent'] ?? ''),
            (string) ($icms['st_rate'] ?? ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $hint
     * @param  array<string, mixed>  $icms
     */
    private function name(array $hint, array $icms): string
    {
        $parts = [];

        if (isset($icms['cst'])) {
            $rate = isset($icms['rate_percent'])
                ? ' '.$this->rateLabel((float) $icms['rate_percent']).'%'
                : '';
            $parts[] = 'ICMS '.$icms['cst'].$rate;
        }

        foreach (['ipi' => 'IPI', 'pis' => 'PIS', 'cofins' => 'COFINS'] as $key => $label) {
            if (! isset($hint[$key]) || ! is_array($hint[$key])) {
                continue;
            }

            $rate = isset($hint[$key]['rate_percent'])
                ? ' '.$this->rateLabel((float) $hint[$key]['rate_percent']).'%'
                : '';
            $parts[] = $label.' '.$hint[$key]['cst'].$rate;
        }

        if (isset($hint['ibs_cbs']['cst_code'])) {
            $parts[] = 'IBS/CBS '.$hint['ibs_cbs']['cst_code'];
        }

        $name = 'Implantação '.implode(' · ', $parts);

        return mb_substr($name, 0, 255);
    }

    /**
     * @param  array<string, mixed>  $hint
     * @param  list<array<string, mixed>>  $stateRules
     */
    private function description(array $hint, array $stateRules, int $occurrences): string
    {
        $taxes = array_values(array_filter([
            isset($hint['icms']) ? 'ICMS' : null,
            isset($hint['ipi']) ? 'IPI' : null,
            isset($hint['pis']) ? 'PIS' : null,
            isset($hint['cofins']) ? 'COFINS' : null,
            isset($hint['ibs_cbs']) ? 'IBS/CBS' : null,
        ]));

        $states = array_values(array_filter(array_map(
            fn (array $rule): string => (string) ($rule['state_code'] ?? ''),
            $stateRules,
        )));

        $text = 'Grupo sugerido pelo XML com '.implode(', ', $taxes).'.';

        if ($states !== []) {
            $text .= ' ICMS por UF: '.implode(', ', $states).'.';
        }

        return $text.' Ocorrências no lote: '.$occurrences.'.';
    }

    /**
     * @param  array<string, mixed>  $blueprint
     * @return array<string, mixed>
     */
    private function fingerprintSource(array $blueprint): array
    {
        $source = $blueprint;
        unset($source['name'], $source['description'], $source['fingerprint']);

        return $source;
    }

    private function rateLabel(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 4, ',', '.'), '0'), ',');
    }

    private function cst(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) < 2) {
            return str_pad($digits, 2, '0', STR_PAD_LEFT);
        }

        return $digits;
    }

    private function code(mixed $value): ?string
    {
        $code = trim((string) $value);

        return $code === '' ? null : $code;
    }

    private function rate(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 4);
    }

    private function state(mixed $value): ?string
    {
        $state = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{2}$/', $state) === 1 ? $state : null;
    }
}
