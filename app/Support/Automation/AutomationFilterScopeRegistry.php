<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\BillingCycle;
use App\Models\Branch;
use App\Models\CashFlowEntry;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Models\CustomFieldDefinition;
use App\Models\FieldExpense;
use App\Models\FieldPending;
use App\Models\FieldVisit;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\Ncm;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ProductLabel;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StatusDefinition;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\TaxGroup;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\BranchTqlFields;
use App\Support\Tql\CashFlowEntryTqlFields;
use App\Support\Tql\ChartOfAccountTqlFields;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\ContractTemplateTqlFields;
use App\Support\Tql\CustomFieldDefinitionTqlFields;
use App\Support\Tql\FieldExpenseTqlFields;
use App\Support\Tql\FieldPendingTqlFields;
use App\Support\Tql\FieldVisitTqlFields;
use App\Support\Tql\FinancialAccountTqlFields;
use App\Support\Tql\FinancialSettlementTqlFields;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\MaintenanceTqlFields;
use App\Support\Tql\NcmTqlFields;
use App\Support\Tql\OperationalCommitmentTqlFields;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\PaymentMethodTqlFields;
use App\Support\Tql\PdvCashSessionTqlFields;
use App\Support\Tql\PdvRegisterTqlFields;
use App\Support\Tql\PriceTableTqlFields;
use App\Support\Tql\ProductLabelTqlFields;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\PurchaseOrderTqlFields;
use App\Support\Tql\PurchaseQuoteTqlFields;
use App\Support\Tql\RentalTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\SaleReturnTqlFields;
use App\Support\Tql\SaleTqlFields;
use App\Support\Tql\ServiceOrderTqlFields;
use App\Support\Tql\ServiceTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\StatusDefinitionTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;
use App\Support\Tql\TaxGroupTqlFields;
use App\Support\Tql\TicketTqlFields;
use App\Support\Tql\TqlRelationValues;
use App\Support\Tql\UserTqlFields;
use App\Support\Tql\WarehouseTqlFields;
use Illuminate\Database\Eloquent\Model;

final class AutomationFilterScopeRegistry
{
    /**
     * @return list<string>
     */
    public static function validKeys(): array
    {
        return array_keys(self::entries());
    }

    /**
     * @return list<array{id: string, label: string, group: string}>
     */
    public static function options(): array
    {
        $rows = [];
        foreach (self::entries() as $id => $entry) {
            $rows[] = [
                'id' => $id,
                'label' => $entry['label'],
                'group' => $entry['group'],
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$a['group'], $a['label']] <=> [$b['group'], $b['label']]);

        return $rows;
    }

    public static function isValid(string $scope): bool
    {
        return isset(self::entries()[$scope]);
    }

    /**
     * @return array<string, array{label: string, group: string, tqlSchema: array<string, mixed>, fieldLabels: array<string, string>}>
     */
    public static function flowConditionSchemas(): array
    {
        /** @var EntityCustomFieldColumns $customFields */
        $customFields = app(EntityCustomFieldColumns::class);
        $schemas = [];

        foreach (self::entries() as $key => $entry) {
            $fields = self::fieldDefinitions($key);
            $labels = self::fieldLabels($key);

            if (($entry['entity_type'] ?? null) instanceof EntityType) {
                $fields = $customFields->tqlFields($entry['entity_type'], $fields, null);
                $labels = $customFields->tqlLabels($entry['entity_type'], $labels, null);
            }

            $schemas[$key] = [
                'label' => $entry['label'],
                'group' => $entry['group'],
                'tqlSchema' => SimpleFieldQlSchema::build($fields),
                'fieldLabels' => $labels,
            ];
        }

        return $schemas;
    }

    /**
     * @return class-string<Model>|null
     */
    public static function modelClass(string $scope): ?string
    {
        return self::entries()[$scope]['model'] ?? null;
    }

    /**
     * @return array<string, string> FQCN do modelo => escopo canônico para eventos
     */
    public static function modelToScopeMap(): array
    {
        $map = [];
        foreach (self::entries() as $scope => $entry) {
            $model = $entry['model'];
            if (! isset($map[$model])) {
                $map[$model] = $scope;
            }
        }

        return $map;
    }

    public static function scopeForModel(object|string $model): ?string
    {
        $class = is_object($model) ? $model::class : $model;

        return self::modelToScopeMap()[$class] ?? null;
    }

    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>, relation?: string}>
     */
    public static function fieldDefinitions(string $scope): array
    {
        $entry = self::entries()[$scope] ?? null;
        if ($entry === null) {
            return [];
        }

        /** @var class-string $fieldsClass */
        $fieldsClass = $entry['fields'];
        $base = $fieldsClass::definitions();

        return match ($entry['enrich'] ?? null) {
            'commercial_document' => TqlRelationValues::enrichCommercialDocumentFields($base),
            'financial_title' => TqlRelationValues::enrichFinancialTitleFields($base),
            'partner' => TqlRelationValues::enrichPartnerFields($base),
            'asset' => TqlRelationValues::enrichAssetFields($base),
            'shipment' => TqlRelationValues::enrichShipmentFields($base),
            'return_entry' => TqlRelationValues::enrichReturnEntryFields($base),
            'operational_commitment' => TqlRelationValues::enrichCommitmentFields($base),
            default => $base,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function fieldLabels(string $scope): array
    {
        $entry = self::entries()[$scope] ?? null;
        if ($entry === null) {
            return [];
        }

        /** @var class-string $fieldsClass */
        $fieldsClass = $entry['fields'];

        if (method_exists($fieldsClass, 'labels')) {
            return $fieldsClass::labels();
        }

        return [];
    }

    public static function resolveSubjectId(
        string $scope,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FlowContext $flowContext = null,
    ): ?string {
        if ($flowContext !== null) {
            $triggerScope = (string) $flowContext->get('trigger_subject.scope', '');
            $triggerId = $flowContext->get('trigger_subject.id');
            if ($triggerScope === $scope && filled($triggerId)) {
                return (string) $triggerId;
            }
        }

        if ($scope === 'financial_title') {
            if ($financialTitle !== null) {
                return (string) $financialTitle->id;
            }
            if ($document === null) {
                return null;
            }

            return (string) FinancialTitle::query()
                ->where('commercial_document_id', $document->id)
                ->orderByDesc('updated_at')
                ->value('id');
        }

        if ($document === null) {
            return null;
        }

        $docType = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        return match ($scope) {
            'commercial_document' => (string) $document->id,
            'sale' => $docType === CommercialDocumentType::Sale ? (string) $document->id : null,
            'rental' => $docType === CommercialDocumentType::Rental ? (string) $document->id : null,
            'ticket' => $docType === CommercialDocumentType::Ticket ? (string) $document->id : null,
            'service_order' => $docType === CommercialDocumentType::ServiceOrder ? (string) $document->id : null,
            'purchase_order' => $docType === CommercialDocumentType::PurchaseOrder ? (string) $document->id : null,
            'purchase_quote' => $docType === CommercialDocumentType::PurchaseQuote ? (string) $document->id : null,
            'sale_return' => $docType === CommercialDocumentType::SaleReturn ? (string) $document->id : null,
            'partner' => $document->partner_id ? (string) $document->partner_id : null,
            'fiscal_document' => self::nullableId(FiscalDocument::query()
                ->where('commercial_document_id', $document->id)
                ->orderByDesc('updated_at')
                ->value('id')),
            'shipment' => self::nullableId(Shipment::query()
                ->where('commercial_document_id', $document->id)
                ->orderByDesc('updated_at')
                ->value('id')),
            'return_entry' => self::nullableId(ReturnEntry::query()
                ->where('commercial_document_id', $document->id)
                ->orderByDesc('updated_at')
                ->value('id')),
            'inspection' => self::nullableId(Inspection::query()
                ->where('commercial_document_id', $document->id)
                ->orderByDesc('updated_at')
                ->value('id')),
            'operational_commitment' => self::nullableId(OperationalCommitment::query()
                ->where('commercial_document_id', $document->id)
                ->orderByDesc('updated_at')
                ->value('id')),
            default => null,
        };
    }

    /**
     * @return array<string, array{
     *     label: string,
     *     group: string,
     *     fields: class-string,
     *     model: class-string<Model>,
     *     enrich?: string,
     *     entity_type?: EntityType
     * }>
     */
    private static function entries(): array
    {
        return [
            'commercial_document' => [
                'label' => 'Documento comercial',
                'group' => 'Comercial',
                'fields' => CommercialDocumentTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::CommercialDocument,
            ],
            'sale' => [
                'label' => 'Venda',
                'group' => 'Comercial',
                'fields' => SaleTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::Sale,
            ],
            'rental' => [
                'label' => 'Locação',
                'group' => 'Comercial',
                'fields' => RentalTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::Rental,
            ],
            'ticket' => [
                'label' => 'Chamado',
                'group' => 'Atendimentos',
                'fields' => TicketTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::Ticket,
            ],
            'service_order' => [
                'label' => 'Ordem de serviço',
                'group' => 'Comercial',
                'fields' => ServiceOrderTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::ServiceOrder,
            ],
            'purchase_order' => [
                'label' => 'Pedido de compra',
                'group' => 'Comercial',
                'fields' => PurchaseOrderTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::Purchase,
            ],
            'purchase_quote' => [
                'label' => 'Cotação de compra',
                'group' => 'Comercial',
                'fields' => PurchaseQuoteTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::PurchaseQuote,
            ],
            'sale_return' => [
                'label' => 'Devolução de venda',
                'group' => 'Comercial',
                'fields' => SaleReturnTqlFields::class,
                'model' => CommercialDocument::class,
                'enrich' => 'commercial_document',
                'entity_type' => EntityType::Sale,
            ],
            'partner' => [
                'label' => 'Parceiro',
                'group' => 'Cadastros',
                'fields' => PartnerTqlFields::class,
                'model' => Partner::class,
                'enrich' => 'partner',
                'entity_type' => EntityType::Partner,
            ],
            'product' => [
                'label' => 'Produto / serviço',
                'group' => 'Cadastros',
                'fields' => ProductTqlFields::class,
                'model' => Product::class,
                'entity_type' => EntityType::Product,
            ],
            'service' => [
                'label' => 'Serviço (catálogo)',
                'group' => 'Cadastros',
                'fields' => ServiceTqlFields::class,
                'model' => Product::class,
            ],
            'asset' => [
                'label' => 'Bem patrimonial',
                'group' => 'Cadastros',
                'fields' => AssetTqlFields::class,
                'model' => Asset::class,
                'enrich' => 'asset',
                'entity_type' => EntityType::Asset,
            ],
            'warehouse' => [
                'label' => 'Depósito',
                'group' => 'Estoque',
                'fields' => WarehouseTqlFields::class,
                'model' => Warehouse::class,
            ],
            'branch' => [
                'label' => 'Filial',
                'group' => 'Cadastros',
                'fields' => BranchTqlFields::class,
                'model' => Branch::class,
            ],
            'user' => [
                'label' => 'Usuário',
                'group' => 'Cadastros',
                'fields' => UserTqlFields::class,
                'model' => User::class,
            ],
            'financial_title' => [
                'label' => 'Título financeiro',
                'group' => 'Financeiro',
                'fields' => FinancialTitleTqlFields::class,
                'model' => FinancialTitle::class,
                'enrich' => 'financial_title',
                'entity_type' => EntityType::FinancialTitle,
            ],
            'financial_account' => [
                'label' => 'Conta financeira',
                'group' => 'Financeiro',
                'fields' => FinancialAccountTqlFields::class,
                'model' => FinancialAccount::class,
            ],
            'chart_of_account' => [
                'label' => 'Plano de contas',
                'group' => 'Financeiro',
                'fields' => ChartOfAccountTqlFields::class,
                'model' => ChartOfAccount::class,
            ],
            'payment_method' => [
                'label' => 'Forma de pagamento',
                'group' => 'Financeiro',
                'fields' => PaymentMethodTqlFields::class,
                'model' => PaymentMethod::class,
            ],
            'cash_flow_entry' => [
                'label' => 'Lançamento de fluxo de caixa',
                'group' => 'Financeiro',
                'fields' => CashFlowEntryTqlFields::class,
                'model' => CashFlowEntry::class,
            ],
            'financial_settlement' => [
                'label' => 'Baixa financeira',
                'group' => 'Financeiro',
                'fields' => FinancialSettlementTqlFields::class,
                'model' => FinancialSettlement::class,
            ],
            'billing_cycle' => [
                'label' => 'Ciclo de faturamento',
                'group' => 'Financeiro',
                'fields' => BillingCycleTqlFields::class,
                'model' => BillingCycle::class,
                'entity_type' => EntityType::BillingCycle,
            ],
            'fiscal_document' => [
                'label' => 'Documento fiscal',
                'group' => 'Fiscal',
                'fields' => FiscalDocumentTqlFields::class,
                'model' => FiscalDocument::class,
                'entity_type' => EntityType::FiscalDocument,
            ],
            'shipment' => [
                'label' => 'Expedição / envio',
                'group' => 'Operação',
                'fields' => ShipmentTqlFields::class,
                'model' => Shipment::class,
                'enrich' => 'shipment',
                'entity_type' => EntityType::Shipment,
            ],
            'return_entry' => [
                'label' => 'Retorno de locação',
                'group' => 'Operação',
                'fields' => ReturnEntryTqlFields::class,
                'model' => ReturnEntry::class,
                'enrich' => 'return_entry',
                'entity_type' => EntityType::StockReturn,
            ],
            'inspection' => [
                'label' => 'Vistoria',
                'group' => 'Operação',
                'fields' => InspectionTqlFields::class,
                'model' => Inspection::class,
                'entity_type' => EntityType::Inspection,
            ],
            'operational_commitment' => [
                'label' => 'Reserva operacional',
                'group' => 'Operação',
                'fields' => OperationalCommitmentTqlFields::class,
                'model' => OperationalCommitment::class,
                'enrich' => 'operational_commitment',
            ],
            'stock_movement' => [
                'label' => 'Movimentação de estoque',
                'group' => 'Estoque',
                'fields' => StockMovementTqlFields::class,
                'model' => StockMovement::class,
            ],
            'stock_balance' => [
                'label' => 'Saldo de estoque',
                'group' => 'Estoque',
                'fields' => StockBalanceTqlFields::class,
                'model' => StockBalance::class,
            ],
            'price_table' => [
                'label' => 'Tabela de preço',
                'group' => 'Cadastros',
                'fields' => PriceTableTqlFields::class,
                'model' => PriceTable::class,
            ],
            'tax_group' => [
                'label' => 'Grupo de tributação',
                'group' => 'Fiscal',
                'fields' => TaxGroupTqlFields::class,
                'model' => TaxGroup::class,
            ],
            'ncm' => [
                'label' => 'NCM',
                'group' => 'Fiscal',
                'fields' => NcmTqlFields::class,
                'model' => Ncm::class,
            ],
            'product_label' => [
                'label' => 'Etiqueta de produto',
                'group' => 'Cadastros',
                'fields' => ProductLabelTqlFields::class,
                'model' => ProductLabel::class,
            ],
            'contract_template' => [
                'label' => 'Modelo de contrato',
                'group' => 'Cadastros',
                'fields' => ContractTemplateTqlFields::class,
                'model' => ContractTemplate::class,
            ],
            'status_definition' => [
                'label' => 'Status personalizado',
                'group' => 'Configurações',
                'fields' => StatusDefinitionTqlFields::class,
                'model' => StatusDefinition::class,
            ],
            'custom_field_definition' => [
                'label' => 'Campo extra (definição)',
                'group' => 'Configurações',
                'fields' => CustomFieldDefinitionTqlFields::class,
                'model' => CustomFieldDefinition::class,
            ],
            'maintenance' => [
                'label' => 'Manutenção',
                'group' => 'Operação',
                'fields' => MaintenanceTqlFields::class,
                'model' => Maintenance::class,
            ],
            'pdv_register' => [
                'label' => 'Terminal PDV',
                'group' => 'PDV',
                'fields' => PdvRegisterTqlFields::class,
                'model' => PdvRegister::class,
            ],
            'pdv_cash_session' => [
                'label' => 'Sessão de caixa PDV',
                'group' => 'PDV',
                'fields' => PdvCashSessionTqlFields::class,
                'model' => PdvCashSession::class,
            ],
            'field_visit' => [
                'label' => 'Visita de campo',
                'group' => 'Serviços de campo',
                'fields' => FieldVisitTqlFields::class,
                'model' => FieldVisit::class,
                'entity_type' => EntityType::FieldVisit,
            ],
            'field_pending' => [
                'label' => 'Pendência de campo',
                'group' => 'Serviços de campo',
                'fields' => FieldPendingTqlFields::class,
                'model' => FieldPending::class,
                'entity_type' => EntityType::FieldPending,
            ],
            'field_expense' => [
                'label' => 'Despesa de campo',
                'group' => 'Serviços de campo',
                'fields' => FieldExpenseTqlFields::class,
                'model' => FieldExpense::class,
            ],
        ];
    }

    private static function nullableId(mixed $id): ?string
    {
        return filled($id) ? (string) $id : null;
    }
}
