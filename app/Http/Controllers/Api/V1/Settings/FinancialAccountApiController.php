<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\FinancialAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FinancialAccountApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, FinancialAccount::class, 'financial.titles.view', ['name']);
    }

    public function show(Request $request, FinancialAccount $financialAccount): GenericModelResource
    {
        return $this->simpleShow($request, $financialAccount, 'financial.titles.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, FinancialAccount::class, $data, 'financial.titles.create');
    }

    public function update(Request $request, FinancialAccount $financialAccount): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $financialAccount, $data, 'financial.titles.update');
    }

    public function destroy(Request $request, FinancialAccount $financialAccount): JsonResponse
    {
        return $this->simpleDestroy($request, $financialAccount, 'financial.titles.update');
    }
}
