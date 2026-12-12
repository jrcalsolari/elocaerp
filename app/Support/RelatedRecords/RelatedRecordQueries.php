<?php

namespace App\Support\RelatedRecords;

use App\Enums\CommercialDocumentType;
use App\Models\Asset;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Damage;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\OperationalCommitment;
use App\Models\PriceTableItem;
use App\Models\ProductBomItem;
use App\Models\ProductSupplier;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Substitution;
use Illuminate\Database\Eloquent\Builder;

final class RelatedRecordQueries
{
    /**
     * @param  array<string, mixed>  $definition
     */
    public static function build(array $definition, string $context, string $recordId): Builder
    {
        $profile = (string) ($definition['profile'] ?? '');

        return match ($profile) {
            'commercial_document' => self::commercialDocumentQuery($definition, $context, $recordId),
            'financial_title' => FinancialTitle::query()
                ->where('partner_id', $recordId)
                ->with(['commercialDocument:id,number,type', 'partner:id,name']),
            'fiscal_document' => self::fiscalDocumentQuery($definition, $context, $recordId),
            'billing_cycle' => self::billingCycleQuery($context, $recordId),
            'shipment' => self::shipmentQuery($definition, $context, $recordId),
            'return' => self::returnQuery($definition, $context, $recordId),
            'inspection' => self::inspectionQuery($definition, $context, $recordId),
            'maintenance' => self::maintenanceQuery($definition, $context, $recordId),
            'stock_movement' => self::stockMovementQuery($definition, $context, $recordId),
            'stock_balance' => StockBalance::query()
                ->where('product_id', $recordId)
                ->with(['warehouse:id,name']),
            'operational_commitment' => self::commitmentQuery($definition, $context, $recordId),
            'movement_item' => self::movementItemQuery($definition, $context, $recordId),
            'product_supplier' => ProductSupplier::query()
                ->where('partner_id', $recordId)
                ->with(['product:id,name,sku']),
            'asset_supplier' => Asset::query()
                ->where('supplier_id', $recordId)
                ->with(['product:id,name,sku', 'warehouse:id,name']),
            'price_table_item' => PriceTableItem::query()
                ->where('product_id', $recordId)
                ->with(['priceTable:id,name,purpose,period_brackets', 'periods']),
            'product_bom' => ProductBomItem::query()
                ->where('component_product_id', $recordId)
                ->with(['product:id,name,sku']),
            'damage' => self::damageQuery($context, $recordId),
            'substitution' => self::substitutionQuery($definition, $context, $recordId),
            default => throw new \InvalidArgumentException("Perfil de listagem relacionada desconhecido: {$profile}"),
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function commercialDocumentQuery(array $definition, string $context, string $recordId): Builder
    {
        $type = CommercialDocumentType::from((string) $definition['document_type']);
        $scope = $definition['scope'] ?? null;

        $query = CommercialDocument::query()
            ->where('type', $type->value)
            ->with(['branch:id,name', 'parties.partner:id,name']);

        if ($scope === 'product_items') {
            return $query
                ->whereHas('items', fn (Builder $items) => $items->where('product_id', $recordId))
                ->with(['items' => fn ($q) => $q->where('product_id', $recordId)->limit(1)]);
        }

        if ($scope === 'product_ticket') {
            return $query->where(function (Builder $outer) use ($recordId) {
                $outer->whereHas('items', fn (Builder $items) => $items->where('product_id', $recordId))
                    ->orWhereHas('asset', fn (Builder $asset) => $asset->where('product_id', $recordId));
            });
        }

        if ($scope === 'asset_document') {
            return $query->where('asset_id', $recordId);
        }

        $partyRoles = $definition['party_roles'] ?? ['customer', 'client'];

        return $query->whereHas(
            'parties',
            fn (Builder $parties) => $parties
                ->where('partner_id', $recordId)
                ->whereIn('role', $partyRoles),
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function fiscalDocumentQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? null;

        if ($scope === 'product_items') {
            return FiscalDocument::query()
                ->whereHas('items', fn (Builder $items) => $items->where('product_id', $recordId))
                ->with(['partner:id,name', 'branch:id,name', 'commercialDocument:id,number,type']);
        }

        if ($scope === 'carrier_fiscal') {
            return FiscalDocument::query()
                ->whereHas('commercialDocument.operationalShipments.parties', fn (Builder $parties) => $parties->where('role', 'carrier')->where('partner_id', $recordId))
                ->with(['partner:id,name', 'branch:id,name', 'commercialDocument:id,number,type']);
        }

        return FiscalDocument::query()
            ->where('partner_id', $recordId)
            ->with(['partner:id,name', 'branch:id,name', 'commercialDocument:id,number,type']);
    }

    private static function billingCycleQuery(string $context, string $recordId): Builder
    {
        if ($context === 'product') {
            return BillingCycle::query()
                ->whereHas('commercialDocument.items', fn (Builder $items) => $items->where('product_id', $recordId))
                ->with(['commercialDocument:id,number,type']);
        }

        return BillingCycle::query()
            ->whereHas(
                'commercialDocument.parties',
                fn (Builder $parties) => $parties
                    ->where('partner_id', $recordId)
                    ->whereIn('role', ['customer', 'client']),
            )
            ->with(['commercialDocument:id,number,type']);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function shipmentQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'carrier';

        $query = Shipment::query()
            ->with(['originDocument:id,number,type', 'warehouse:id,name', 'branch:id,name', 'carrierParty.partner:id,name']);

        if ($scope === 'carrier') {
            return $query->whereHas('parties', fn (Builder $parties) => $parties->where('role', 'carrier')->where('partner_id', $recordId));
        }

        return $query->whereHas(
            'originDocument.parties',
            fn (Builder $parties) => $parties
                ->where('partner_id', $recordId)
                ->whereIn('role', ['customer', 'client']),
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function returnQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'carrier';

        $query = ReturnEntry::query()
            ->with(['originDocument:id,number,type', 'warehouse:id,name', 'branch:id,name', 'carrierParty.partner:id,name']);

        if ($scope === 'carrier') {
            return $query->whereHas('parties', fn (Builder $parties) => $parties->where('role', 'carrier')->where('partner_id', $recordId));
        }

        return $query->whereHas(
            'originDocument.parties',
            fn (Builder $parties) => $parties
                ->where('partner_id', $recordId)
                ->whereIn('role', ['customer', 'client']),
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function inspectionQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'partner_customer';

        $query = Inspection::query()->with(['asset:id,serial_number,asset_tag', 'returnEntry.originDocument:id,number']);

        if ($scope === 'asset') {
            return $query->where('asset_id', $recordId);
        }

        if ($scope === 'product_assets') {
            return $query->where('asset_id', '!=', null)
                ->whereIn('asset_id', Asset::query()->where('product_id', $recordId)->select('id'));
        }

        return $query->whereHas(
            'returnEntry.originDocument.parties',
            fn (Builder $parties) => $parties
                ->where('partner_id', $recordId)
                ->whereIn('role', ['customer', 'client']),
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function maintenanceQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'partner_customer';

        $query = Maintenance::query()->with(['asset:id,serial_number', 'commercialDocument:id,number,type']);

        if ($scope === 'asset') {
            return $query->where('asset_id', $recordId);
        }

        if ($scope === 'product_assets') {
            return $query->where('asset_id', '!=', null)
                ->whereIn('asset_id', Asset::query()->where('product_id', $recordId)->select('id'));
        }

        return $query->whereHas(
            'commercialDocument.parties',
            fn (Builder $parties) => $parties
                ->where('partner_id', $recordId)
                ->whereIn('role', ['customer', 'client']),
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function stockMovementQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? null;

        $query = StockMovement::query()->with(['warehouse:id,name', 'product:id,name,sku', 'asset:id,serial_number,asset_tag']);

        if ($scope === 'asset') {
            return $query->where('asset_id', $recordId);
        }

        if ($scope === 'asset_sale') {
            return $query
                ->where('asset_id', $recordId)
                ->whereIn('type', ['exit', 'adjustment']);
        }

        return $query->where('product_id', $recordId);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function commitmentQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'product';

        $query = OperationalCommitment::query()
            ->with(['originDocument:id,number,type,status', 'product:id,name,sku', 'asset:id,serial_number,asset_tag']);

        if ($scope === 'asset_rental') {
            return $query
                ->where('asset_id', $recordId)
                ->whereHas('originDocument', fn (Builder $doc) => $doc->where('type', CommercialDocumentType::Rental->value));
        }

        if ($scope === 'asset') {
            return $query->where('asset_id', $recordId);
        }

        return $query->where(function (Builder $outer) use ($recordId) {
            $outer->where('reservation_product_id', $recordId)
                ->orWhereHas('asset', fn (Builder $asset) => $asset->where('product_id', $recordId));
        });
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function movementItemQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'product';

        $query = CommercialDocumentItem::query()
            ->with([
                'document' => fn ($q) => $q->with(['originDocument:id,number,type', 'warehouse:id,name', 'carrierParty.partner:id,name']),
                'product:id,name,sku',
                'asset:id,serial_number,asset_tag',
            ]);

        if ($scope === 'asset_shipment') {
            return $query
                ->where('asset_id', $recordId)
                ->whereHas('document', fn (Builder $movement) => $movement->where('type', CommercialDocumentType::Shipment->value));
        }

        if ($scope === 'asset_return') {
            return $query
                ->where('asset_id', $recordId)
                ->whereHas('document', fn (Builder $movement) => $movement->where('type', CommercialDocumentType::RentalReturn->value));
        }

        if ($scope === 'asset') {
            return $query->where('asset_id', $recordId);
        }

        return $query->where(function (Builder $outer) use ($recordId) {
            $outer->where('product_id', $recordId)
                ->orWhereHas('asset', fn (Builder $asset) => $asset->where('product_id', $recordId));
        });
    }

    private static function damageQuery(string $context, string $recordId): Builder
    {
        $query = Damage::query()->with(['inspection:id,status']);

        if ($context === 'asset') {
            return $query->where('asset_id', $recordId);
        }

        return $query->whereIn('asset_id', Asset::query()->where('product_id', $recordId)->select('id'));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function substitutionQuery(array $definition, string $context, string $recordId): Builder
    {
        $scope = $definition['scope'] ?? 'product_assets';

        $query = Substitution::query()->with(['document:id,number,type']);

        if ($scope === 'asset_substitution') {
            return $query->where(function (Builder $outer) use ($recordId) {
                $outer->where('original_asset_id', $recordId)
                    ->orWhere('replacement_asset_id', $recordId);
            });
        }

        return $query->where(function (Builder $outer) use ($recordId) {
            $outer->whereHas('document', fn (Builder $doc) => $doc->whereHas(
                'items',
                fn (Builder $items) => $items->where('product_id', $recordId),
            ))
                ->orWhereIn('original_asset_id', Asset::query()->where('product_id', $recordId)->select('id'))
                ->orWhereIn('replacement_asset_id', Asset::query()->where('product_id', $recordId)->select('id'));
        });
    }
}
