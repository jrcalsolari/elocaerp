<?php

namespace App\Services\Relation;

use App\Http\Controllers\Catalog\Concerns\InteractsWithCatalogPages;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartnerPages;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FiscalCfop;
use App\Models\FiscalNbs;
use App\Models\Ncm;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ReturnEntry;
use App\Models\SalesChannel;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomField\CustomFieldService;
use App\Services\Status\StatusService;
use App\Support\Operation\RentalShipmentLookup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

class RelationModalResolver
{
    use InteractsWithCatalogPages;
    use InteractsWithPartnerPages;

    public function __construct(
        protected CustomFieldService $customFields,
        protected StatusService $statuses,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resolve(string $entityKey, Request $request): array
    {
        $config = config("relation_entities.{$entityKey}");

        if (! $config) {
            throw new InvalidArgumentException("Entidade de relação desconhecida: {$entityKey}");
        }

        $modal = $request->input('_modal', 'create');
        $recordId = $request->input('_record');

        return match ($config['kind']) {
            'lookup' => $this->resolveLookup($config, $modal, $recordId),
            'paymentMethod' => $this->resolveRecordForm($modal, $recordId, PaymentMethod::class),
            'productCategory' => $this->resolveProductCategory($modal, $recordId),
            'taxGroup' => $this->resolveRecordForm($modal, $recordId, TaxGroup::class),
            'serviceActivity' => $this->resolveServiceActivity($modal, $recordId),
            'operationNature' => $this->resolveOperationNature($modal, $recordId),
            'ncm' => $this->resolveRecordForm($modal, $recordId, Ncm::class),
            'branch' => $this->resolveRecordForm($modal, $recordId, Branch::class),
            'warehouse' => $this->resolveWarehouse($modal, $recordId),
            'chartOfAccount' => $this->resolveChartOfAccount($modal, $recordId),
            'financialAccount' => $this->resolveRecordForm($modal, $recordId, FinancialAccount::class),
            'user' => $this->resolveUser($modal, $recordId),
            'partner', 'client', 'carrier', 'supplierPartner', 'representative' => $this->resolvePartner($modal, $recordId, $config['kind']),
            'product', 'serviceProduct' => $this->resolveCatalogItem($config['kind'], $modal, $recordId),
            'commercialDocument' => $this->resolveCommercialDocument($modal),
            'shipment' => $this->resolveShipment($modal),
            'returnEntry' => $this->resolveReturnEntry($modal),
            'inspection' => $this->resolveInspection($modal),
            'financialTitle' => $this->resolveFinancialTitle($modal),
            'asset' => $this->resolveAsset($modal, $recordId),
            default => throw new InvalidArgumentException("Kind não suportado: {$config['kind']}"),
        };
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function resolveLookup(array $config, string $modal, mixed $recordId): array
    {
        /** @var class-string<Model> $modelClass */
        $modelClass = $config['model'];
        $record = null;

        if ($modal === 'edit' && $recordId) {
            $record = $modelClass::query()->findOrFail($recordId);
        }

        return [
            'fields' => $config['fields'],
            'routes' => $config['routes'],
            'record' => $record,
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array<string, mixed>
     */
    protected function resolveRecordForm(string $modal, mixed $recordId, string $modelClass): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? $modelClass::query()->findOrFail($recordId)
            : null;

        return ['record' => $record];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveServiceActivity(string $modal, mixed $recordId): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? ServiceActivity::query()->findOrFail($recordId)
            : null;

        return [
            'record' => $record,
            'nbsCodes' => FiscalNbs::query()->orderBy('code')->get(['code', 'description']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveOperationNature(string $modal, mixed $recordId): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? OperationNature::query()->findOrFail($recordId)
            : null;

        $taxGroups = TaxGroup::query()->where('active', true)->orderBy('name')->get(['id', 'name']);

        return [
            'record' => $record,
            'taxGroups' => $taxGroups,
            'cfopCodes' => FiscalCfop::query()->where('active', true)->orderBy('code')->get(['code', 'description']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProductCategory(string $modal, mixed $recordId): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? ProductCategory::query()->findOrFail($recordId)
            : null;

        return [
            'record' => $record,
            'parentOptions' => ProductCategory::query()
                ->where('active', true)
                ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveWarehouse(string $modal, mixed $recordId): array
    {
        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $record = ($modal === 'edit' && $recordId)
            ? Warehouse::query()->findOrFail($recordId)
            : null;

        return [
            'record' => $record,
            'branches' => $branches,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveChartOfAccount(string $modal, mixed $recordId): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? ChartOfAccount::query()->findOrFail($recordId)
            : null;

        return [
            'record' => $record,
            'parentOptions' => ChartOfAccount::query()
                ->where('active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveUser(string $modal, mixed $recordId): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? User::query()->findOrFail($recordId)
            : null;

        return [
            'record' => $record,
            'roles' => ['admin', 'manager', 'operator'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolvePartner(string $modal, mixed $recordId, string $kind): array
    {
        if ($modal === 'edit' && $recordId) {
            return $this->partnerEditModalProps((string) $recordId, $this->customFields, $this->statuses);
        }

        $props = $this->partnerFormProps($this->customFields, $this->statuses);

        if ($kind === 'client') {
            $props['fixedRoleFlag'] = 'is_client';
        } elseif ($kind === 'carrier') {
            $props['fixedRoleFlag'] = 'is_carrier';
        } elseif ($kind === 'supplierPartner') {
            $props['fixedRoleFlag'] = 'is_supplier';
        } elseif ($kind === 'representative') {
            $props['fixedRoleFlag'] = 'is_representative';
        }

        return $props;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveCatalogItem(string $kind, string $modal, mixed $recordId): array
    {
        if ($kind === 'serviceProduct') {
            if ($modal === 'edit' && $recordId) {
                $service = Product::query()->catalogServices()->findOrFail($recordId);
                $service->load(['category', 'serviceActivity']);

                return [
                    'service' => $service->toArray(),
                    ...$this->serviceFormProps($this->customFields, $this->statuses),
                ];
            }

            return $this->serviceFormProps($this->customFields, $this->statuses);
        }

        if ($modal === 'edit' && $recordId) {
            $product = Product::query()->catalogProducts()->findOrFail($recordId);
            $product->load(['category', 'defaultTaxGroup', 'variants', 'suppliers', 'bomItems', 'attachments']);
            $payload = $product->toArray();
            $payload['bom_items'] = $product->bomItems;

            return [
                'product' => $payload,
                'attachments' => $product->attachments,
                ...$this->productFormProps($this->customFields, $this->statuses, $product),
            ];
        }

        return $this->productFormProps($this->customFields, $this->statuses);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveCommercialDocument(string $modal): array
    {
        return [
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->catalogProducts()->orderBy('name')->get(['id', 'name', 'control_mode', 'sale_price', 'is_service']),
            'serviceProducts' => Product::query()->catalogServices()->orderBy('name')->get(['id', 'name', 'sale_price', 'is_service']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'salesChannels' => SalesChannel::activeCatalog(),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
            'representatives' => Partner::query()->where('is_representative', true)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name', 'document', 'email', 'phone', 'type']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveShipment(string $modal): array
    {
        return [
            'documents' => CommercialDocument::query()->latest()->limit(50)->get(['id', 'number', 'type', 'status']),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku', 'control_mode']),
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveReturnEntry(string $modal): array
    {
        return [
            'documents' => CommercialDocument::query()->latest()->limit(50)->get(['id', 'number', 'type', 'status']),
            'shipments' => RentalShipmentLookup::options(),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku', 'control_mode']),
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveInspection(string $modal): array
    {
        return [
            'returns' => ReturnEntry::query()->latest()->limit(50)->get(['id', 'status', 'occurred_at']),
            'assets' => Asset::query()->with('product:id,name')->orderBy('asset_tag')->get(['id', 'asset_tag', 'serial_number', 'product_id']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveFinancialTitle(string $modal): array
    {
        return [
            'partners' => Partner::query()->orderBy('name')->limit(50)->get(['id', 'name']),
            'documents' => CommercialDocument::query()->orderByDesc('id')->limit(50)->get(['id', 'number', 'type']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveAsset(string $modal, mixed $recordId): array
    {
        $record = ($modal === 'edit' && $recordId)
            ? Asset::query()->with('product:id,name')->findOrFail($recordId)
            : null;

        return ['record' => $record];
    }
}
