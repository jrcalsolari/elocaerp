<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BrazilianLookupController;
use App\Http\Controllers\Controller;
use App\Services\Integrations\BrasilApiNcmService;
use Illuminate\Http\JsonResponse;

class BrazilianLookupApiController extends Controller
{
    public function __construct(
        private readonly BrazilianLookupController $lookup,
    ) {}

    public function cep(string $cep): JsonResponse
    {
        return $this->lookup->cep($cep);
    }

    public function cnpj(string $cnpj): JsonResponse
    {
        return $this->lookup->cnpj($cnpj);
    }

    public function ncm(string $code): JsonResponse
    {
        return $this->lookup->ncm($code, app(BrasilApiNcmService::class));
    }
}
