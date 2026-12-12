<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\RendersLookupIndex;
use App\Http\Requests\Settings\StoreCostCenterRequest;
use App\Http\Requests\Settings\UpdateCostCenterRequest;
use App\Models\CostCenter;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CostCenterController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use RendersLookupIndex;

    private const FIELDS = [
        ['key' => 'code', 'label' => 'Código', 'required' => true],
        ['key' => 'name', 'label' => 'Nome', 'required' => true],
    ];

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderLookupIndex(
            $request,
            $tql,
            CostCenter::class,
            'Centros de custo',
            'centro de custo',
            self::FIELDS,
            [
                'store' => 'settings.cost-centers.store',
                'update' => 'settings.cost-centers.update',
            ],
            ['code', 'name', 'active', 'created_at'],
            'cost-centers',
        );
    }

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        return $this->exportCatalogList($request, 'cost-centers');
    }

    public function store(StoreCostCenterRequest $request): RedirectResponse
    {
        $record = CostCenter::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'costCenter', $record, 'Centro de custo criado.');
    }

    public function update(UpdateCostCenterRequest $request, CostCenter $costCenter): RedirectResponse
    {
        $costCenter->update($request->validated());

        return $this->backWithRelationSaved($request, 'costCenter', $costCenter->fresh(), 'Centro de custo atualizado.');
    }
}
