<?php

namespace App\Support\Form;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Enums\PartnerType;
use App\Support\Partner\PartnerRoleFieldSchema;

final class FormFieldDefaultCatalog
{
    /** @var list<string> */
    private const PARTNER_EXCLUDED_KEYS = [
        'legal_name', 'trade_name', 'document', 'foreign_document', 'identity_document', 'birth_date',
        'state_registration', 'municipal_registration', 'email', 'phone', 'phone_2', 'whatsapp',
        'whatsapp_country_code', 'website', 'name', 'nif', 'c_nao_nif',
        'contacts', 'addresses', 'bank_accounts', 'custom_fields',
        'is_lead', 'is_client', 'is_supplier', 'is_carrier', 'is_employee', 'is_representative',
    ];

    /**
     * @var array<string, array{label: string, group: string, input: string, lookup?: string, enumOptions?: list<array{value: string, label: string}>, audience?: string}>
     */
    private const PARTNER_FIELD_DEFS = [
        'type' => ['label' => 'Tipo (inicial)', 'group' => 'dados', 'input' => 'enum', 'enumOptions' => [], 'audience' => '*'],
        'status' => ['label' => 'Situação', 'group' => 'dados', 'input' => 'lookup', 'lookup' => 'partner_status'],
        'partner_origin_id' => ['label' => 'Origem', 'group' => 'dados', 'input' => 'lookup', 'lookup' => 'partner_origins'],
        'partner_classification_id' => ['label' => 'Classificação', 'group' => 'dados', 'input' => 'lookup', 'lookup' => 'partner_classifications'],
        'commercial_responsible_id' => ['label' => 'Responsável comercial', 'group' => 'financeiro', 'input' => 'lookup', 'lookup' => 'commercial_responsibles'],
        'credit_limit' => ['label' => 'Limite de crédito', 'group' => 'financeiro', 'input' => 'decimal'],
        'allow_credit_exceed' => ['label' => 'Permitir ultrapassar limite', 'group' => 'financeiro', 'input' => 'boolean'],
        'icms_taxpayer_type' => ['label' => 'Contribuinte de ICMS', 'group' => 'fiscal', 'input' => 'enum', 'enumOptions' => [
            ['value' => 'contribuinte', 'label' => 'Contribuinte de ICMS'],
            ['value' => 'isento', 'label' => 'Isento'],
            ['value' => 'nao_contribuinte', 'label' => 'Não contribuinte'],
        ]],
        'ind_ie_dest' => ['label' => 'Indicador IE destinatário', 'group' => 'fiscal', 'input' => 'enum', 'enumOptions' => [
            ['value' => '1', 'label' => '1 - Contribuinte ICMS (informar IE)'],
            ['value' => '2', 'label' => '2 - Contribuinte isento de IE'],
            ['value' => '9', 'label' => '9 - Não contribuinte'],
        ]],
        'ind_final' => ['label' => 'Consumidor final', 'group' => 'fiscal', 'input' => 'boolean'],
        'withholds_iss' => ['label' => 'Retém ISS', 'group' => 'fiscal', 'input' => 'boolean'],
        'is_simples_nacional' => ['label' => 'Simples Nacional', 'group' => 'fiscal', 'input' => 'boolean'],
        'is_ibscbs_taxpayer' => ['label' => 'Contribuinte IBS/CBS', 'group' => 'fiscal', 'input' => 'boolean'],
        'tp_ente_gov' => ['label' => 'Tipo ente governamental', 'group' => 'fiscal', 'input' => 'enum', 'enumOptions' => [
            ['value' => '1', 'label' => '1 - União'],
            ['value' => '2', 'label' => '2 - Estado'],
            ['value' => '3', 'label' => '3 - Distrito Federal'],
            ['value' => '4', 'label' => '4 - Município'],
        ]],
        'is_public_law' => ['label' => 'Administração pública', 'group' => 'fiscal', 'input' => 'boolean'],
        'is_public_company' => ['label' => 'Empresa pública', 'group' => 'fiscal', 'input' => 'boolean'],
        'legal_nature_code' => ['label' => 'Código natureza jurídica', 'group' => 'fiscal', 'input' => 'text'],
        'legal_nature_label' => ['label' => 'Natureza jurídica', 'group' => 'fiscal', 'input' => 'text'],
        'suframa' => ['label' => 'SUFRAMA', 'group' => 'fiscal', 'input' => 'text'],
        'public_notes' => ['label' => 'Observações públicas', 'group' => 'observacoes', 'input' => 'text'],
        'internal_notes' => ['label' => 'Observações internas', 'group' => 'observacoes', 'input' => 'text'],
    ];

    /** @var array<string, string> */
    private const GROUP_LABELS = [
        'dados' => 'Dados',
        'financeiro' => 'Financeiro',
        'fiscal' => 'Fiscal',
        'observacoes' => 'Observações',
    ];

    public function __construct(
        private readonly FormFieldDefaultLookupRegistry $lookups,
    ) {}

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, input: string, lookup: ?string, enumOptions: list<array{value: string, label: string}>, audienceMode: string, audiences: list<array{value: string, label: string}>}>
     */
    public function fieldsFor(EntityType $entity, FormRequiredScope $scope): array
    {
        return match ($entity) {
            EntityType::Partner => $this->partnerFields($scope),
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public function fieldKeys(EntityType $entity, FormRequiredScope $scope): array
    {
        return collect($this->fieldsFor($entity, $scope))
            ->pluck('key')
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function audiencesFor(EntityType $entity, FormRequiredScope $scope): array
    {
        if ($entity !== EntityType::Partner) {
            return [];
        }

        $allowed = $this->allowedPartnerTypeValues($scope);

        return collect($allowed)
            ->map(fn (string $value) => [
                'value' => $value,
                'label' => PartnerType::from($value)->label(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function allowedPartnerTypeValues(FormRequiredScope $scope): array
    {
        if ($scope === FormRequiredScope::Generic) {
            return array_map(fn (PartnerType $type) => $type->value, PartnerType::cases());
        }

        $role = PartnerRoleKind::from($scope->value);

        return PartnerRoleFieldSchema::for($role)['allowedTypes'];
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, input: string, lookup: ?string, enumOptions: list<array{value: string, label: string}>, audienceMode: string, audiences: list<array{value: string, label: string}>}>
     */
    private function partnerFields(FormRequiredScope $scope): array
    {
        $role = $scope === FormRequiredScope::Generic
            ? null
            : PartnerRoleKind::from($scope->value);

        $audiences = $this->audiencesFor(EntityType::Partner, $scope);
        $typeOptions = collect($audiences)
            ->map(fn (array $row) => ['value' => $row['value'], 'label' => $row['label']])
            ->values()
            ->all();

        $fields = [];

        foreach (self::PARTNER_FIELD_DEFS as $key => $def) {
            if (in_array($key, self::PARTNER_EXCLUDED_KEYS, true)) {
                continue;
            }

            if ($role && ! PartnerRoleFieldSchema::showsField($role, $key)) {
                continue;
            }

            $enumOptions = $def['enumOptions'] ?? [];
            if ($key === 'type') {
                $enumOptions = $typeOptions;
            }

            $fields[] = [
                'key' => $key,
                'label' => $def['label'],
                'group' => $def['group'],
                'groupLabel' => self::GROUP_LABELS[$def['group']] ?? $def['group'],
                'input' => $def['input'],
                'lookup' => $def['lookup'] ?? null,
                'enumOptions' => $enumOptions,
                'audienceMode' => ($def['audience'] ?? null) === '*' ? 'global' : 'per_type',
                'audiences' => ($def['audience'] ?? null) === '*' ? [] : $audiences,
            ];
        }

        return $fields;
    }

    public function isValidEnumValue(string $fieldKey, mixed $value, EntityType $entity, FormRequiredScope $scope): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        $field = collect($this->fieldsFor($entity, $scope))->firstWhere('key', $fieldKey);
        if ($field === null) {
            return false;
        }

        if ($field['input'] === 'lookup') {
            return $this->lookups->isValidLookupValue((string) $field['lookup'], $value);
        }

        if ($field['input'] === 'enum') {
            return collect($field['enumOptions'])
                ->contains(fn (array $opt) => (string) $opt['value'] === (string) $value);
        }

        return true;
    }
}
