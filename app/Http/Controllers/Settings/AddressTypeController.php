<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Controllers\Settings\Concerns\ValidatesUniqueLookupName;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\AddressType;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AddressTypeController extends Controller
{
    use DestroysLookupItem;
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use RendersLookupIndex;
    use ValidatesUniqueLookupName;

    private const FIELDS = [
        ['key' => 'name', 'label' => 'Nome', 'required' => true],
        ['key' => 'is_primary', 'label' => 'Tipo principal', 'type' => 'boolean'],
    ];

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderLookupIndex(
            $request,
            $tql,
            AddressType::class,
            'Tipos de endereço',
            'tipo de endereço',
            self::FIELDS,
            [
                'store' => 'settings.address-types.store',
                'update' => 'settings.address-types.update',
                'destroy' => 'settings.address-types.destroy',
                'bulkDestroy' => 'settings.address-types.bulk-destroy',
            ],
            ['name', 'active', 'is_primary', 'created_at'],
            'address-types',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'address-types');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('address_types'),
            'active' => ['boolean'],
            'is_primary' => ['boolean'],
        ]);

        $record = DB::transaction(function () use ($validated) {
            if (! empty($validated['is_primary'])) {
                AddressType::clearOtherPrimaries();
            }

            return AddressType::query()->create($validated);
        });

        return $this->backWithRelationSaved($request, 'addressType', $record, 'Tipo de endereço criado.');
    }

    public function update(Request $request, AddressType $addressType): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->uniqueNameRules('address_types', $addressType->id, false),
            'active' => ['boolean'],
            'is_primary' => ['boolean'],
        ]);

        if (array_key_exists('is_primary', $validated) && empty($validated['is_primary']) && $addressType->is_primary) {
            return back()->withErrors([
                'is_primary' => 'Não é possível desmarcar o tipo principal. Defina outro tipo como principal primeiro.',
            ]);
        }

        DB::transaction(function () use ($addressType, $validated) {
            if (! empty($validated['is_primary'])) {
                AddressType::clearOtherPrimaries($addressType->id);
            }

            $addressType->update($validated);
        });

        return $this->backWithRelationSaved($request, 'addressType', $addressType->fresh(), 'Tipo de endereço atualizado.');
    }

    public function destroy(AddressType $addressType): RedirectResponse
    {
        if ($addressType->is_primary) {
            return back()->withErrors([
                'name' => 'Não é possível excluir o tipo principal de endereço.',
            ]);
        }

        return $this->destroyLookupItem($addressType, AddressType::class, 'Tipo de endereço removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $hasPrimary = AddressType::query()
            ->whereIn('id', $request->validated('ids'))
            ->where('is_primary', true)
            ->exists();

        if ($hasPrimary) {
            return back()->withErrors([
                'name' => 'Não é possível excluir o tipo principal de endereço.',
            ]);
        }

        return $this->bulkDestroyLookupItems($request, AddressType::class, 'Tipos de endereço removidos.');
    }
}
