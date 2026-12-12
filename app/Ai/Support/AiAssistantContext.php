<?php

namespace App\Ai\Support;

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Catalog\LookupAgentCatalog;
use App\Enums\CommercialDocumentType;
use App\Enums\PartnerRoleKind;
use App\Models\Asset;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use Illuminate\Support\Str;

final class AiAssistantContext
{
    /** Tipos de registro que o painel pode informar como "registro aberto". */
    public const RECORD_ENTITY_TYPES = ['commercial_document', 'financial_title', 'partner', 'product', 'asset', 'fiscal_document', 'billing_cycle', 'field_visit', 'field_expense', 'bank_slip'];

    private const MAX_SELECTED_IDS = 200;

    /** @var array<string, bool> registros já conferidos contra o recorte de filiais do usuário */
    private array $accessibleRecords = [];

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly ?string $route = null,
        public readonly ?PartnerRoleKind $partnerRole = null,
        public readonly ?string $search = null,
        public readonly ?string $tql = null,
        public readonly array $context = [],
    ) {}

    public function contextKey(): string
    {
        if ($this->isFiscalRejectionContext()) {
            $docId = (string) ($this->context['fiscal_document_id'] ?? 'unknown');
            $agent = (string) ($this->context['selected_agent'] ?? 'fiscal-nfe-rejection');

            return 'fiscal_rejection.'.$docId.'.'.$agent;
        }

        $printLayoutId = $this->context['print_layout_id'] ?? null;

        if (is_string($printLayoutId) && $printLayoutId !== '') {
            return 'print_layouts.'.$printLayoutId;
        }

        $productLabelId = $this->context['product_label_id'] ?? null;

        if (is_string($productLabelId) && $productLabelId !== '') {
            return 'product_labels.'.$productLabelId;
        }

        if ($this->route && str_contains($this->route, 'product-labels')) {
            return 'product_labels';
        }

        if ($this->partnerRole) {
            return 'partners.'.$this->partnerRole->value;
        }

        if ($this->route && str_starts_with($this->route, 'partners.')) {
            return $this->route === 'partners.index' ? 'partners.all' : $this->route;
        }

        if ($this->isCommercialDocumentContext()) {
            return 'commercial_documents.'.$this->commercialDocumentType()?->value;
        }

        if ($this->isProductContext()) {
            return 'products';
        }

        if ($this->isServiceContext()) {
            return 'services';
        }

        if ($this->isServiceActivityContext()) {
            return 'service_activities';
        }

        if ($this->isProductUnitContext()) {
            return 'product_units';
        }

        if ($this->isPriceTableContext()) {
            return 'price_tables';
        }

        if ($this->isBranchContext()) {
            return 'branches';
        }

        if ($this->isWarehouseContext()) {
            return 'warehouses';
        }

        if ($this->isChartOfAccountContext()) {
            return 'chart_of_accounts';
        }

        if ($this->isCostCenterContext()) {
            return 'cost_centers';
        }

        if ($this->isPaymentMethodContext()) {
            return 'payment_methods';
        }

        if ($this->isFinancialAccountContext()) {
            return 'financial_accounts';
        }

        if ($this->isFinancialTitleReceivableContext()) {
            return 'financial_titles.receivable';
        }

        if ($this->isFinancialTitlePayableContext()) {
            return 'financial_titles.payable';
        }

        if ($this->isSettlementContext()) {
            return 'financial_settlements';
        }

        if ($this->isCashFlowContext()) {
            return 'financial_cash_flow';
        }

        if ($this->isActivationContext()) {
            $projectId = (string) ($this->context['activation_project_id'] ?? 'none');
            $fiscal = ($this->context['delegated_agent'] ?? null) === 'activation.fiscal' ? 'fiscal.' : '';

            return 'activation.'.$fiscal.$projectId;
        }

        if ($this->isDreContext()) {
            return 'financial_dre';
        }

        if ($this->isPdvRegisterContext()) {
            return 'pdv_registers';
        }

        if ($this->isPdvScaleContext()) {
            return 'pdv_scales';
        }

        if ($this->isStatusDefinitionContext()) {
            return 'status_definitions';
        }

        if ($this->isCustomFieldContext()) {
            return 'custom_fields';
        }

        if ($this->isPdvSettingsContext()) {
            return 'pdv_settings';
        }

        if ($this->isFormRequiredFieldContext()) {
            $entityType = $this->context['entity_type'] ?? 'generic';
            $scope = $this->context['scope'] ?? 'generic';

            return 'form_required_fields.'.$entityType.'.'.$scope;
        }

        if ($this->isTaxGroupContext()) {
            return 'tax_groups';
        }

        if ($this->isNcmContext()) {
            return 'ncms';
        }

        if ($this->isOperationNatureContext()) {
            return 'operation_natures';
        }

        if ($this->isInterstateRateContext()) {
            return 'interstate_rates';
        }

        if ($this->isContractTemplateContext()) {
            return 'contract_templates';
        }

        if ($this->isLookupContext()) {
            $definition = app(LookupAgentCatalog::class)->get((string) $this->lookupAgentKey());

            return $definition['entity_type'];
        }

        if (($specKey = app(EntitySpecCatalog::class)->keyForRoute($this->route)) !== null) {
            return 'spec.'.$specKey;
        }

        if ($this->isCockpitOverviewContext()) {
            return 'cockpit_overview';
        }

        return 'global';
    }

    /**
     * Copiloto em texto do Cockpit (surface=text). A GIA por voz usa a mesma rota sem essa marca
     * e segue no próprio fluxo, sem mudar de agente.
     */
    public function isCockpitOverviewContext(): bool
    {
        return $this->route === 'cockpit.index' && ($this->context['surface'] ?? null) === 'text';
    }

    public function screenAgentKey(): string
    {
        if ($this->isCockpitOverviewContext()) {
            return 'cockpit-overview';
        }

        if (($specKey = app(EntitySpecCatalog::class)->keyForRoute($this->route)) !== null) {
            return $specKey;
        }

        if ($this->isFiscalRejectionContext()) {
            $selected = (string) ($this->context['selected_agent'] ?? 'fiscal-nfe-rejection');

            $allowed = [
                'fiscal-nfe-rejection',
                'partners',
                'branches',
                'products',
                'tax-groups',
                'ncms',
                'operation-natures',
                'interstate-rates',
            ];

            if (in_array($selected, $allowed, true)) {
                return $selected;
            }

            return 'fiscal-nfe-rejection';
        }

        if ($this->isProductLabelContext()) {
            return 'product-labels';
        }

        if ($this->isCommercialDocumentContext()) {
            return 'commercial-documents';
        }

        if ($this->isProductContext()) {
            return 'products';
        }

        if ($this->isServiceContext()) {
            return 'services';
        }

        if ($this->isServiceActivityContext()) {
            return 'service-activities';
        }

        if ($this->isProductUnitContext()) {
            return 'product-units';
        }

        if ($this->isPriceTableContext()) {
            return 'price-tables';
        }

        if ($this->isBranchContext()) {
            return 'branches';
        }

        if ($this->isWarehouseContext()) {
            return 'warehouses';
        }

        if ($this->isChartOfAccountContext()) {
            return 'chart-of-accounts';
        }

        if ($this->isCostCenterContext()) {
            return 'cost-centers';
        }

        if ($this->isPaymentMethodContext()) {
            return 'payment-methods';
        }

        if ($this->isFinancialAccountContext()) {
            return 'financial-accounts';
        }

        if ($this->isFinancialTitleReceivableContext()) {
            return 'financial-titles-receivable';
        }

        if ($this->isFinancialTitlePayableContext()) {
            return 'financial-titles-payable';
        }

        if ($this->isSettlementContext()) {
            return 'financial-settlements';
        }

        if ($this->isCashFlowContext()) {
            return 'financial-cash-flow';
        }

        if ($this->isActivationContext()) {
            if (($this->context['delegated_agent'] ?? null) === 'activation.fiscal') {
                return 'activation.fiscal';
            }

            return 'activation';
        }

        if ($this->isDreContext()) {
            return 'financial-dre';
        }

        if ($this->isPdvRegisterContext()) {
            return 'pdv-registers';
        }

        if ($this->isPdvScaleContext()) {
            return 'pdv-scales';
        }

        if ($this->isStatusDefinitionContext()) {
            return 'statuses';
        }

        if ($this->isCustomFieldContext()) {
            return 'custom-fields';
        }

        if ($this->isPdvSettingsContext()) {
            return 'pdv-settings';
        }

        if ($this->isFormRequiredFieldContext()) {
            return 'form-required-fields';
        }

        if ($this->isTaxGroupContext()) {
            return 'tax-groups';
        }

        if ($this->isNcmContext()) {
            return 'ncms';
        }

        if ($this->isOperationNatureContext()) {
            return 'operation-natures';
        }

        if ($this->isInterstateRateContext()) {
            return 'interstate-rates';
        }

        if ($this->isContractTemplateContext()) {
            return 'contract-templates';
        }

        if ($this->isLookupContext()) {
            return (string) $this->lookupAgentKey();
        }

        if ($this->route && str_starts_with((string) $this->route, 'automation.')) {
            return 'automation-studio';
        }

        if ($this->route && str_starts_with((string) $this->route, 'platform.report-hub.')) {
            return 'report-hub';
        }

        if ($this->partnerRole || ($this->route && str_starts_with((string) $this->route, 'partners.'))) {
            return 'partners';
        }

        return 'partners';
    }

    public function isCommercialDocumentContext(): bool
    {
        return CommercialDocumentScreens::typeForRoute($this->route) !== null;
    }

    public function commercialDocumentType(): ?CommercialDocumentType
    {
        return CommercialDocumentScreens::typeForRoute($this->route);
    }

    /**
     * Registro aberto na tela (modal de exibição/edição), enviado pelo painel do copiloto.
     * Só tipos conhecidos e ids UUID passam — o contexto da tela nunca autoriza nada por si só.
     *
     * @return array{entity_type: string, id: string}|null
     */
    public function currentRecord(): ?array
    {
        $record = $this->context['record'] ?? null;

        if (! is_array($record)) {
            return null;
        }

        $type = $record['entity_type'] ?? null;
        $id = $record['id'] ?? null;

        if (! is_string($type) || ! in_array($type, self::RECORD_ENTITY_TYPES, true) || ! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        if (! $this->recordWithinUserBranches($type, $id)) {
            return null;
        }

        return ['entity_type' => $type, 'id' => $id];
    }

    /**
     * O id vem do navegador: registros com filial só valem como "registro aberto" se o usuário enxerga a filial
     * (consulta pelo model, que aplica o escopo global de filiais). Outros tipos são conferidos pelas ferramentas.
     */
    private function recordWithinUserBranches(string $type, string $id): bool
    {
        $query = match ($type) {
            'commercial_document' => CommercialDocument::query()->whereKey($id),
            'fiscal_document' => FiscalDocument::query()->whereKey($id),
            'asset' => Asset::query()->whereKey($id),
            'billing_cycle' => BillingCycle::query()->whereKey($id)->whereHas('commercialDocument'),
            default => null,
        };

        if ($query === null) {
            return true;
        }

        return $this->accessibleRecords["{$type}:{$id}"] ??= $query->exists();
    }

    /**
     * Linhas selecionadas na listagem (ids UUID, no máximo 200).
     *
     * @return list<string>
     */
    public function selectedIds(): array
    {
        $ids = $this->context['selected_ids'] ?? [];

        if (! is_array($ids)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_filter(
            $ids,
            fn ($id) => is_string($id) && Str::isUuid($id),
        ))), 0, self::MAX_SELECTED_IDS);
    }

    public function isProductContext(): bool
    {
        return is_string($this->route) && (
            $this->route === 'products.index'
            || str_starts_with($this->route, 'products.')
        );
    }

    public function isServiceContext(): bool
    {
        return is_string($this->route) && (
            $this->route === 'services.index'
            || str_starts_with($this->route, 'services.')
        );
    }

    public function isServiceActivityContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'service-activities');
    }

    public function isProductUnitContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'product-units');
    }

    public function isPriceTableContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'price-tables');
    }

    public function isBranchContext(): bool
    {
        return is_string($this->route) && (
            $this->route === 'branches.index'
            || str_starts_with($this->route, 'branches.')
        );
    }

    public function isWarehouseContext(): bool
    {
        return is_string($this->route) && (
            str_contains($this->route, 'warehouses')
        );
    }

    public function isChartOfAccountContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'chart-of-accounts');
    }

    public function isCostCenterContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'cost-centers');
    }

    public function isPaymentMethodContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'payment-methods');
    }

    public function isFinancialAccountContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'financial-accounts');
    }

    public function isFinancialTitleReceivableContext(): bool
    {
        return $this->route === 'financial.titles.receivable'
            || ($this->context['direction'] ?? null) === 'receivable'
            || ($this->context['delegated_agent'] ?? null) === 'financial-titles-receivable';
    }

    public function isFinancialTitlePayableContext(): bool
    {
        return $this->route === 'financial.titles.payable'
            || ($this->context['direction'] ?? null) === 'payable'
            || ($this->context['delegated_agent'] ?? null) === 'financial-titles-payable';
    }

    public function isSettlementContext(): bool
    {
        return is_string($this->route) && (str_contains($this->route, 'financial.settlements') || $this->isBankReconciliationContext());
    }

    public function isBankReconciliationContext(): bool
    {
        return is_string($this->route) && str_starts_with($this->route, 'platform.bank-reconciliation.');
    }

    /**
     * Linhas do extrato OFX importado na tela de conciliação (dados do usuário, saneados e limitados).
     *
     * @return list<array{date: string, amount: float, memo: string, matched_title_id: ?string}>
     */
    public function bankStatementLines(): array
    {
        $lines = $this->context['bank_statement'] ?? [];

        if (! is_array($lines)) {
            return [];
        }

        return collect($lines)
            ->filter(fn ($line) => is_array($line) && is_numeric($line['amount'] ?? null))
            ->take(40)
            ->map(fn (array $line) => [
                'date' => substr(preg_replace('/[^0-9\-]/', '', (string) ($line['date'] ?? '')), 0, 10),
                'amount' => round((float) $line['amount'], 2),
                'memo' => mb_substr(trim(strip_tags((string) ($line['memo'] ?? ''))), 0, 80),
                'matched_title_id' => is_string($line['matched_title_id'] ?? null) ? $line['matched_title_id'] : null,
            ])
            ->values()
            ->all();
    }

    public function isCashFlowContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'cash-flow');
    }

    public function isActivationContext(): bool
    {
        return is_string($this->route) && str_starts_with($this->route, 'platform.activation.');
    }

    public function activationProjectId(): ?string
    {
        $id = $this->context['activation_project_id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function isDreContext(): bool
    {
        return is_string($this->route) && (
            $this->route === 'financial.reports.dre'
            || str_contains($this->route, 'reports.dre')
        );
    }

    public function financialTitleDirection(): ?string
    {
        if ($this->isFinancialTitlePayableContext() && ! $this->isFinancialTitleReceivableContext()) {
            return 'payable';
        }

        if ($this->isFinancialTitleReceivableContext()) {
            return 'receivable';
        }

        $direction = $this->context['direction'] ?? null;

        return is_string($direction) && $direction !== '' ? $direction : null;
    }

    public function financialTitleEntity(): ?array
    {
        return $this->entity('financial_title');
    }

    public function financialSettlementEntity(): ?array
    {
        return $this->entity('financial_settlement');
    }

    public function isPdvRegisterContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'pdv-registers');
    }

    public function isPdvScaleContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'pdv-scales');
    }

    public function isStatusDefinitionContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'statuses');
    }

    public function isCustomFieldContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'custom-fields');
    }

    public function isPdvSettingsContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'pdv-settings');
    }

    public function isFormRequiredFieldContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'form-required-fields');
    }

    public function isTaxGroupContext(): bool
    {
        return is_string($this->route) && (str_contains($this->route, 'tax-groups') || str_starts_with($this->route, 'fiscal.simulator.'));
    }

    public function isNcmContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'ncms');
    }

    public function isOperationNatureContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'operation-natures');
    }

    public function isInterstateRateContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'interstate-rates');
    }

    public function isContractTemplateContext(): bool
    {
        return is_string($this->route) && str_contains($this->route, 'contract-templates');
    }

    public function isLookupContext(): bool
    {
        return $this->lookupAgentKey() !== null;
    }

    public function lookupAgentKey(): ?string
    {
        if (is_string($this->context['lookup_key'] ?? null) && $this->context['lookup_key'] !== '') {
            return $this->context['lookup_key'];
        }

        return app(LookupAgentCatalog::class)->resolveKeyFromRoute($this->route);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lookupEntity(string $entityType): ?array
    {
        return $this->entity($entityType);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function entity(string $type): ?array
    {
        $entities = $this->context['entities'] ?? null;

        if (! is_array($entities)) {
            return null;
        }

        $entity = $entities[$type] ?? null;

        return is_array($entity) ? $entity : null;
    }

    public function partnerEntity(): ?array
    {
        return $this->entity('partner');
    }

    public function productEntity(): ?array
    {
        return $this->entity('product');
    }

    public function serviceEntity(): ?array
    {
        return $this->entity('service');
    }

    public function serviceActivityEntity(): ?array
    {
        return $this->entity('service_activity');
    }

    public function productUnitEntity(): ?array
    {
        return $this->entity('product_unit');
    }

    public function priceTableEntity(): ?array
    {
        return $this->entity('price_table');
    }

    public function branchEntity(): ?array
    {
        return $this->entity('branch');
    }

    public function warehouseEntity(): ?array
    {
        return $this->entity('warehouse');
    }

    public function chartOfAccountEntity(): ?array
    {
        return $this->entity('chart_of_account');
    }

    public function costCenterEntity(): ?array
    {
        return $this->entity('cost_center');
    }

    public function paymentMethodEntity(): ?array
    {
        return $this->entity('payment_method');
    }

    public function financialAccountEntity(): ?array
    {
        return $this->entity('financial_account');
    }

    public function pdvRegisterEntity(): ?array
    {
        return $this->entity('pdv_register');
    }

    public function pdvScaleEntity(): ?array
    {
        return $this->entity('pdv_scale');
    }

    public function statusDefinitionEntity(): ?array
    {
        return $this->entity('status_definition');
    }

    public function customFieldEntity(): ?array
    {
        return $this->entity('custom_field');
    }

    public function taxGroupEntity(): ?array
    {
        return $this->entity('tax_group');
    }

    public function ncmEntity(): ?array
    {
        return $this->entity('ncm');
    }

    public function operationNatureEntity(): ?array
    {
        return $this->entity('operation_nature');
    }

    public function interstateRateEntity(): ?array
    {
        return $this->entity('interstate_rate');
    }

    public function contractTemplateEntity(): ?array
    {
        return $this->entity('contract_template');
    }

    public function fiscalDocumentEntity(): ?array
    {
        return $this->entity('fiscal_document');
    }

    public function fiscalDocumentId(): ?string
    {
        $fromContext = $this->context['fiscal_document_id'] ?? null;

        if (is_string($fromContext) && Str::isUuid($fromContext)) {
            return $fromContext;
        }

        $entity = $this->fiscalDocumentEntity();
        $id = is_array($entity) ? ($entity['id'] ?? null) : null;

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    public function isFiscalRejectionContext(): bool
    {
        return $this->route === 'fiscal.rejection';
    }

    public function isProductLabelContext(): bool
    {
        if (is_string($this->context['product_label_id'] ?? null) && $this->context['product_label_id'] !== '') {
            return true;
        }

        return is_string($this->route) && str_contains($this->route, 'product-labels');
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    /**
     * @return list<string>
     */
    public function visibleExportColumns(): array
    {
        $columns = $this->context['visible_columns'] ?? [];

        if (! is_array($columns)) {
            return [];
        }

        return array_values(array_filter(array_map('strval', $columns)));
    }

    public static function fromArray(?array $payload): self
    {
        if ($payload === null) {
            return new self;
        }

        $role = null;

        if (! empty($payload['partner_role'])) {
            $role = PartnerRoleKind::tryFrom((string) $payload['partner_role']);
        } elseif (! empty($payload['route'])) {
            $role = PartnerRoleKind::fromIndexRoute((string) $payload['route']);
        }

        return new self(
            route: $payload['route'] ?? null,
            partnerRole: $role,
            search: $payload['search'] ?? null,
            tql: $payload['tql'] ?? null,
            context: $payload,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'route' => $this->route,
            'partner_role' => $this->partnerRole?->value,
            'search' => $this->search,
            'tql' => $this->tql,
            ...$this->context,
        ];
    }
}
