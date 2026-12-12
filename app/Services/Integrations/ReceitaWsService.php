<?php

namespace App\Services\Integrations;

use App\Models\FiscalLegalNature;
use App\Support\Cache\IntegrationCache;
use App\Support\Fiscal\TpEnteGov;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Consulta CNPJ via API Pública ReceitaWS.
 *
 * @see https://developers.receitaws.com.br/#/operations/queryRFFree
 */
class ReceitaWsService
{
    public function __construct(
        private readonly ViaCepService $viaCep,
    ) {}

    public function lookup(string $cnpj): ?array
    {
        $digits = preg_replace('/\D/', '', $cnpj) ?? '';

        if (strlen($digits) !== 14) {
            return null;
        }

        $cache = IntegrationCache::repository();

        if ($cache->has("receitaws:{$digits}")) {
            $cached = $this->normalizeResult($cache->get("receitaws:{$digits}"));
            $cache->put("receitaws:{$digits}", $cached, now()->addDays(7));

            return $cached;
        }

        $baseUrl = rtrim(config('services.receitaws.base_url', 'https://receitaws.com.br/v1'), '/');
        $response = Http::timeout(15)
            ->acceptJson()
            ->get("{$baseUrl}/cnpj/{$digits}");

        if ($response->status() === 429) {
            throw new RuntimeException('Limite de consultas excedido — aguarde um minuto e tente novamente.');
        }

        if ($response->status() === 504) {
            throw new RuntimeException('CNPJ não disponível no cache da ReceitaWS — preencha manualmente.');
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('ReceitaWS indisponível — preencha manualmente.');
        }

        $data = $response->json();

        if (! is_array($data) || ($data['status'] ?? '') !== 'OK') {
            $message = $data['message'] ?? null;

            if (is_string($message) && $message !== '') {
                return null;
            }

            return null;
        }

        $phones = self::parsePhones($data['telefone'] ?? '');
        $legalNature = self::parseLegalNature($data['natureza_juridica'] ?? '');

        $result = [
            'document' => $digits,
            'legal_name' => $data['nome'] ?? '',
            'trade_name' => $data['fantasia'] ?? '',
            'name' => ($data['fantasia'] ?? '') !== '' ? $data['fantasia'] : ($data['nome'] ?? ''),
            'email' => $data['email'] ?? '',
            'phone' => $phones['phone'],
            'phone_2' => $phones['phone_2'],
            'state_registration' => trim((string) ($data['inscricao_estadual'] ?? '')),
            'legal_nature_code' => $legalNature['code'],
            'legal_nature_label' => $legalNature['label'],
            'tp_ente_gov' => $legalNature['tp_ente_gov'],
            'is_public_law' => $legalNature['is_public_law'],
            'is_public_company' => $legalNature['is_public_company'],
            'ind_ie_dest' => ($indIeDest = self::resolveIndIeDest($data)),
            'icms_taxpayer_type' => self::mapIndIeDestToIcmsTaxpayerType($indIeDest),
            'is_simples_nacional' => (bool) data_get($data, 'simples.optante', false),
            'address' => [
                'zip_code' => preg_replace('/\D/', '', $data['cep'] ?? '') ?? '',
                'street' => $data['logradouro'] ?? '',
                'number' => $data['numero'] ?? '',
                'complement' => $data['complemento'] ?? '',
                'neighborhood' => $data['bairro'] ?? '',
                'city' => $data['municipio'] ?? '',
                'state' => $data['uf'] ?? '',
            ],
        ];

        $result = $this->normalizeResult($result);

        $cache->put("receitaws:{$digits}", $result, now()->addDays(7));

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolveIndIeDest(array $data): int
    {
        $ie = trim((string) ($data['inscricao_estadual'] ?? ''));

        if ($ie === '') {
            return 9;
        }

        if (strtoupper($ie) === 'ISENTO') {
            return 2;
        }

        return 1;
    }

    private static function mapIndIeDestToIcmsTaxpayerType(int $indIeDest): ?string
    {
        return match ($indIeDest) {
            1 => 'contribuinte',
            2 => 'isento',
            9 => 'nao_contribuinte',
            default => null,
        };
    }

    /**
     * @return array{code: ?string, label: ?string, tp_ente_gov: ?int, is_public_law: bool, is_public_company: bool}
     */
    private static function parseLegalNature(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [
                'code' => null,
                'label' => null,
                'tp_ente_gov' => null,
                'is_public_law' => false,
                'is_public_company' => false,
            ];
        }

        if (preg_match('/^(\d+)/', $raw, $matches)) {
            $code = $matches[1];
            $catalog = FiscalLegalNature::query()->where('code', $code)->first();

            if ($catalog) {
                return [
                    'code' => $catalog->code,
                    'label' => $catalog->description,
                    'tp_ente_gov' => $catalog->tp_ente_gov,
                    'is_public_law' => (bool) $catalog->is_public_law,
                    'is_public_company' => (bool) $catalog->is_public_company,
                ];
            }
        }

        $isPublicLaw = str_contains(strtolower($raw), 'público') || str_contains(strtolower($raw), 'publico');
        $isPublicCompany = str_contains(strtolower($raw), 'empresa pública')
            || str_contains(strtolower($raw), 'economia mista');

        return [
            'code' => null,
            'label' => $raw,
            'tp_ente_gov' => $isPublicLaw ? TpEnteGov::UNIAO : null,
            'is_public_law' => $isPublicLaw,
            'is_public_company' => $isPublicCompany,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function normalizeResult(array $result): array
    {
        if (! isset($result['phone_2']) && isset($result['fax'])) {
            $result['phone_2'] = $result['fax'];
            unset($result['fax']);
        }

        $phone = trim((string) ($result['phone'] ?? ''));

        if ($phone !== '' && preg_match('/[\/|;,]/', $phone)) {
            $parsed = self::parsePhones($phone);
            $result['phone'] = $parsed['phone'];

            if (trim((string) ($result['phone_2'] ?? '')) === '') {
                $result['phone_2'] = $parsed['phone_2'];
            }
        }

        if (isset($result['address']) && is_array($result['address'])) {
            $result['address'] = $this->enrichAddressWithIbge($result['address']);
        }

        return $result;
    }

    /**
     * ReceitaWS não devolve IBGE — completa via ViaCEP pelo CEP do endereço.
     *
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function enrichAddressWithIbge(array $address): array
    {
        $existing = preg_replace('/\D/', '', (string) ($address['ibge_code'] ?? '')) ?? '';

        if (strlen($existing) === 7) {
            $address['ibge_code'] = $existing;

            return $address;
        }

        $cep = preg_replace('/\D/', '', (string) ($address['zip_code'] ?? '')) ?? '';

        if (strlen($cep) !== 8) {
            return $address;
        }

        try {
            $viaCep = $this->viaCep->lookup($cep);
        } catch (RuntimeException) {
            return $address;
        }

        $ibge = preg_replace('/\D/', '', (string) ($viaCep['ibge_code'] ?? '')) ?? '';

        if (strlen($ibge) === 7) {
            $address['ibge_code'] = $ibge;
        }

        return $address;
    }

    /**
     * @return array{phone: string, phone_2: string}
     */
    private static function parsePhones(string $raw): array
    {
        $raw = trim(str_replace(['\\/', '\/'], '/', $raw));

        if ($raw === '') {
            return ['phone' => '', 'phone_2' => ''];
        }

        $parts = preg_split('/\s*[\/|;,]\s*/', $raw, 2) ?: [];
        $phone = trim($parts[0] ?? '');
        $phone2 = trim($parts[1] ?? '');

        return ['phone' => $phone, 'phone_2' => $phone2];
    }
}
