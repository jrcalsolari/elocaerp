<?php

namespace App\Support\Form;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Support\Partner\PartnerRoleFieldSchema;

final class FormRequiredFieldCatalog
{
    /** @var array<string, array{label: string, group: string}> */
    private const PARTNER_FIELD_META = [
        'type' => ['label' => 'Tipo', 'group' => 'dados'],
        'status' => ['label' => 'Situação', 'group' => 'dados'],
        'legal_name' => ['label' => 'Nome / Razão social', 'group' => 'dados'],
        'trade_name' => ['label' => 'Nome fantasia', 'group' => 'dados'],
        'document' => ['label' => 'CPF / CNPJ', 'group' => 'dados'],
        'foreign_document' => ['label' => 'Documento estrangeiro', 'group' => 'dados'],
        'identity_document' => ['label' => 'RG / Identidade', 'group' => 'dados'],
        'birth_date' => ['label' => 'Data de nascimento', 'group' => 'dados'],
        'state_registration' => ['label' => 'Inscrição estadual', 'group' => 'dados'],
        'municipal_registration' => ['label' => 'Inscrição municipal', 'group' => 'dados'],
        'icms_taxpayer_type' => ['label' => 'Contribuinte de ICMS', 'group' => 'dados'],
        'email' => ['label' => 'E-mail', 'group' => 'dados'],
        'phone' => ['label' => 'Telefone', 'group' => 'dados'],
        'phone_2' => ['label' => 'Telefone 2', 'group' => 'dados'],
        'whatsapp' => ['label' => 'WhatsApp', 'group' => 'dados'],
        'whatsapp_country_code' => ['label' => 'DDI WhatsApp', 'group' => 'dados'],
        'website' => ['label' => 'Site', 'group' => 'dados'],
        'partner_origin_id' => ['label' => 'Origem', 'group' => 'dados'],
        'partner_classification_id' => ['label' => 'Classificação', 'group' => 'dados'],
        'commercial_responsible_id' => ['label' => 'Responsável comercial', 'group' => 'financeiro'],
        'credit_limit' => ['label' => 'Limite de crédito', 'group' => 'financeiro'],
        'allow_credit_exceed' => ['label' => 'Permitir ultrapassar limite', 'group' => 'financeiro'],
        'ind_ie_dest' => ['label' => 'Indicador IE destinatário', 'group' => 'fiscal'],
        'ind_final' => ['label' => 'Consumidor final', 'group' => 'fiscal'],
        'withholds_iss' => ['label' => 'Retém ISS', 'group' => 'fiscal'],
        'is_simples_nacional' => ['label' => 'Simples Nacional', 'group' => 'fiscal'],
        'is_ibscbs_taxpayer' => ['label' => 'Contribuinte IBS/CBS', 'group' => 'fiscal'],
        'legal_nature_code' => ['label' => 'Código natureza jurídica', 'group' => 'fiscal'],
        'legal_nature_label' => ['label' => 'Natureza jurídica', 'group' => 'fiscal'],
        'tp_ente_gov' => ['label' => 'Tipo ente governamental', 'group' => 'fiscal'],
        'is_public_law' => ['label' => 'Administração pública', 'group' => 'fiscal'],
        'is_public_company' => ['label' => 'Empresa pública', 'group' => 'fiscal'],
        'nif' => ['label' => 'NIF', 'group' => 'fiscal'],
        'c_nao_nif' => ['label' => 'Motivo ausência NIF', 'group' => 'fiscal'],
        'suframa' => ['label' => 'SUFRAMA', 'group' => 'fiscal'],
        'public_notes' => ['label' => 'Observações públicas', 'group' => 'observacoes'],
        'internal_notes' => ['label' => 'Observações internas', 'group' => 'observacoes'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const PRODUCT_FIELD_META = [
        'name' => ['label' => 'Nome', 'group' => 'dados'],
        'category_id' => ['label' => 'Grupo / Categoria', 'group' => 'dados'],
        'sku' => ['label' => 'Código / SKU', 'group' => 'dados'],
        'gtin' => ['label' => 'EAN / GTIN', 'group' => 'dados'],
        'unit' => ['label' => 'Unidade', 'group' => 'dados'],
        'sale_unit' => ['label' => 'Unidade de venda', 'group' => 'dados'],
        'unit_conversion_factor' => ['label' => 'Fator de conversão', 'group' => 'dados'],
        'control_mode' => ['label' => 'Modo de controle', 'group' => 'dados'],
        'status' => ['label' => 'Situação', 'group' => 'detalhes'],
        'commission_percent' => ['label' => 'Comissão (%)', 'group' => 'detalhes'],
        'description' => ['label' => 'Descrição', 'group' => 'detalhes'],
        'weight' => ['label' => 'Peso (kg)', 'group' => 'detalhes'],
        'height' => ['label' => 'Altura (cm)', 'group' => 'detalhes'],
        'width' => ['label' => 'Largura (cm)', 'group' => 'detalhes'],
        'length' => ['label' => 'Comprimento (cm)', 'group' => 'detalhes'],
        'cost_price' => ['label' => 'Preço de custo', 'group' => 'valores'],
        'accessory_cost' => ['label' => 'Custo acessório', 'group' => 'valores'],
        'other_costs' => ['label' => 'Outros custos', 'group' => 'valores'],
        'sale_price' => ['label' => 'Preço de venda', 'group' => 'valores'],
        'stock_min' => ['label' => 'Estoque mínimo', 'group' => 'estoque'],
        'stock_max' => ['label' => 'Estoque máximo', 'group' => 'estoque'],
        'ncm_id' => ['label' => 'NCM', 'group' => 'fiscal'],
        'cest' => ['label' => 'CEST', 'group' => 'fiscal'],
        'origin' => ['label' => 'Origem', 'group' => 'fiscal'],
        'fci' => ['label' => 'FCI', 'group' => 'fiscal'],
        'tax_benefit_code' => ['label' => 'Código benefício fiscal', 'group' => 'fiscal'],
        'default_tax_group_id' => ['label' => 'Grupo tributário', 'group' => 'fiscal'],
    ];

    /** @var array<string, string> */
    private const GROUP_LABELS = [
        'dados' => 'Dados gerais',
        'detalhes' => 'Detalhes',
        'valores' => 'Valores',
        'estoque' => 'Estoque',
        'fiscal' => 'Fiscal',
        'financeiro' => 'Financeiro',
        'observacoes' => 'Observações',
        'lancamento' => 'Lançamento',
        'datas' => 'Datas',
        'identificacao' => 'Identificação',
        'aquisicao' => 'Aquisição',
        'localizacao' => 'Localização',
        'itens' => 'Itens',
        'entrega' => 'Entrega',
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const COMMERCIAL_DOCUMENT_FIELD_META = [
        'partner_id' => ['label' => 'Cliente / Fornecedor', 'group' => 'dados'],
        'branch_id' => ['label' => 'Filial', 'group' => 'dados'],
        'warehouse_id' => ['label' => 'Depósito', 'group' => 'dados'],
        'price_table_id' => ['label' => 'Tabela de preço', 'group' => 'dados'],
        'salesperson_id' => ['label' => 'Vendedor / Representante', 'group' => 'dados'],
        'sales_channel_id' => ['label' => 'Canal de venda', 'group' => 'dados'],
        'issue_date' => ['label' => 'Data de emissão', 'group' => 'datas'],
        'start_date' => ['label' => 'Data início', 'group' => 'datas'],
        'end_date' => ['label' => 'Data fim', 'group' => 'datas'],
        'valid_until' => ['label' => 'Validade', 'group' => 'datas'],
        'payment_method_id' => ['label' => 'Forma de pagamento', 'group' => 'financeiro'],
        'billing_frequency' => ['label' => 'Periodicidade de faturamento', 'group' => 'financeiro'],
        'payment_terms' => ['label' => 'Condição de pagamento', 'group' => 'financeiro'],
        'installments_count' => ['label' => 'Parcelas', 'group' => 'financeiro'],
        'discount' => ['label' => 'Desconto', 'group' => 'financeiro'],
        'carrier_id' => ['label' => 'Transportadora', 'group' => 'entrega'],
        'delivery_scheduled_date' => ['label' => 'Data de entrega', 'group' => 'entrega'],
        'freight_amount' => ['label' => 'Frete', 'group' => 'entrega'],
        'notes' => ['label' => 'Observações', 'group' => 'observacoes'],
        'internal_notes' => ['label' => 'Observações internas', 'group' => 'observacoes'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const SHIPMENT_FIELD_META = [
        'commercial_document_id' => ['label' => 'Documento vinculado', 'group' => 'dados'],
        'branch_id' => ['label' => 'Filial', 'group' => 'dados'],
        'warehouse_id' => ['label' => 'Depósito', 'group' => 'dados'],
        'carrier_id' => ['label' => 'Transportadora', 'group' => 'dados'],
        'scheduled_date' => ['label' => 'Data prevista', 'group' => 'datas'],
        'notes' => ['label' => 'Observações', 'group' => 'observacoes'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const STOCK_RETURN_FIELD_META = [
        'commercial_document_id' => ['label' => 'Locação / documento', 'group' => 'dados'],
        'shipment_id' => ['label' => 'Envio vinculado', 'group' => 'dados'],
        'warehouse_id' => ['label' => 'Depósito de recebimento', 'group' => 'dados'],
        'returned_at' => ['label' => 'Data do retorno', 'group' => 'datas'],
        'notes' => ['label' => 'Observações', 'group' => 'observacoes'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const INSPECTION_FIELD_META = [
        'return_id' => ['label' => 'Retorno vinculado', 'group' => 'dados'],
        'asset_id' => ['label' => 'Bem seriado', 'group' => 'dados'],
        'inspected_at' => ['label' => 'Data da vistoria', 'group' => 'datas'],
        'notes' => ['label' => 'Observações', 'group' => 'observacoes'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const TICKET_FIELD_META = [
        'branch_id' => ['label' => 'Filial', 'group' => 'dados'],
        'partner_id' => ['label' => 'Cliente', 'group' => 'dados'],
        'subject' => ['label' => 'Assunto', 'group' => 'dados'],
        'description' => ['label' => 'Descrição', 'group' => 'dados'],
        'category' => ['label' => 'Categoria', 'group' => 'dados'],
        'priority' => ['label' => 'Prioridade', 'group' => 'dados'],
        'channel' => ['label' => 'Canal', 'group' => 'dados'],
        'assigned_to' => ['label' => 'Responsável', 'group' => 'dados'],
        'asset_id' => ['label' => 'Bem / equipamento', 'group' => 'dados'],
        'product_id' => ['label' => 'Produto', 'group' => 'dados'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const ASSET_FIELD_META = [
        'asset_type_id' => ['label' => 'Tipo de bem', 'group' => 'identificacao'],
        'serial_number' => ['label' => 'Nº série', 'group' => 'identificacao'],
        'asset_tag' => ['label' => 'Patrimônio', 'group' => 'identificacao'],
        'manufacturer' => ['label' => 'Fabricante', 'group' => 'identificacao'],
        'model' => ['label' => 'Modelo', 'group' => 'identificacao'],
        'manufactured_year' => ['label' => 'Ano fabricação', 'group' => 'identificacao'],
        'purchased_at' => ['label' => 'Data compra', 'group' => 'aquisicao'],
        'purchase_value' => ['label' => 'Valor aquisição', 'group' => 'aquisicao'],
        'entry_invoice' => ['label' => 'NF entrada', 'group' => 'aquisicao'],
        'in_service_at' => ['label' => 'Início uso', 'group' => 'aquisicao'],
        'warranty_months' => ['label' => 'Garantia (meses)', 'group' => 'aquisicao'],
        'warranty_until' => ['label' => 'Garantia até', 'group' => 'aquisicao'],
        'indemnity_value' => ['label' => 'Indenização', 'group' => 'aquisicao'],
        'condition' => ['label' => 'Conservação', 'group' => 'aquisicao'],
        'warehouse_id' => ['label' => 'Depósito', 'group' => 'localizacao'],
        'branch_id' => ['label' => 'Filial', 'group' => 'localizacao'],
        'location_notes' => ['label' => 'Local físico', 'group' => 'localizacao'],
        'notes' => ['label' => 'Observações', 'group' => 'localizacao'],
    ];

    /** @var array<string, array{label: string, group: string}> */
    private const FINANCIAL_TITLE_FIELD_META = [
        'type' => ['label' => 'Tipo', 'group' => 'lancamento'],
        'description' => ['label' => 'Descrição', 'group' => 'lancamento'],
        'partner_id' => ['label' => 'Parceiro', 'group' => 'lancamento'],
        'commercial_document_id' => ['label' => 'Documento comercial', 'group' => 'lancamento'],
        'cost_center_id' => ['label' => 'Centro de custo', 'group' => 'lancamento'],
        'chart_of_account_id' => ['label' => 'Plano de contas', 'group' => 'lancamento'],
        'payment_method_id' => ['label' => 'Forma de pagamento', 'group' => 'lancamento'],
        'amount' => ['label' => 'Valor', 'group' => 'valores'],
        'gross_amount' => ['label' => 'Valor bruto', 'group' => 'valores'],
        'withholding_amount' => ['label' => 'Retenções', 'group' => 'valores'],
        'interest_amount' => ['label' => 'Juros', 'group' => 'valores'],
        'discount_amount' => ['label' => 'Desconto', 'group' => 'valores'],
        'issue_date' => ['label' => 'Emissão', 'group' => 'datas'],
        'due_date' => ['label' => 'Vencimento', 'group' => 'datas'],
        'competence_date' => ['label' => 'Competência', 'group' => 'datas'],
        'notes' => ['label' => 'Observações', 'group' => 'observacoes'],
    ];

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    public function fieldsFor(EntityType $entity, FormRequiredScope $scope): array
    {
        return match ($entity) {
            EntityType::Partner => $this->partnerFields($scope),
            EntityType::Product => $this->productFields(),
            EntityType::Asset => $this->assetFields(),
            EntityType::FinancialTitle => $this->financialTitleFields(),
            EntityType::CommercialDocument => $this->commercialDocumentFields(),
            EntityType::Shipment => $this->shipmentFields(),
            EntityType::StockReturn => $this->stockReturnFields(),
            EntityType::Inspection => $this->inspectionFields(),
            EntityType::Ticket => $this->ticketFields(),
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public function configurableKeys(EntityType $entity, FormRequiredScope $scope): array
    {
        return collect($this->fieldsFor($entity, $scope))
            ->filter(fn (array $field) => $field['lock'] === 'none')
            ->pluck('key')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function systemRequiredKeys(EntityType $entity, FormRequiredScope $scope): array
    {
        return collect($this->fieldsFor($entity, $scope))
            ->filter(fn (array $field) => in_array($field['lock'], ['always', 'conditional'], true))
            ->pluck('key')
            ->values()
            ->all();
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function partnerFields(FormRequiredScope $scope): array
    {
        $role = $scope === FormRequiredScope::Generic
            ? null
            : PartnerRoleKind::from($scope->value);

        $validationRules = $role
            ? PartnerRoleFieldSchema::validationRules($role)
            : $this->genericPartnerValidationRules();

        $fields = [];

        foreach (self::PARTNER_FIELD_META as $key => $meta) {
            if ($role && ! PartnerRoleFieldSchema::showsField($role, $key)) {
                continue;
            }

            $lock = $this->resolveLock($key, $validationRules);

            if ($lock['lock'] === 'prohibited') {
                continue;
            }

            $fields[] = [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
                'groupLabel' => self::GROUP_LABELS[$meta['group']] ?? $meta['group'],
                'lock' => $lock['lock'],
                'lockHint' => $lock['lockHint'],
            ];
        }

        return $fields;
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function productFields(): array
    {
        $fields = [];

        foreach (self::PRODUCT_FIELD_META as $key => $meta) {
            $lock = match ($key) {
                'name', 'control_mode' => [
                    'lock' => 'always',
                    'lockHint' => 'Obrigatório pelo sistema',
                ],
                default => [
                    'lock' => 'none',
                    'lockHint' => null,
                ],
            };

            $fields[] = [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
                'groupLabel' => self::GROUP_LABELS[$meta['group']] ?? $meta['group'],
                'lock' => $lock['lock'],
                'lockHint' => $lock['lockHint'],
            ];
        }

        return $fields;
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function assetFields(): array
    {
        $fields = [];

        foreach (self::ASSET_FIELD_META as $key => $meta) {
            $lock = match ($key) {
                'asset_type_id', 'serial_number' => [
                    'lock' => 'always',
                    'lockHint' => 'Obrigatório pelo sistema',
                ],
                default => [
                    'lock' => 'none',
                    'lockHint' => null,
                ],
            };

            $fields[] = [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
                'groupLabel' => self::GROUP_LABELS[$meta['group']] ?? $meta['group'],
                'lock' => $lock['lock'],
                'lockHint' => $lock['lockHint'],
            ];
        }

        return $fields;
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function financialTitleFields(): array
    {
        $fields = [];

        foreach (self::FINANCIAL_TITLE_FIELD_META as $key => $meta) {
            $lock = match ($key) {
                'amount', 'due_date' => [
                    'lock' => 'always',
                    'lockHint' => 'Obrigatório pelo sistema',
                ],
                'type' => [
                    'lock' => 'always',
                    'lockHint' => 'Obrigatório na criação',
                ],
                default => [
                    'lock' => 'none',
                    'lockHint' => null,
                ],
            };

            $fields[] = [
                'key' => $key,
                'label' => $meta['label'],
                'group' => $meta['group'],
                'groupLabel' => self::GROUP_LABELS[$meta['group']] ?? $meta['group'],
                'lock' => $lock['lock'],
                'lockHint' => $lock['lockHint'],
            ];
        }

        return $fields;
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function commercialDocumentFields(): array
    {
        return $this->buildFieldsFromMeta(self::COMMERCIAL_DOCUMENT_FIELD_META, []);
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function shipmentFields(): array
    {
        return $this->buildFieldsFromMeta(self::SHIPMENT_FIELD_META, []);
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function stockReturnFields(): array
    {
        return $this->buildFieldsFromMeta(self::STOCK_RETURN_FIELD_META, []);
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function inspectionFields(): array
    {
        return $this->buildFieldsFromMeta(self::INSPECTION_FIELD_META, []);
    }

    /**
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function ticketFields(): array
    {
        return $this->buildFieldsFromMeta(self::TICKET_FIELD_META, [
            'branch_id' => ['lock' => 'always', 'lockHint' => 'Obrigatório pelo sistema'],
            'partner_id' => ['lock' => 'always', 'lockHint' => 'Obrigatório pelo sistema'],
            'subject' => ['lock' => 'always', 'lockHint' => 'Obrigatório pelo sistema'],
        ]);
    }

    /**
     * @param  array<string, array{label: string, group: string}>  $meta
     * @param  array<string, array{lock: string, lockHint: ?string}>  $systemLocks
     * @return list<array{key: string, label: string, group: string, groupLabel: string, lock: string, lockHint: ?string}>
     */
    private function buildFieldsFromMeta(array $meta, array $systemLocks): array
    {
        $fields = [];

        foreach ($meta as $key => $fieldMeta) {
            $lock = $systemLocks[$key] ?? ['lock' => 'none', 'lockHint' => null];

            $fields[] = [
                'key' => $key,
                'label' => $fieldMeta['label'],
                'group' => $fieldMeta['group'],
                'groupLabel' => self::GROUP_LABELS[$fieldMeta['group']] ?? $fieldMeta['group'],
                'lock' => $lock['lock'],
                'lockHint' => $lock['lockHint'],
            ];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function genericPartnerValidationRules(): array
    {
        return [
            'type' => ['required'],
            'name' => ['required'],
            'legal_name' => ['nullable'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validationRules
     * @return array{lock: string, lockHint: ?string}
     */
    private function resolveLock(string $fieldKey, array $validationRules): array
    {
        if ($fieldKey === 'legal_name') {
            return [
                'lock' => 'always',
                'lockHint' => 'Obrigatório pelo sistema',
            ];
        }

        if (! isset($validationRules[$fieldKey])) {
            return ['lock' => 'none', 'lockHint' => null];
        }

        $rules = $validationRules[$fieldKey];
        if (! is_array($rules)) {
            $rules = [$rules];
        }

        foreach ($rules as $rule) {
            if ($rule === 'prohibited') {
                return ['lock' => 'prohibited', 'lockHint' => null];
            }

            if ($rule === 'required') {
                return [
                    'lock' => 'always',
                    'lockHint' => 'Obrigatório pelo sistema',
                ];
            }

            if (is_string($rule) && str_starts_with($rule, 'required_')) {
                return [
                    'lock' => 'conditional',
                    'lockHint' => $this->hintForConditionalRule($rule),
                ];
            }
        }

        return ['lock' => 'none', 'lockHint' => null];
    }

    private function hintForConditionalRule(string $rule): string
    {
        return match ($rule) {
            'required_if:type,pj' => 'Obrigatório se pessoa jurídica',
            'required_if:type,foreign' => 'Obrigatório se estrangeiro',
            'required_unless:type,foreign' => 'Obrigatório exceto estrangeiro',
            default => 'Obrigatório conforme regra do sistema',
        };
    }
}
