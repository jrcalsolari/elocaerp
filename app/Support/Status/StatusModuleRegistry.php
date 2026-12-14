<?php

namespace App\Support\Status;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\BankSlip;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FieldExpense;
use App\Models\FieldPending;
use App\Models\FieldVisit;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use App\Models\Partner;
use App\Models\Product;
use App\Support\Status\Modules\AssetStatusModule;
use App\Support\Status\Modules\BankSlipStatusModule;
use App\Support\Status\Modules\BillingCycleStatusModule;
use App\Support\Status\Modules\CommercialDocumentStatusModule;
use App\Support\Status\Modules\ContractStatusModule;
use App\Support\Status\Modules\FieldExpenseStatusModule;
use App\Support\Status\Modules\FieldPendingStatusModule;
use App\Support\Status\Modules\FieldVisitStatusModule;
use App\Support\Status\Modules\FinancialTitleStatusModule;
use App\Support\Status\Modules\FiscalDocumentStatusModule;
use App\Support\Status\Modules\InboundWebhookDeliveryStatusModule;
use App\Support\Status\Modules\InboundWebhookStatusModule;
use App\Support\Status\Modules\InspectionStatusModule;
use App\Support\Status\Modules\PartnerStatusModule;
use App\Support\Status\Modules\ProductStatusModule;
use App\Support\Status\Modules\PurchaseQuoteStatusModule;
use App\Support\Status\Modules\PurchaseStatusModule;
use App\Support\Status\Modules\QuotationStatusModule;
use App\Support\Status\Modules\RentalStatusModule;
use App\Support\Status\Modules\SaleStatusModule;
use App\Support\Status\Modules\ServiceOrderStatusModule;
use App\Support\Status\Modules\ShipmentStatusModule;
use App\Support\Status\Modules\StockReturnStatusModule;
use App\Support\Status\Modules\TicketStatusModule;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Fonte única dos módulos de situação. Resolve o módulo por EntityType ou pelo registro
 * (documentos comerciais pelo tipo, via CommercialDocumentType::statusEntityType()).
 */
class StatusModuleRegistry
{
    /** @var list<class-string<StatusModuleDefinition>> */
    private const MODULES = [
        QuotationStatusModule::class,
        SaleStatusModule::class,
        RentalStatusModule::class,
        PurchaseStatusModule::class,
        PurchaseQuoteStatusModule::class,
        CommercialDocumentStatusModule::class,
        ServiceOrderStatusModule::class,
        TicketStatusModule::class,
        ShipmentStatusModule::class,
        StockReturnStatusModule::class,
        InspectionStatusModule::class,
        FinancialTitleStatusModule::class,
        BillingCycleStatusModule::class,
        BankSlipStatusModule::class,
        FiscalDocumentStatusModule::class,
        FieldVisitStatusModule::class,
        FieldPendingStatusModule::class,
        FieldExpenseStatusModule::class,
        PartnerStatusModule::class,
        ProductStatusModule::class,
        AssetStatusModule::class,
        InboundWebhookStatusModule::class,
        InboundWebhookDeliveryStatusModule::class,
        ContractStatusModule::class,
    ];

    /**
     * Models governados por um único módulo (documentos comerciais são resolvidos pelo tipo).
     *
     * @var array<class-string<Model>, EntityType>
     */
    private const MODEL_MODULES = [
        FinancialTitle::class => EntityType::FinancialTitle,
        BillingCycle::class => EntityType::BillingCycle,
        BankSlip::class => EntityType::BankSlip,
        FiscalDocument::class => EntityType::FiscalDocument,
        FieldVisit::class => EntityType::FieldVisit,
        FieldPending::class => EntityType::FieldPending,
        FieldExpense::class => EntityType::FieldExpense,
        Partner::class => EntityType::Partner,
        Product::class => EntityType::Product,
        Asset::class => EntityType::Asset,
        InboundWebhook::class => EntityType::InboundWebhook,
        InboundWebhookDelivery::class => EntityType::InboundWebhookDelivery,
    ];

    /** @var array<string, StatusModuleDefinition>|null */
    private ?array $modules = null;

    /**
     * @return array<string, StatusModuleDefinition> entity_type => módulo
     */
    public function all(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }

        $modules = [];

        foreach (self::MODULES as $class) {
            $module = app($class);
            $modules[$module->entityType()->value] = $module;
        }

        return $this->modules = $modules;
    }

    /**
     * Módulos configuráveis pelo tenant (sem os legados).
     *
     * @return array<string, StatusModuleDefinition>
     */
    public function configurable(): array
    {
        return array_filter($this->all(), fn (StatusModuleDefinition $module) => ! $module->isLegacy());
    }

    public function has(EntityType|string $entityType): bool
    {
        return isset($this->all()[$this->key($entityType)]);
    }

    public function for(EntityType|string $entityType): StatusModuleDefinition
    {
        return $this->find($entityType)
            ?? throw new InvalidArgumentException('Módulo de situação não registrado: '.$this->key($entityType));
    }

    public function find(EntityType|string|null $entityType): ?StatusModuleDefinition
    {
        if ($entityType === null || $entityType === '') {
            return null;
        }

        return $this->all()[$this->key($entityType)] ?? null;
    }

    public function entityTypeForRecord(Model $record): ?EntityType
    {
        if ($record instanceof CommercialDocument) {
            $type = $record->type instanceof CommercialDocumentType
                ? $record->type
                : CommercialDocumentType::tryFrom((string) $record->type);

            return $type?->statusEntityType();
        }

        foreach (self::MODEL_MODULES as $class => $entityType) {
            if ($record instanceof $class) {
                return $entityType;
            }
        }

        return null;
    }

    public function forRecord(Model $record): ?StatusModuleDefinition
    {
        return $this->find($this->entityTypeForRecord($record));
    }

    /**
     * Classe do model que guarda os registros do módulo.
     *
     * @return class-string<Model>|null
     */
    public function modelClassFor(EntityType|string $entityType): ?string
    {
        $module = $this->find($entityType);

        if ($module === null) {
            return null;
        }

        if ($module->recordTable() === 'commercial_documents') {
            return CommercialDocument::class;
        }

        return array_search($module->entityType(), self::MODEL_MODULES, true) ?: null;
    }

    /**
     * Registro do módulo pelo id (documentos comerciais conferem o tipo do módulo).
     */
    public function findRecord(EntityType|string $entityType, string $id): ?Model
    {
        $class = $this->modelClassFor($entityType);

        if ($class === null) {
            return null;
        }

        $record = $class::query()->find($id);

        if ($record === null || $this->entityTypeForRecord($record)?->value !== $this->key($entityType)) {
            return null;
        }

        return $record;
    }

    /**
     * @return array<class-string<Model>, EntityType>
     */
    public function modelModules(): array
    {
        return self::MODEL_MODULES;
    }

    private function key(EntityType|string $entityType): string
    {
        return $entityType instanceof EntityType ? $entityType->value : $entityType;
    }
}
