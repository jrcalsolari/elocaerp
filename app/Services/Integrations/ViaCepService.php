<?php

namespace App\Services\Integrations;

use App\Support\Cache\IntegrationCache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ViaCepService
{
    public function lookup(string $cep): ?array
    {
        $digits = preg_replace('/\D/', '', $cep) ?? '';

        if (strlen($digits) !== 8) {
            return null;
        }

        $cache = IntegrationCache::repository();

        if ($cache->has("viacep:{$digits}")) {
            return $cache->get("viacep:{$digits}");
        }

        $response = Http::timeout(5)->get("https://viacep.com.br/ws/{$digits}/json/");

        if (! $response->successful()) {
            throw new RuntimeException('ViaCEP indisponível.');
        }

        $data = $response->json();

        if (! is_array($data) || ($data['erro'] ?? false)) {
            return null;
        }

        $result = [
            'zip_code' => $digits,
            'street' => $data['logradouro'] ?? '',
            'neighborhood' => $data['bairro'] ?? '',
            'city' => $data['localidade'] ?? '',
            'state' => $data['uf'] ?? '',
            'complement' => $data['complemento'] ?? '',
            'ibge_code' => $data['ibge'] ?? null,
        ];

        $cache->put("viacep:{$digits}", $result, now()->addDay());

        return $result;
    }
}
