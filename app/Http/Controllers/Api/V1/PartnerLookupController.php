<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PartnerClassificationResource;
use App\Http\Resources\Api\V1\PartnerOriginResource;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PartnerLookupController extends Controller
{
    public function origins(): AnonymousResourceCollection
    {
        return PartnerOriginResource::collection(
            PartnerOrigin::query()->where('active', true)->orderBy('name')->get(),
        );
    }

    public function classifications(): AnonymousResourceCollection
    {
        return PartnerClassificationResource::collection(
            PartnerClassification::query()->where('active', true)->orderBy('name')->get(),
        );
    }
}
