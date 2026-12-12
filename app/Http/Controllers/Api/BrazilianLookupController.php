<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Integrations\BrasilApiNcmService;
use App\Services\Integrations\ReceitaWsService;
use App\Services\Integrations\ViaCepService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class BrazilianLookupController extends Controller
{
    public function cep(string $cep, ViaCepService $service): JsonResponse
    {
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

    public function cnpj(string $cnpj, ReceitaWsService $service): JsonResponse
    {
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

    public function ncm(string $code, BrasilApiNcmService $service): JsonResponse
    {
        try {
            $result = $service->lookup($code);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Consulta de NCM indisponível — preencha manualmente.'], 503);
        }

        if ($result === null) {
            return response()->json(['message' => 'NCM não encontrado na BrasilAPI — preencha manualmente.'], 404);
        }

        return response()->json($result);
    }
}
