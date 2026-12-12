<?php

namespace App\Ai\Support;

use App\Http\Requests\Fiscal\StoreTaxGroupRequest;
use App\Http\Requests\Fiscal\UpdateTaxGroupRequest;
use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\TaxGroup;
use App\Models\TaxGroupIbsCbsRule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class TaxGroupPayloadValidator
{
    public function __construct(
        private readonly TaxGroupLookupResolver $lookupResolver,
    ) {}

    private const RULE_KEYS = [
        'icms',
        'icms_scoped_rules',
        'ipi',
        'ipi_scoped_rules',
        'pis',
        'pis_scoped_rules',
        'cofins',
        'cofins_scoped_rules',
        'ibs_cbs',
        'ibs_cbs_scoped_rules',
        'state_rules',
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['errors'] !== []) {
            return [
                'valid' => false,
                'errors' => $resolved['errors'],
                'payload' => $resolved['payload'],
            ];
        }

        $payload = $resolved['payload'];
        $request = new StoreTaxGroupRequest;
        $validator = Validator::make($payload, $request->rules(), $request->messages());

        if ($validator->fails()) {
            return [
                'valid' => false,
                'errors' => collect($validator->errors()->all())->values()->all(),
                'payload' => $payload,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'payload' => $validator->validated(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForUpdate(array $payload): array
    {
        $payload = $this->applyDefaults($payload, partial: true);
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['errors'] !== []) {
            return [
                'valid' => false,
                'errors' => $resolved['errors'],
                'payload' => $resolved['payload'],
            ];
        }

        $payload = $resolved['payload'];
        $request = new UpdateTaxGroupRequest;
        $rules = collect($request->rules())->map(function ($rule, $key) {
            if ($key === 'name') {
                return ['sometimes', 'required', 'string', 'max:255'];
            }

            if (is_array($rule)) {
                return array_merge(['sometimes'], $rule);
            }

            return ['sometimes', $rule];
        })->all();

        $validator = Validator::make($payload, $rules, $request->messages());

        if ($validator->fails()) {
            return [
                'valid' => false,
                'errors' => collect($validator->errors()->all())->values()->all(),
                'payload' => $payload,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'payload' => $validator->validated(),
        ];
    }

    /**
     * @param  array<string, mixed>  $rulesPayload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateRules(array $rulesPayload): array
    {
        $resolved = $this->lookupResolver->resolve($rulesPayload);

        if ($resolved['errors'] !== []) {
            return [
                'valid' => false,
                'errors' => $resolved['errors'],
                'payload' => $resolved['payload'],
            ];
        }

        $rulesPayload = $resolved['payload'];

        $request = new StoreTaxGroupRequest;
        $rules = collect($request->rules())
            ->only(self::RULE_KEYS)
            ->all();

        $validator = Validator::make($rulesPayload, $rules, $request->messages());

        if ($validator->fails()) {
            return [
                'valid' => false,
                'errors' => collect($validator->errors()->all())->values()->all(),
                'payload' => $rulesPayload,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'payload' => collect($validator->validated())->only(array_keys($rules))->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    public function previewRows(array $payload): array
    {
        $rows = [];

        foreach ([
            'name' => 'Nome',
            'description' => 'Descrição',
            'is_default' => 'Padrão',
            'active' => 'Ativo',
        ] as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if (is_bool($value)) {
                $value = $value ? 'Sim' : 'Não';
            }

            $rows[] = [
                'label' => $label,
                'value' => $value,
                'source' => 'usuario',
            ];
        }

        if (isset($payload['icms']) && is_array($payload['icms'])) {
            $icms = $payload['icms'];

            if (isset($icms['cst'])) {
                $rows[] = ['label' => 'ICMS CST', 'value' => $icms['cst'], 'source' => 'usuario'];
            }

            if (isset($icms['rate_percent'])) {
                $rows[] = ['label' => 'ICMS alíquota', 'value' => $icms['rate_percent'].'%', 'source' => 'usuario'];
            }
        }

        if (isset($payload['state_rules']) && is_array($payload['state_rules'])) {
            $rows[] = [
                'label' => 'Regras por UF',
                'value' => count($payload['state_rules']).' estado(s)',
                'source' => 'usuario',
            ];
        }

        $rows = array_merge($rows, $this->previewScopedRulesSummary($payload));

        $rows = array_merge($rows, $this->previewTaxRuleBlock('IPI', $payload['ipi'] ?? null));
        $rows = array_merge($rows, $this->previewTaxRuleBlock('PIS', $payload['pis'] ?? null));
        $rows = array_merge($rows, $this->previewTaxRuleBlock('COFINS', $payload['cofins'] ?? null));

        if (isset($payload['ibs_cbs']) && is_array($payload['ibs_cbs'])) {
            $rows = array_merge($rows, $this->previewIbsCbsRows($payload['ibs_cbs'], null));
        }

        return $rows;
    }

    /**
     * Preview enriquecido para card RN-IA-02 (regras only), com grupo e antes → depois.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    public function previewRulesApproval(array $payload, ?string $taxGroupId = null): array
    {
        $group = is_string($taxGroupId) && Str::isUuid($taxGroupId)
            ? TaxGroup::query()->with('ibsCbsRule')->find($taxGroupId)
            : null;

        $rows = [];

        if ($group) {
            $rows[] = [
                'label' => 'Grupo tributário',
                'value' => $group->name,
                'source' => 'cadastro',
            ];
        }

        if (isset($payload['icms']) && is_array($payload['icms'])) {
            $rows = array_merge($rows, $this->previewRows(['icms' => $payload['icms']]));
        }

        if (isset($payload['ibs_cbs']) && is_array($payload['ibs_cbs'])) {
            $rows = array_merge($rows, $this->previewIbsCbsRows($payload['ibs_cbs'], $group?->ibsCbsRule));
        }

        $rows = array_merge($rows, $this->previewTaxRuleBlock('IPI', $payload['ipi'] ?? null));
        $rows = array_merge($rows, $this->previewTaxRuleBlock('PIS', $payload['pis'] ?? null));
        $rows = array_merge($rows, $this->previewTaxRuleBlock('COFINS', $payload['cofins'] ?? null));

        if (isset($payload['state_rules']) && is_array($payload['state_rules'])) {
            $rows[] = [
                'label' => 'Regras ICMS por UF',
                'value' => count($payload['state_rules']).' estado(s) alterado(s)',
                'source' => 'assistente',
            ];
        }

        $rows = array_merge($rows, $this->previewScopedRulesSummary($payload, detailed: true));

        if ($rows === [] && $payload !== []) {
            $rows[] = [
                'label' => 'Alterações propostas',
                'value' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                'source' => 'assistente',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $ibs
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    private function previewIbsCbsRows(array $ibs, ?TaxGroupIbsCbsRule $current): array
    {
        $labels = [
            'cst_code' => 'CST IBS/CBS',
            'class_trib_code' => 'cClassTrib',
            'cbs_rate' => 'Alíquota CBS',
            'ibs_state_rate' => 'Alíquota IBS (UF)',
            'ibs_municipal_rate' => 'Alíquota IBS (municipal)',
            'cst_reg' => 'CST regular (gTribRegular)',
            'class_trib_reg' => 'cClassTrib regular',
        ];

        $rows = [];

        foreach ($labels as $key => $label) {
            if (! array_key_exists($key, $ibs)) {
                continue;
            }

            $newValue = $ibs[$key];
            $oldValue = $current?->{$key};
            $rows[] = [
                'label' => $label,
                'value' => $this->formatRuleChange($key, $oldValue, $newValue),
                'source' => 'assistente',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $block
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    private function previewTaxRuleBlock(string $prefix, ?array $block): array
    {
        if (! is_array($block) || $block === []) {
            return [];
        }

        $rows = [];

        if (isset($block['cst'])) {
            $rows[] = ['label' => "{$prefix} CST", 'value' => $block['cst'], 'source' => 'assistente'];
        }

        if (isset($block['rate_percent'])) {
            $rows[] = ['label' => "{$prefix} alíquota", 'value' => $block['rate_percent'].'%', 'source' => 'assistente'];
        }

        return $rows;
    }

    private function formatRuleChange(string $key, mixed $old, mixed $new): string
    {
        $format = fn (mixed $value) => str_contains($key, 'rate')
            ? number_format((float) $value, 4, ',', '.').'%'
            : (string) $value;

        if ($old !== null && $old !== '' && (string) $old !== (string) $new) {
            return $format($old).' → '.$format($new);
        }

        return $format($new);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyDefaults(array $payload, bool $partial = false): array
    {
        if (! $partial && ! array_key_exists('active', $payload)) {
            $payload['active'] = true;
        }

        if (! $partial && ! array_key_exists('is_default', $payload)) {
            $payload['is_default'] = false;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    private function previewScopedRulesSummary(array $payload, bool $detailed = false): array
    {
        $rows = [];
        $labels = [
            'icms_scoped_rules' => 'ICMS por filial/natureza',
            'ipi_scoped_rules' => 'IPI por filial/natureza',
            'pis_scoped_rules' => 'PIS por filial/natureza',
            'cofins_scoped_rules' => 'COFINS por filial/natureza',
            'ibs_cbs_scoped_rules' => 'IBS/CBS por filial/natureza',
        ];

        foreach ($labels as $key => $label) {
            if (! isset($payload[$key]) || ! is_array($payload[$key]) || $payload[$key] === []) {
                continue;
            }

            if (! $detailed) {
                $rows[] = [
                    'label' => $label,
                    'value' => count($payload[$key]).' configuração(ões)',
                    'source' => 'usuario',
                ];

                continue;
            }

            foreach ($payload[$key] as $index => $row) {
                $rows[] = [
                    'label' => "{$label} #".($index + 1),
                    'value' => $this->formatScopedRow($row),
                    'source' => 'assistente',
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function formatScopedRow(array $row): string
    {
        $parts = [];

        if (! empty($row['branch_id'])) {
            $name = Branch::query()->whereKey($row['branch_id'])->value('name');
            $parts[] = 'Filial: '.($name ?? $row['branch_id']);
        } elseif (! empty($row['branch_name'])) {
            $parts[] = 'Filial: '.$row['branch_name'];
        } else {
            $parts[] = 'Filial: todas';
        }

        $natureIds = $row['operation_nature_ids'] ?? [];
        if ($natureIds !== []) {
            $names = OperationNature::query()->whereIn('id', $natureIds)->pluck('name')->all();
            $parts[] = 'Naturezas: '.implode(', ', $names);
        } elseif (! empty($row['operation_nature_names'])) {
            $parts[] = 'Naturezas: '.implode(', ', (array) $row['operation_nature_names']);
        } else {
            $parts[] = 'Naturezas: todas';
        }

        if (isset($row['rate_percent'])) {
            $parts[] = 'Alíquota: '.$row['rate_percent'].'%';
        }

        if (isset($row['cst'])) {
            $parts[] = 'CST: '.$row['cst'];
        }

        if (isset($row['state_code'])) {
            $parts[] = 'UF: '.$row['state_code'];
        }

        return implode(' · ', $parts);
    }
}
