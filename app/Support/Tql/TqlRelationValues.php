<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FieldActivityType;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Inspection;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\PaymentMethod;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ReturnEntry;
use App\Models\SalesChannel;
use App\Models\ServiceActivity;
use App\Models\Shipment;
use App\Models\TaxGroup;
use App\Models\User;
use App\Services\Status\StatusService;
use App\Support\CodedOptionLabel;
use App\Support\Organization\OrganizationCatalog;

final class TqlRelationValues
{
    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function branches(): array
    {
        return OrganizationCatalog::branches(false);
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function warehouses(): array
    {
        return OrganizationCatalog::warehouses(false);
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function partners(?callable $scope = null): array
    {
        $query = Partner::query()->orderBy('name');

        if ($scope) {
            $scope($query);
        }

        return $query
            ->limit(500)
            ->get(['id', 'name'])
            ->map(fn (Partner $partner) => ['id' => (string) $partner->id, 'name' => $partner->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function products(): array
    {
        return Product::query()
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name'])
            ->map(fn (Product $product) => ['id' => (string) $product->id, 'name' => $product->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function categories(): array
    {
        return ProductCategory::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ProductCategory $category) => ['id' => (string) $category->id, 'name' => $category->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function taxGroups(): array
    {
        return TaxGroup::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (TaxGroup $group) => ['id' => (string) $group->id, 'name' => $group->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function ncms(): array
    {
        return Ncm::query()
            ->orderBy('code')
            ->limit(500)
            ->get(['id', 'code', 'description'])
            ->map(fn (Ncm $ncm) => [
                'id' => (string) $ncm->id,
                'name' => CodedOptionLabel::format($ncm->formatted_code, $ncm->description),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function serviceActivities(): array
    {
        return ServiceActivity::query()
            ->orderBy('description')
            ->get(['id', 'description'])
            ->map(fn (ServiceActivity $activity) => [
                'id' => (string) $activity->id,
                'name' => $activity->description,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function partnerOrigins(): array
    {
        return PartnerOrigin::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (PartnerOrigin $origin) => ['id' => (string) $origin->id, 'name' => $origin->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function partnerClassifications(): array
    {
        return PartnerClassification::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (PartnerClassification $classification) => [
                'id' => (string) $classification->id,
                'name' => $classification->name,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function paymentMethods(): array
    {
        return PaymentMethod::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (PaymentMethod $method) => ['id' => (string) $method->id, 'name' => $method->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function salesChannels(): array
    {
        return SalesChannel::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (SalesChannel $channel) => ['id' => (string) $channel->id, 'name' => $channel->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function chartOfAccounts(): array
    {
        return ChartOfAccount::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (ChartOfAccount $account) => [
                'id' => (string) $account->id,
                'name' => CodedOptionLabel::format($account->code, $account->name),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function users(): array
    {
        return User::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => (string) $user->id, 'name' => $user->name])
            ->all();
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichPartnerFields(array $fields): array
    {
        $fields['partner_origin']['values'] = self::partnerOrigins();
        $fields['partner_classification']['values'] = self::partnerClassifications();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichProductFields(array $fields): array
    {
        if (isset($fields['category'])) {
            $fields['category']['values'] = self::categories();
        }
        if (isset($fields['default_tax_group'])) {
            $fields['default_tax_group']['values'] = self::taxGroups();
        }
        if (isset($fields['ncm'])) {
            $fields['ncm']['values'] = self::ncms();
        }

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichServiceFields(array $fields): array
    {
        if (isset($fields['category'])) {
            $fields['category']['values'] = self::categories();
        }
        if (isset($fields['service_activity'])) {
            $fields['service_activity']['values'] = self::serviceActivities();
        }

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichCommercialDocumentFields(array $fields): array
    {
        if (isset($fields['branch'])) {
            $fields['branch']['values'] = self::branches();
        }

        if (isset($fields['warehouse'])) {
            $fields['warehouse']['values'] = self::warehouses();
        }

        if (isset($fields['sales_channel'])) {
            $fields['sales_channel']['values'] = self::salesChannels();
        }

        if (isset($fields['cost_center'])) {
            $fields['cost_center']['values'] = self::costCenters();
        }

        if (isset($fields['price_table'])) {
            $fields['price_table']['values'] = self::priceTables();
        }

        return $fields;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function costCenters(): array
    {
        return CostCenter::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn ($row) => ['id' => (string) $row->id, 'name' => CodedOptionLabel::format($row->code, $row->name)])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function priceTables(): array
    {
        return PriceTable::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($row) => ['id' => (string) $row->id, 'name' => $row->name])
            ->all();
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFinancialTitleFields(array $fields): array
    {
        $fields['partner']['values'] = self::partners();
        $fields['chart_of_account']['values'] = self::chartOfAccounts();
        $fields['payment_method']['values'] = self::paymentMethods();

        if (isset($fields['cost_center'])) {
            $fields['cost_center']['values'] = self::costCenters();
        }

        if (isset($fields['branch'])) {
            $fields['branch']['values'] = self::branches();
        }

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichShipmentFields(array $fields): array
    {
        $fields['branch']['values'] = self::branches();
        $fields['warehouse']['values'] = self::warehouses();
        $fields['carrier']['values'] = self::partners(fn ($q) => $q->where('is_carrier', true));
        $fields['document']['values'] = self::commercialDocuments();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichBillingCycleFields(array $fields): array
    {
        $fields['sales_channel']['values'] = self::salesChannels();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichMaintenanceFields(array $fields): array
    {
        $fields['asset']['values'] = self::assets();
        $fields['inspection']['values'] = self::inspections();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichReturnEntryFields(array $fields): array
    {
        $fields['document']['values'] = self::commercialDocuments();
        $fields['shipment']['values'] = self::shipments();
        $fields['warehouse']['values'] = self::warehouses();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichInspectionFields(array $fields): array
    {
        $fields['returnEntry']['values'] = self::returnEntries();
        $fields['asset']['values'] = self::assets();
        $fields['inspector']['values'] = self::users();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichCommitmentFields(array $fields): array
    {
        $fields['document']['values'] = self::commercialDocuments();
        $fields['product']['values'] = self::products();
        $fields['asset']['values'] = self::assets();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFiscalDocumentFields(array $fields): array
    {
        $fields['partner']['values'] = self::partners(fn ($q) => $q->where('is_client', true));
        $fields['branch']['values'] = self::branches();
        $fields['document']['values'] = self::commercialDocuments();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichStockBalanceFields(array $fields): array
    {
        $fields['product']['values'] = self::products();
        $fields['warehouse']['values'] = self::warehouses();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichStockMovementFields(array $fields): array
    {
        $fields['product']['values'] = self::products();
        $fields['warehouse']['values'] = self::warehouses();
        $fields['destinationWarehouse']['values'] = self::warehouses();

        if (isset($fields['asset'])) {
            $fields['asset']['values'] = self::assets();
        }

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichAssetFields(array $fields): array
    {
        $fields['warehouse']['values'] = self::warehouses();
        $fields['branch']['values'] = self::branches();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFinancialSettlementFields(array $fields): array
    {
        $fields['title']['values'] = self::financialTitles();
        $fields['financial_account']['values'] = self::financialAccounts();
        $fields['payment_method']['values'] = self::paymentMethods();

        return $fields;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function commercialDocuments(?callable $scope = null): array
    {
        $query = CommercialDocument::query()->orderByDesc('id')->limit(500);

        if ($scope) {
            $scope($query);
        }

        return $query
            ->get(['id', 'number', 'type'])
            ->map(fn (CommercialDocument $doc) => [
                'id' => (string) $doc->id,
                'name' => $doc->number ?: "#{$doc->id}",
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function financialTitles(): array
    {
        return FinancialTitle::query()
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'description'])
            ->map(fn (FinancialTitle $title) => [
                'id' => (string) $title->id,
                'name' => $title->description ?: "#{$title->id}",
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function financialAccounts(): array
    {
        return FinancialAccount::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (FinancialAccount $account) => ['id' => (string) $account->id, 'name' => $account->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function assets(?callable $scope = null): array
    {
        $query = Asset::query()->orderBy('asset_tag');

        if ($scope) {
            $scope($query);
        }

        return $query
            ->limit(500)
            ->get(['id', 'asset_tag', 'serial_number'])
            ->map(fn (Asset $asset) => [
                'id' => (string) $asset->id,
                'name' => $asset->asset_tag ?: ($asset->serial_number ?: "#{$asset->id}"),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function shipments(): array
    {
        return Shipment::query()
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'status', 'scheduled_date'])
            ->map(fn (Shipment $shipment) => [
                'id' => (string) $shipment->id,
                'name' => CodedOptionLabel::format("#{$shipment->id}", $shipment->scheduled_date?->format('d/m/Y')),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function returnEntries(): array
    {
        return ReturnEntry::query()
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'status', 'occurred_at'])
            ->map(fn (ReturnEntry $entry) => [
                'id' => (string) $entry->id,
                'name' => CodedOptionLabel::format("#{$entry->id}", $entry->returned_at?->format('d/m/Y')),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function inspections(): array
    {
        return Inspection::query()
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'status', 'inspected_at'])
            ->map(fn (Inspection $inspection) => [
                'id' => (string) $inspection->id,
                'name' => CodedOptionLabel::format("#{$inspection->id}", $inspection->inspected_at?->format('d/m/Y')),
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function fieldTechnicians(): array
    {
        return FieldTechnician::query()
            ->whereNull('archived_at')
            ->with('partner:id,name')
            ->orderBy('created_at')
            ->limit(500)
            ->get()
            ->map(fn (FieldTechnician $technician) => [
                'id' => (string) $technician->id,
                'name' => $technician->partner?->name ?? "#{$technician->id}",
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function fieldActivityTypes(): array
    {
        return FieldActivityType::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (FieldActivityType $type) => ['id' => (string) $type->id, 'name' => $type->name])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function partnerAddresses(): array
    {
        return PartnerAddress::query()
            ->orderByDesc('updated_at')
            ->limit(500)
            ->get(['id', 'street', 'city', 'state'])
            ->map(function (PartnerAddress $address) {
                $label = collect([$address->street, $address->city, $address->state])
                    ->filter(fn ($part) => filled($part))
                    ->join(', ');

                return [
                    'id' => (string) $address->id,
                    'name' => $label !== '' ? $label : "#{$address->id}",
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFieldVisitFields(array $fields): array
    {
        $fields['serviceOrder']['values'] = self::commercialDocuments(
            fn ($query) => $query->where('type', CommercialDocumentType::ServiceOrder),
        );
        $fields['activityType']['values'] = self::fieldActivityTypes();
        $fields['technician']['values'] = self::fieldTechnicians();
        $fields['address']['values'] = self::partnerAddresses();

        return $fields;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function fieldVisits(): array
    {
        return FieldVisit::query()
            ->whereNull('archived_at')
            ->with('serviceOrder:id,number')
            ->orderByDesc('scheduled_at')
            ->limit(500)
            ->get(['id', 'sequence', 'commercial_document_id'])
            ->map(fn (FieldVisit $visit) => [
                'id' => (string) $visit->id,
                'name' => 'O.S. '.($visit->serviceOrder?->number ?? '—').' · Visita #'.$visit->sequence,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function fieldExpenseStatusValues(): array
    {
        return app(StatusService::class)->tqlCatalog(EntityType::FieldExpense);
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function fieldPublicLinkPurposeValues(): array
    {
        return [
            ['id' => 'tracking', 'name' => 'Tracking O.S.'],
            ['id' => 'service_request', 'name' => 'Solicitação de serviço'],
            ['id' => 'signature', 'name' => 'Assinatura'],
            ['id' => 'quotation', 'name' => 'Orçamento'],
        ];
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFieldPendingFields(array $fields): array
    {
        $fields['serviceOrder']['values'] = self::commercialDocuments(
            fn ($query) => $query->where('type', CommercialDocumentType::ServiceOrder),
        );
        $fields['visit']['values'] = self::fieldVisits();
        $fields['asset']['values'] = self::assets();
        $fields['visible_to_customer']['values'] = [
            ['id' => '1', 'name' => 'Sim'],
            ['id' => '0', 'name' => 'Não'],
        ];

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFieldExpenseFields(array $fields): array
    {
        $fields['technician']['values'] = self::fieldTechnicians();
        $fields['visit']['values'] = self::fieldVisits();
        $fields['status']['values'] = self::fieldExpenseStatusValues();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFieldRecurrenceFields(array $fields): array
    {
        $fields['partner']['values'] = self::partners(fn ($query) => $query->where('is_client', true));
        $fields['activityType']['values'] = self::fieldActivityTypes();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFieldAbsenceFields(array $fields): array
    {
        $fields['technician']['values'] = self::fieldTechnicians();

        return $fields;
    }

    /**
     * @param  array<string, array{column: string, kind: string, values?: array}>  $fields
     * @return array<string, array{column: string, kind: string, values?: array}>
     */
    public static function enrichFieldPublicLinkFields(array $fields): array
    {
        $fields['purpose']['values'] = self::fieldPublicLinkPurposeValues();

        return $fields;
    }
}
