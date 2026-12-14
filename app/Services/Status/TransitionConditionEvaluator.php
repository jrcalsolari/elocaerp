<?php

namespace App\Services\Status;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Services\Tql\SimpleFieldQlCompiler;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\TqlException;
use App\Services\Tql\TqlLexer;
use App\Services\Tql\TqlParser;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BankSlipTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\FieldExpenseTqlFields;
use App\Support\Tql\FieldPendingTqlFields;
use App\Support\Tql\FieldVisitTqlFields;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\PurchaseOrderTqlFields;
use App\Support\Tql\PurchaseQuoteTqlFields;
use App\Support\Tql\RentalTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\SaleTqlFields;
use App\Support\Tql\ServiceOrderTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\TicketTqlFields;
use Illuminate\Database\Eloquent\Model;

/**
 * Avalia a condição TQL de uma transição sobre um registro (reaproveita o TQL das listagens).
 * Falha fechada: condição inválida ou módulo sem campos TQL = transição indisponível.
 */
class TransitionConditionEvaluator
{
    /** @var array<string, class-string> */
    private const FIELDS = [
        'sale' => SaleTqlFields::class,
        'rental' => RentalTqlFields::class,
        'purchase' => PurchaseOrderTqlFields::class,
        'purchase_quote' => PurchaseQuoteTqlFields::class,
        'service_order' => ServiceOrderTqlFields::class,
        'ticket' => TicketTqlFields::class,
        'shipment' => ShipmentTqlFields::class,
        'stock_return' => ReturnEntryTqlFields::class,
        'inspection' => InspectionTqlFields::class,
        'financial_title' => FinancialTitleTqlFields::class,
        'billing_cycle' => BillingCycleTqlFields::class,
        'bank_slip' => BankSlipTqlFields::class,
        'fiscal_document' => FiscalDocumentTqlFields::class,
        'field_visit' => FieldVisitTqlFields::class,
        'field_pending' => FieldPendingTqlFields::class,
        'field_expense' => FieldExpenseTqlFields::class,
        'partner' => PartnerTqlFields::class,
        'product' => ProductTqlFields::class,
        'asset' => AssetTqlFields::class,
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public function fieldsFor(EntityType $entityType): array
    {
        if ($entityType === EntityType::Quotation) {
            return CommercialDocumentTqlFields::forListContext(CommercialDocumentType::Quotation);
        }

        if ($entityType === EntityType::CommercialDocument) {
            return CommercialDocumentTqlFields::forListContext();
        }

        $class = self::FIELDS[$entityType->value] ?? null;

        return $class !== null ? $class::definitions() : [];
    }

    /**
     * Rótulos pt-BR dos campos TQL do módulo.
     *
     * @return array<string, string>
     */
    public function labelsFor(EntityType $entityType): array
    {
        if ($entityType === EntityType::Quotation) {
            return CommercialDocumentTqlFields::labelsForListContext(CommercialDocumentType::Quotation);
        }

        if ($entityType === EntityType::CommercialDocument) {
            return CommercialDocumentTqlFields::labelsForListContext();
        }

        $class = self::FIELDS[$entityType->value] ?? null;

        return $class !== null && method_exists($class, 'labels') ? (array) $class::labels() : [];
    }

    public function matches(Model $record, EntityType $entityType, ?string $tql): bool
    {
        $tql = trim((string) $tql);

        if ($tql === '') {
            return true;
        }

        $fields = $this->fieldsFor($entityType);

        if ($fields === []) {
            return false;
        }

        try {
            $ast = (new TqlParser)->parse((new TqlLexer)->tokenize($tql));
            $query = $record->newQuery()->whereKey($record->getKey());

            return (new SimpleFieldQlCompiler(SimpleFieldQlSchema::compilerFields($fields)))->apply($query, $ast)->exists();
        } catch (TqlException) {
            return false;
        }
    }

    /**
     * Mensagem de erro de sintaxe (null = válida), para validar ao salvar a transição.
     */
    public function validate(EntityType $entityType, ?string $tql, Model $sample): ?string
    {
        $tql = trim((string) $tql);

        if ($tql === '') {
            return null;
        }

        $fields = $this->fieldsFor($entityType);

        if ($fields === []) {
            return 'Este módulo não aceita condição.';
        }

        try {
            $ast = (new TqlParser)->parse((new TqlLexer)->tokenize($tql));
            (new SimpleFieldQlCompiler(SimpleFieldQlSchema::compilerFields($fields)))->apply($sample->newQuery(), $ast);

            return null;
        } catch (TqlException $exception) {
            return $exception->getMessage();
        }
    }
}
