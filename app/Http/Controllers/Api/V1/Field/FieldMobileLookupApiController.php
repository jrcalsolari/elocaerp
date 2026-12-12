<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FieldActivityType;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\Product;
use App\Services\Integrations\ReceitaWsService;
use App\Services\Integrations\ViaCepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class FieldMobileLookupApiController extends Controller
{
    public function customers(Request $request): JsonResponse
    {
        if (! $request->user()?->can('field.dispatch.view') && ! $request->user()?->can('field.visits.view')) {
            abort(403);
        }

        $q = trim((string) $request->query('q', ''));

        $query = Partner::query()
            ->where('is_client', true)
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(30);

        if ($q !== '') {
            $query->where(function ($builder) use ($q) {
                $builder->where('name', 'like', "%{$q}%")
                    ->orWhere('legal_name', 'like', "%{$q}%");
            });
        }

        $items = $query->get(['id', 'name', 'legal_name'])
            ->map(fn (Partner $partner) => [
                'id' => $partner->id,
                'name' => $partner->name ?: $partner->legal_name,
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function partnerAddresses(Request $request): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $data = $request->validate([
            'partner_id' => ['required', 'uuid', Rule::exists('partners', 'id')],
        ]);

        $items = PartnerAddress::query()
            ->where('partner_id', $data['partner_id'])
            ->orderByDesc('is_primary')
            ->orderBy('street')
            ->limit(50)
            ->get()
            ->map(fn (PartnerAddress $address) => [
                'id' => $address->id,
                'label' => trim(collect([
                    $address->street,
                    $address->number,
                    $address->district,
                    $address->city,
                ])->filter()->implode(', ')) ?: 'Endereço',
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function cep(Request $request, string $cep, ViaCepService $service): JsonResponse
    {
        if (! $request->user()?->can('field.visits.view') && ! $request->user()?->can('field.visits.update')) {
            abort(403);
        }

        try {
            $result = $service->lookup($cep);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Consulta de CEP indisponível — preencha manualmente.'], 503);
        }

        if ($result === null) {
            return response()->json(['message' => 'CEP não encontrado — preencha manualmente.'], 404);
        }

        return response()->json($result);
    }

    public function cnpj(Request $request, string $cnpj, ReceitaWsService $service): JsonResponse
    {
        if (! $request->user()?->can('field.visits.view') && ! $request->user()?->can('field.visits.update')) {
            abort(403);
        }

        try {
            $result = $service->lookup($cnpj);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        if ($result === null) {
            return response()->json(['message' => 'CNPJ não encontrado — preencha manualmente.'], 404);
        }

        return response()->json($result);
    }

    public function catalogProducts(Request $request): JsonResponse
    {
        if (! $request->user()?->can('field.visits.view') && ! $request->user()?->can('field.visits.update')) {
            abort(403);
        }

        $q = trim((string) $request->query('q', ''));

        $query = Product::query()
            ->where('field_catalog', true)
            ->orderBy('name')
            ->limit(30);

        if ($q !== '') {
            $query->where(function ($builder) use ($q) {
                $builder->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%");
            });
        }

        $items = $query->get(['id', 'name', 'sku', 'unit', 'sale_price'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'sale_price' => $product->sale_price !== null ? (float) $product->sale_price : null,
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function activityTypes(): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $items = FieldActivityType::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get(['id', 'name', 'color'])
            ->map(fn (FieldActivityType $type) => $type->only(['id', 'name', 'color']))
            ->values();

        return response()->json(['data' => $items]);
    }

    public function branches(): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $items = Branch::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Branch $branch) => $branch->only(['id', 'name']))
            ->values();

        return response()->json(['data' => $items]);
    }
}
