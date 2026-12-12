<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\LookupController as WebLookupController;
use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Partner\PartnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupApiController extends Controller
{
    public function __construct(
        private readonly WebLookupController $lookup,
    ) {}

    public function search(Request $request, string $entity): JsonResponse
    {
        return $this->lookup->search($request, $entity);
    }

    public function partnerByDocument(string $document): JsonResponse
    {
        return $this->lookup->partnerByDocument($document, app(PartnerService::class));
    }

    public function partnerAddresses(string $partner): JsonResponse
    {
        $model = Partner::query()->findOrFail($partner);

        return $this->lookup->partnerAddresses($model);
    }

    public function productAssets(string $product, Request $request): JsonResponse
    {
        $model = Product::query()->findOrFail($product);

        return $this->lookup->productAssets($model, $request);
    }
}
