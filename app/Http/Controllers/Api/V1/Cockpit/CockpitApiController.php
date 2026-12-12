<?php

namespace App\Http\Controllers\Api\V1\Cockpit;

use App\Http\Controllers\Controller;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\CockpitTabRegistry;
use App\Services\Field\FieldLicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CockpitApiController extends Controller
{
    public function metrics(Request $request, CockpitTabRegistry $registry): JsonResponse
    {
        abort_unless($request->user() !== null, 403);

        $tab = (string) $request->input('tab', 'geral');
        abort_unless($registry->isTabAccessible($tab), 404);

        return response()->json($registry->metrics($tab));
    }

    public function drilldown(string $scope, CockpitDrilldownService $drilldown, FieldLicenseService $fieldLicense): JsonResponse
    {
        abort_unless(auth()->user() !== null, 403);

        if (str_starts_with($scope, 'field_') && ! $fieldLicense->isFieldLicensedForTenant()) {
            abort(404);
        }

        try {
            return response()->json($drilldown->resolve($scope));
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }
}
