<?php

namespace App\Support\Status;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use Illuminate\Database\Eloquent\Model;

/**
 * Permissão exigida para mudar a situação de um registro pela rota genérica de transição:
 * a mesma de alterar o registro na tela dele.
 */
class StatusPermissionMap
{
    /** @var array<string, string> */
    private const BY_MODULE = [
        'sale' => 'commercial.sales.update',
        'quotation' => 'commercial.quotations.update',
        'rental' => 'commercial.rentals.update',
        'purchase' => 'operation.purchases.update',
        'purchase_quote' => 'operation.purchase_quotes.update',
        'service_order' => 'operation.service_orders.update',
        'ticket' => 'tickets.update',
        'shipment' => 'operation.shipments.update',
        'stock_return' => 'operation.rental_returns.update',
        'inspection' => 'operation.inspections.update',
        'field_visit' => 'field.visits.update',
        'field_pending' => 'field.pendings.update',
        'field_expense' => 'field.expenses.update',
        'product' => 'products.update',
        'asset' => 'products.equipments.update',
        'inbound_webhook' => 'platform.inbound_webhooks.update',
    ];

    public function __construct(private readonly StatusModuleRegistry $modules) {}

    public function updatePermissionFor(Model $record): ?string
    {
        $entityType = $this->modules->entityTypeForRecord($record);

        if ($entityType === null) {
            return null;
        }

        if ($record instanceof FinancialTitle) {
            $type = $record->type instanceof FinancialTitleType ? $record->type->value : (string) $record->type;

            return $type === 'payable' ? 'financial.payables.update' : 'financial.receivables.update';
        }

        if ($entityType === EntityType::CommercialDocument && $record instanceof CommercialDocument) {
            $type = $record->type instanceof CommercialDocumentType ? $record->type : CommercialDocumentType::tryFrom((string) $record->type);

            return match ($type) {
                CommercialDocumentType::Negotiation => 'commercial.negotiations.update',
                CommercialDocumentType::Proposal => 'commercial.proposals.update',
                CommercialDocumentType::Reservation => 'operation.commitments.update',
                default => null,
            };
        }

        return self::BY_MODULE[$entityType->value] ?? null;
    }
}
