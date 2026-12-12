<?php

namespace App\Services\Field;

use App\Models\CommercialDocument;
use App\Models\FieldFormTemplate;
use App\Models\FieldPending;
use App\Models\FieldStorageRequest;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FieldVisitAsset;
use App\Models\Product;
use App\Models\StockBalance;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;
use App\Support\Field\FieldVisitMobilePresenter;
use Illuminate\Http\Request;

class FieldSyncPullService
{
    public function __construct(
        private readonly FieldTechnicianResolver $technicians,
        private readonly FieldModuleRegistry $modules,
        private readonly TenantSettingService $tenantSettings,
        private readonly FieldBackpackService $backpacks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function pull(Request $request): array
    {
        $since = $request->date('since') ?? now()->subDays(14);
        $technician = $this->technicians->forUser($request->user());
        $sections = array_filter(array_map('trim', explode(',', (string) $request->input('sections', 'visits,service_orders,form_templates,backpack,catalog'))));

        $payload = [
            'version' => 2,
            'cursor' => now()->toIso8601String(),
            'since' => $since->toIso8601String(),
        ];

        if (in_array('visits', $sections, true)) {
            $payload['visits'] = $this->pullVisits($request, $technician, $since);
        }

        if (in_array('service_orders', $sections, true)) {
            $payload['service_orders'] = $this->pullServiceOrders($technician, $since);
        }

        if (in_array('form_templates', $sections, true)) {
            $payload['form_templates'] = FieldFormTemplate::query()
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get(['id', 'name', 'schema', 'updated_at'])
                ->map(fn (FieldFormTemplate $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'schema' => $t->schema,
                    'updated_at' => $t->updated_at?->toIso8601String(),
                ])
                ->values()
                ->all();
        }

        if (in_array('backpack', $sections, true) && $technician !== null && $this->modules->isEnabled('stock')) {
            $payload['backpack'] = $this->pullBackpack($technician);
        }

        if (in_array('catalog', $sections, true)) {
            $payload['catalog'] = Product::query()
                ->where('field_catalog', true)
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'sku', 'is_service', 'updated_at'])
                ->map(fn (Product $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'is_service' => (bool) $p->is_service,
                    'updated_at' => $p->updated_at?->toIso8601String(),
                ])
                ->values()
                ->all();
        }

        if (in_array('assets', $sections, true)) {
            $payload['assets'] = $this->pullVisitAssets($technician, $since);
        }

        if (in_array('pendings', $sections, true)) {
            $payload['pendings'] = $this->pullPendings($technician, $since);
        }

        if (in_array('storage_requests', $sections, true)) {
            $payload['storage_requests'] = $this->pullStorageRequests($technician, $since);
        }

        $payload['mobile_policy'] = FieldMobilePolicy::forTechnician($this->tenantSettings, $technician);

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pullVisits(Request $request, ?FieldTechnician $technician, \DateTimeInterface $since): array
    {
        return FieldVisit::query()
            ->with([
                'serviceOrder:id,number,priority,notes,status',
                'serviceOrder.items.product:id,name,sku,is_service',
                'address.partner:id,name',
                'activityType:id,name,color',
                'statusEvents',
            ])
            ->whereNull('archived_at')
            ->where('updated_at', '>=', $since)
            ->when($request->boolean('mine', true), function ($q) use ($technician) {
                if ($technician === null) {
                    $q->whereRaw('0 = 1');

                    return;
                }
                $q->where('responsible_technician_id', $technician->id);
            })
            ->orderBy('updated_at')
            ->limit(300)
            ->get()
            ->map(fn (FieldVisit $visit) => FieldVisitMobilePresenter::detail($visit))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pullServiceOrders(?FieldTechnician $technician, \DateTimeInterface $since): array
    {
        if ($technician === null) {
            return [];
        }

        $documentIds = FieldVisit::query()
            ->where('responsible_technician_id', $technician->id)
            ->whereNull('archived_at')
            ->where('updated_at', '>=', $since)
            ->whereNotNull('commercial_document_id')
            ->pluck('commercial_document_id')
            ->unique()
            ->values();

        if ($documentIds->isEmpty()) {
            return [];
        }

        return CommercialDocument::query()
            ->with(['items.product:id,name,sku,is_service'])
            ->whereIn('id', $documentIds)
            ->get()
            ->map(fn ($doc) => [
                'id' => $doc->id,
                'number' => $doc->number,
                'status' => $doc->status instanceof \BackedEnum ? $doc->status->value : (string) $doc->status,
                'updated_at' => $doc->updated_at?->toIso8601String(),
                'items' => $doc->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'commercial_intent' => $item->commercial_intent?->value ?? $item->commercial_intent,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'total' => (float) $item->total,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pullBackpack(FieldTechnician $technician): ?array
    {
        $warehouse = $this->backpacks->ensureForTechnician($technician);
        if ($warehouse === null) {
            return null;
        }

        $balances = StockBalance::query()
            ->with('product:id,name,sku')
            ->where('warehouse_id', $warehouse->id)
            ->get();

        return [
            'warehouse_id' => $warehouse->id,
            'name' => $warehouse->name,
            'balances' => $balances->map(fn (StockBalance $b) => [
                'product_id' => $b->product_id,
                'product_name' => $b->product?->name,
                'quantity' => (float) $b->quantity,
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pullVisitAssets(?FieldTechnician $technician, \DateTimeInterface $since): array
    {
        if ($technician === null || ! $this->modules->isEnabled('equipments')) {
            return [];
        }

        $visitIds = FieldVisit::query()
            ->where('responsible_technician_id', $technician->id)
            ->whereNull('archived_at')
            ->where('updated_at', '>=', $since)
            ->pluck('id');

        if ($visitIds->isEmpty()) {
            return [];
        }

        return FieldVisitAsset::query()
            ->with('asset.product:id,name')
            ->whereIn('field_visit_id', $visitIds)
            ->where('updated_at', '>=', $since)
            ->orderBy('updated_at')
            ->limit(500)
            ->get()
            ->map(fn (FieldVisitAsset $row) => [
                'id' => $row->id,
                'field_visit_id' => $row->field_visit_id,
                'asset_id' => $row->asset_id,
                'asset_tag' => $row->asset?->asset_tag,
                'serial_number' => $row->asset?->serial_number,
                'product_name' => $row->asset?->product?->name,
                'installed_at' => $row->installed_at?->toIso8601String(),
                'updated_at' => $row->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pullPendings(?FieldTechnician $technician, \DateTimeInterface $since): array
    {
        if ($technician === null) {
            return [];
        }

        return FieldPending::query()
            ->whereNull('resolved_at')
            ->where('updated_at', '>=', $since)
            ->whereHas('visit', fn ($q) => $q->where('responsible_technician_id', $technician->id))
            ->orderBy('updated_at')
            ->limit(200)
            ->get(['id', 'field_visit_id', 'title', 'description', 'status', 'due_at', 'updated_at'])
            ->map(fn (FieldPending $p) => [
                'id' => $p->id,
                'field_visit_id' => $p->field_visit_id,
                'title' => $p->title,
                'description' => $p->description,
                'status' => $p->status,
                'due_at' => $p->due_at?->toIso8601String(),
                'updated_at' => $p->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pullStorageRequests(?FieldTechnician $technician, \DateTimeInterface $since): array
    {
        if ($technician === null) {
            return [];
        }

        return FieldStorageRequest::query()
            ->with('product:id,name,sku')
            ->where('field_technician_id', $technician->id)
            ->where('updated_at', '>=', $since)
            ->orderBy('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (FieldStorageRequest $r) => [
                'id' => $r->id,
                'field_visit_id' => $r->field_visit_id,
                'product_id' => $r->product_id,
                'product_name' => $r->product?->name,
                'quantity' => (float) $r->quantity,
                'status' => $r->status,
                'updated_at' => $r->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
