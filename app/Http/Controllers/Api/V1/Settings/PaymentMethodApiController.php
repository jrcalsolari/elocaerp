<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentMethodApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, PaymentMethod::class, 'financial.titles.view', ['name']);
    }

    public function show(Request $request, PaymentMethod $paymentMethod): GenericModelResource
    {
        return $this->simpleShow($request, $paymentMethod, 'financial.titles.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, PaymentMethod::class, $data, 'financial.titles.create');
    }

    public function update(Request $request, PaymentMethod $paymentMethod): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $paymentMethod, $data, 'financial.titles.update');
    }

    public function destroy(Request $request, PaymentMethod $paymentMethod): JsonResponse
    {
        return $this->simpleDestroy($request, $paymentMethod, 'financial.titles.update');
    }
}
