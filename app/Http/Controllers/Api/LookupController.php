<?php

namespace App\Http\Controllers\Api;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PartnerAddressResource;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Ncm;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Operation\TicketService;
use App\Services\Partner\PartnerService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\CodedOptionLabel;
use App\Support\Organization\LocationAccess;
use App\Support\Partner\InactivePartnerGuard;
use App\Support\ProductNameLabel;
use App\Support\ProductStockRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LookupController extends Controller
{
    public function partnerByDocument(string $document, PartnerService $service): JsonResponse
    {
        $partner = $service->findByDocument($document);

        if ($partner === null) {
            return response()->json(['found' => false], 404);
        }

        return response()->json([
            'found' => true,
            'partner' => (new PartnerResource($partner))->resolve(),
        ]);
    }

    public function partnerAddresses(Partner $partner): JsonResponse
    {
        $addresses = $partner->addresses()
            ->orderByDesc('is_primary')
            ->orderBy('type')
            ->get();

        return response()->json([
            'addresses' => PartnerAddressResource::collection($addresses)->resolve(),
        ]);
    }

    public function productAssets(Product $product, Request $request): JsonResponse
    {
        if (! ProductStockRules::hasRentalFleet($product)) {
            return response()->json(['assets' => []]);
        }

        $purpose = (string) $request->query('purpose', 'rental');

        $query = $product->assets()
            ->orderByRaw("CASE WHEN status = 'available' THEN 0 ELSE 1 END")
            ->orderBy('serial_number');

        if (in_array($purpose, ['sale', 'rental', 'shipment'], true)) {
            $query->where('status', AssetStatus::Available->value);
        }

        $search = trim((string) $request->query('q', ''));

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('serial_number', 'like', $like)
                    ->orWhere('asset_tag', 'like', $like);
            });
        }

        $limit = (int) $request->query('limit', 0);

        if ($limit > 0) {
            $query->limit(min($limit, 50));
        }

        $assets = $query->get(['id', 'serial_number', 'asset_tag', 'status']);

        return response()->json([
            'assets' => $assets->map(fn ($asset) => [
                'id' => $asset->id,
                'serial_number' => $asset->serial_number,
                'asset_tag' => $asset->asset_tag,
                'status' => $asset->status,
            ])->values()->all(),
        ]);
    }

    public function search(Request $request, string $entity): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (strlen($q) < 1) {
            return response()->json([]);
        }

        $like = "%{$q}%";
        $activeOnly = $request->boolean('active_only');

        $results = match ($entity) {
            'partners' => Partner::query()
                ->whereNull('merged_into_id')
                ->tap(fn ($query) => $this->applyPartnerLookupSearch($query, $q, $activeOnly))
                ->limit(20)
                ->get([
                    'id',
                    'name',
                    'document',
                    'is_lead',
                    'is_client',
                    'is_supplier',
                    'is_carrier',
                    'is_representative',
                    'is_employee',
                ])
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'label' => trim($p->name.($p->document ? " ({$p->document})" : '')),
                    'is_lead' => (bool) $p->is_lead,
                    'is_client' => (bool) $p->is_client,
                    'is_supplier' => (bool) $p->is_supplier,
                    'is_carrier' => (bool) $p->is_carrier,
                    'is_representative' => (bool) $p->is_representative,
                    'is_employee' => (bool) $p->is_employee,
                ]),
            'products' => Product::query()
                ->when($request->boolean('goods_only'), fn ($query) => $query->where('is_service', false))
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)->orWhere('sku', 'like', $like);
                })
                ->limit(20)
                ->get(['id', 'name', 'sku', 'sale_price', 'is_service'])
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'label' => ProductNameLabel::format($p->name, $p->sku),
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'sale_price' => $p->sale_price,
                    'is_service' => (bool) $p->is_service,
                ]),
            'categories' => ProductCategory::query()
                ->where('name', 'like', $like)
                ->limit(20)
                ->get(['id', 'name'])
                ->map(fn ($c) => ['id' => $c->id, 'label' => $c->name]),
            'users' => User::query()
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)->orWhere('email', 'like', $like);
                })
                ->whereHas('tenants', fn ($query) => $query->where('tenants.id', tenant('id')))
                ->limit(20)
                ->get(['id', 'name', 'email'])
                ->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->name} ({$u->email})"]),
            'branches' => tap(Branch::query()
                ->where('active', true)
                ->where('name', 'like', $like)
                ->limit(20), function ($query) {
                    LocationAccess::resolveForAuthenticatedUser()->constrainBranches($query);
                })
                ->get(['id', 'name'])
                ->map(fn ($b) => ['id' => $b->id, 'label' => $b->name]),
            'warehouses' => tap(Warehouse::query()
                ->where('active', true)
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->limit(20), function ($query) {
                    LocationAccess::resolveForAuthenticatedUser()->constrainWarehouses($query);
                })
                ->get(['id', 'name', 'code'])
                ->map(fn ($w) => ['id' => $w->id, 'label' => trim("{$w->name}".($w->code ? " ({$w->code})" : ''))]),
            'carriers' => Partner::query()
                ->where('is_carrier', true)
                ->whereNull('merged_into_id')
                ->where('name', 'like', $like)
                ->limit(20)
                ->get(['id', 'name'])
                ->map(fn ($p) => ['id' => $p->id, 'label' => $p->name]),
            'clients' => Partner::query()
                ->where('is_client', true)
                ->whereNull('merged_into_id')
                ->tap(fn ($query) => $this->applyPartnerLookupSearch($query, $q, $activeOnly))
                ->limit(20)
                ->get(['id', 'name', 'document'])
                ->map(fn ($p) => ['id' => $p->id, 'label' => trim($p->name.($p->document ? " ({$p->document})" : ''))]),
            'suppliers' => Partner::query()
                ->where('is_supplier', true)
                ->whereNull('merged_into_id')
                ->tap(fn ($query) => $this->applyPartnerLookupSearch($query, $q, $activeOnly))
                ->limit(20)
                ->get(['id', 'name', 'document'])
                ->map(fn ($p) => ['id' => $p->id, 'label' => trim($p->name.($p->document ? " ({$p->document})" : ''))]),
            'representatives' => Partner::query()
                ->where('is_representative', true)
                ->whereNull('merged_into_id')
                ->tap(fn ($query) => $this->applyPartnerLookupSearch($query, $q, $activeOnly))
                ->limit(20)
                ->get(['id', 'name', 'document'])
                ->map(fn ($p) => ['id' => $p->id, 'label' => trim($p->name.($p->document ? " ({$p->document})" : ''))]),
            'documents', 'rentals', 'shippableRentals' => CommercialDocument::query()
                ->when(in_array($entity, ['rentals', 'shippableRentals'], true), fn ($query) => $query->where('type', 'rental'))
                ->when($entity === 'shippableRentals', fn ($query) => $query->shippableForShipment())
                ->where(function ($query) use ($like, $q) {
                    $query->where('number', 'like', $like);

                    if (preg_match('/^[0-9a-f-]{36}$/i', $q)) {
                        $query->orWhere('id', $q);
                    }
                })
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'number', 'type', 'status'])
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'label' => $d->number ?: "#{$d->id}",
                    'number' => $d->number,
                    'type' => $d->type instanceof CommercialDocumentType
                        ? $d->type->value
                        : (string) $d->type,
                ]),
            'sales' => CommercialDocument::query()
                ->where('type', CommercialDocumentType::Sale)
                ->where('status', '!=', 'cancelled')
                ->where(function ($query) use ($like, $q) {
                    $query->where('number', 'like', $like);

                    if (preg_match('/^[0-9a-f-]{36}$/i', $q)) {
                        $query->orWhere('id', $q);
                    }
                })
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'number', 'total'])
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'label' => trim(($d->number ?: "#{$d->id}").' — R$ '.number_format((float) $d->total, 2, ',', '.')),
                    'number' => $d->number,
                    'total' => (float) $d->total,
                ]),
            'costCenters' => CostCenter::query()
                ->where('active', true)
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->limit(20)
                ->get(['id', 'name', 'code'])
                ->map(fn ($c) => ['id' => $c->id, 'label' => CodedOptionLabel::format($c->code, $c->name)]),
            'financialAccounts' => FinancialAccount::query()
                ->where('active', true)
                ->where('name', 'like', $like)
                ->limit(20)
                ->get(['id', 'name'])
                ->map(fn ($a) => ['id' => $a->id, 'label' => $a->name]),
            'financialTitles' => FinancialTitle::query()
                ->where('description', 'like', $like)
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'description'])
                ->map(fn ($t) => ['id' => $t->id, 'label' => $t->description ?: "#{$t->id}"]),
            'chartOfAccounts' => ChartOfAccount::query()
                ->where('active', true)
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->limit(20)
                ->get(['id', 'name', 'code'])
                ->map(fn ($a) => ['id' => $a->id, 'label' => CodedOptionLabel::format($a->code, $a->name)]),
            'ncms' => Ncm::query()
                ->search($q)
                ->orderBy('code')
                ->limit(20)
                ->get(['id', 'code', 'description'])
                ->map(fn (Ncm $ncm) => [
                    'id' => $ncm->id,
                    'label' => CodedOptionLabel::format($ncm->formatted_code, $ncm->description),
                    'code' => $ncm->code,
                    'description' => $ncm->description,
                ]),
            default => collect(),
        };

        return response()->json($results->values());
    }

    public function resolveProductsBySku(Request $request): JsonResponse
    {
        $skus = collect($request->input('skus', []))
            ->map(fn ($sku) => trim((string) $sku))
            ->filter()
            ->unique()
            ->values();

        if ($skus->isEmpty()) {
            return response()->json(['products' => (object) [], 'not_found' => []]);
        }

        if ($skus->count() > 500) {
            return response()->json(['message' => 'Máximo de 500 SKUs por requisição.'], 422);
        }

        $upperSkus = $skus->map(fn ($sku) => mb_strtoupper($sku))->all();

        $products = Product::query()
            ->where('is_service', false)
            ->whereIn(DB::raw('UPPER(sku)'), $upperSkus)
            ->get(['id', 'name', 'sku', 'sale_price']);

        $byUpperSku = $products->keyBy(fn (Product $product) => mb_strtoupper((string) $product->sku));

        $found = [];
        $notFound = [];

        foreach ($skus as $sku) {
            $product = $byUpperSku->get(mb_strtoupper($sku));

            if ($product === null) {
                $notFound[] = $sku;

                continue;
            }

            $found[$sku] = [
                'id' => $product->id,
                'label' => ProductNameLabel::format($product->name, $product->sku),
                'name' => $product->name,
                'sku' => $product->sku,
                'sale_price' => $product->sale_price,
            ];
        }

        return response()->json([
            'products' => $found,
            'not_found' => $notFound,
        ]);
    }

    public function partnerActiveRentals(Partner $partner, Request $request): JsonResponse
    {
        $purpose = (string) $request->query('purpose', 'ticket');

        $statuses = $purpose === 'service_order'
            ? RentalStateMachine::serviceOrderLinkableStatuses()
            : TicketService::ACTIVE_RENTAL_STATUSES;

        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereIn('status', $statuses)
            ->whereHas('parties', fn ($q) => $q
                ->where('partner_id', $partner->id)
                ->whereIn('role', ['customer', 'client']))
            ->orderByDesc('start_date')
            ->limit(50)
            ->get(['id', 'number', 'status', 'branch_id', 'start_date', 'end_date']);

        return response()->json([
            'rentals' => $rentals->map(function ($r) {
                $status = $r->status instanceof \BackedEnum ? $r->status->value : (string) $r->status;
                $statusLabel = RentalStateMachine::statusLabel($status);

                return [
                    'id' => $r->id,
                    'label' => trim(($r->number ?: "#{$r->id}").' · '.$statusLabel),
                    'number' => $r->number,
                    'status' => $status,
                    'status_label' => $statusLabel,
                    'branch_id' => $r->branch_id,
                ];
            })->values()->all(),
        ]);
    }

    public function rentalInvolvedEquipment(CommercialDocument $commercialDocument): JsonResponse
    {
        abort_unless($commercialDocument->type === CommercialDocumentType::Rental, 404);

        $commercialDocument->load(['items.product', 'commitments.asset.product', 'commitments.product']);

        $items = $commercialDocument->items->map(fn ($item) => [
            'type' => 'product',
            'product_id' => $item->product_id,
            'name' => $item->product?->name ?? $item->description ?? 'Item',
            'label' => $item->product?->name ?? $item->description ?? 'Item',
        ]);

        $assets = $commercialDocument->commitments
            ->filter(fn ($c) => $c->asset_id)
            ->map(fn ($c) => [
                'type' => 'asset',
                'asset_id' => $c->asset_id,
                'product_id' => $c->product_id,
                'name' => $c->product?->name ?? $c->asset?->asset_tag ?? 'Equipamento',
                'brand' => $c->asset?->manufacturer,
                'model' => $c->asset?->model,
                'serial' => $c->asset?->serial_number ?: $c->asset?->asset_tag,
                'label' => trim(
                    ($c->asset?->asset_tag ?? $c->asset?->serial_number ?? 'Bem')
                    .($c->product?->name ? " · {$c->product->name}" : ''),
                ),
            ]);

        return response()->json([
            'equipment' => $items->concat($assets)->unique(fn ($e) => ($e['asset_id'] ?? '').'-'.($e['product_id'] ?? ''))->values()->all(),
        ]);
    }

    /**
     * Busca de parceiro por nome/documento. Com `active_only` (autocomplete de documento novo, RN-PAR-05 /
     * QA2-COM-031), os inativos ficam fora; filtros de listagem e cadastros continuam vendo todos.
     */
    private function applyPartnerLookupSearch($query, string $search, bool $activeOnly = false): void
    {
        if ($activeOnly) {
            $query->where(fn ($builder) => $builder->whereNull('status')->orWhere('status', '!=', InactivePartnerGuard::INACTIVE_STATUS));
        }

        $like = "%{$search}%";
        $digits = BrazilianInputNormalizer::digitsOnly($search) ?? '';

        $query->where(function ($builder) use ($like, $digits) {
            $builder->where('name', 'like', $like);

            if ($digits !== '') {
                $builder->orWhere('document_digits', 'like', "%{$digits}%")
                    ->orWhere('document', 'like', $like);
            } else {
                $builder->orWhere('document', 'like', $like);
            }
        });
    }
}
