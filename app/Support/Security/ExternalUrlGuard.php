<?php

namespace App\Support\Security;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class ExternalUrlGuard
{
    /**
     * @return list<string>
     */
    public static function blockedHostnames(): array
    {
        return ['localhost', '127.0.0.1', '0.0.0.0', '::1', 'metadata.google.internal'];
    }

    /**
     * @return list<string>
     */
    public static function assertSafeBaseUrl(string $baseUrl): array
    {
        try {
            return self::validateSafeBaseUrl($baseUrl);
        } catch (\InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    /**
     * @return list<string>
     */
    public static function validateSafeBaseUrl(string $baseUrl): array
    {
        if (config('construtor.external.require_https_in_production', true) && app()->isProduction() && ! Str::startsWith($baseUrl, 'https://')) {
            throw new \InvalidArgumentException('Conexões externas devem usar HTTPS.');
        }

        $host = parse_url($baseUrl, PHP_URL_HOST);

        if ($host === null || $host === '') {
            throw new \InvalidArgumentException('URL base inválida.');
        }

        return self::validateSafeHost((string) $host);
    }

    /**
     * @return list<string>
     */
    public static function assertSafeHost(string $host): array
    {
        try {
            return self::validateSafeHost($host);
        } catch (\InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    /**
     * Resolve e valida o host, retornando os IPs seguros encontrados — o chamador deve
     * fixar a conexão real a um desses IPs (ver pinnedHttpClient()) para que uma segunda
     * resolução DNS (rebinding) não possa apontar para um endereço interno depois da checagem.
     *
     * @return list<string>
     */
    public static function validateSafeHost(string $host): array
    {
        $normalized = strtolower($host);

        if (in_array($normalized, self::blockedHostnames(), true)) {
            throw new \InvalidArgumentException('Conexão externa não permitida para este endereço.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \InvalidArgumentException('Conexão externa não permitida para endereço privado.');
            }

            return [$host];
        }

        $records = @dns_get_record($host, DNS_A + DNS_AAAA);

        if ($records === false || $records === []) {
            throw new \InvalidArgumentException('Não foi possível resolver o endereço informado.');
        }

        $ips = [];

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip === null) {
                continue;
            }

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new \InvalidArgumentException('Conexão externa não permitida para endereço privado.');
            }

            $ips[] = $ip;
        }

        if ($ips === []) {
            throw new \InvalidArgumentException('Não foi possível resolver o endereço informado.');
        }

        return $ips;
    }

    public static function httpClient(int $timeoutSeconds): PendingRequest
    {
        return Http::timeout($timeoutSeconds)
            ->withOptions([
                'allow_redirects' => false,
            ]);
    }

    /**
     * Como httpClient(), mas fixa a conexão TCP real aos IPs já validados por
     * validateSafeHost() — fecha a janela de DNS rebinding entre a checagem e a requisição.
     *
     * @param  list<string>  $safeIps
     */
    public static function pinnedHttpClient(int $timeoutSeconds, string $host, array $safeIps): PendingRequest
    {
        $resolve = [];

        foreach ($safeIps as $ip) {
            $resolve[] = "{$host}:443:{$ip}";
            $resolve[] = "{$host}:80:{$ip}";
        }

        return self::httpClient($timeoutSeconds)->withOptions([
            'curl' => [CURLOPT_RESOLVE => $resolve],
        ]);
    }
}
