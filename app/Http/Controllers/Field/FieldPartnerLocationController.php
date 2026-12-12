<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Requests\Field\StorePartnerLocationSectorRequest;
use App\Models\PartnerAddress;
use App\Models\PartnerLocationEnvironment;
use App\Models\PartnerLocationSector;
use App\Services\Field\FieldGeocodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FieldPartnerLocationController extends Controller
{
    public function geocode(PartnerAddress $partnerAddress, FieldGeocodeService $geocode): RedirectResponse
    {
        $this->authorize('partners.update');

        $geocode->applyToAddress($partnerAddress);

        return back()->with('success', 'Coordenadas atualizadas quando possível.');
    }

    public function storeSector(StorePartnerLocationSectorRequest $request, PartnerAddress $partnerAddress): RedirectResponse
    {
        $this->authorize('partners.update');

        PartnerLocationSector::query()->create([
            'partner_address_id' => $partnerAddress->id,
            'name' => $request->validated('name'),
        ]);

        return back()->with('success', 'Setor adicionado.');
    }

    public function storeEnvironment(Request $request, PartnerLocationSector $partnerLocationSector): RedirectResponse
    {
        $this->authorize('partners.update');

        $request->validate(['name' => ['required', 'string', 'max:120']]);

        PartnerLocationEnvironment::query()->create([
            'partner_location_sector_id' => $partnerLocationSector->id,
            'name' => $request->input('name'),
        ]);

        return back()->with('success', 'Ambiente adicionado.');
    }

    public function sectors(PartnerAddress $partnerAddress): JsonResponse
    {
        $this->authorize('partners.view');

        $sectors = $partnerAddress->locationSectors()
            ->with('environments')
            ->whereNull('archived_at')
            ->get();

        return response()->json(['data' => $sectors]);
    }
}
