<?php

namespace App\Support\Brazilian;

/**
 * Campos brasileiros com máscara (CEP, CPF/CNPJ, telefone).
 * Persistência: sempre formatado (com máscara). Comparações internas usam digitsOnly().
 */
final class BrazilianInputNormalizer
{
    public static function digitsOnly(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $trimmed) ?? '';

        return $digits === '' ? null : $digits;
    }

    public static function normalizeCep(?string $value): ?string
    {
        $digits = self::digitsOnly($value);

        if ($digits === null) {
            return null;
        }

        return strlen($digits) === 8 ? $digits : $digits;
    }

    public static function normalizeDocument(?string $value, ?string $partnerType = null): ?string
    {
        $digits = self::digitsOnly($value);

        if ($digits === null) {
            return null;
        }

        return match ($partnerType) {
            'pf' => substr($digits, 0, 11),
            'pj' => substr($digits, 0, 14),
            default => strlen($digits) <= 11 ? substr($digits, 0, 11) : substr($digits, 0, 14),
        };
    }

    public static function normalizePhone(?string $value): ?string
    {
        $digits = self::digitsOnly($value);

        if ($digits === null) {
            return null;
        }

        if (str_starts_with($digits, '55') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        }

        return substr($digits, 0, 11);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalizePartnerPayload(array $payload): array
    {
        $partnerType = self::resolvePartnerType($payload['type'] ?? null);

        if (array_key_exists('document', $payload)) {
            $payload['document'] = self::normalizeDocument(
                is_string($payload['document']) ? $payload['document'] : null,
                $partnerType,
            );
        }

        foreach (['phone', 'phone_2', 'whatsapp'] as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = self::normalizePhone(
                    is_string($payload[$field]) ? $payload[$field] : null,
                );
            }
        }

        if (isset($payload['address']) && is_array($payload['address'])) {
            $payload['address'] = self::normalizeAddress($payload['address']);
        }

        if (isset($payload['addresses']) && is_array($payload['addresses'])) {
            $payload['addresses'] = array_values(array_map(
                fn (mixed $address) => is_array($address) ? self::normalizeAddress($address) : $address,
                $payload['addresses'],
            ));
        }

        if (isset($payload['contacts']) && is_array($payload['contacts'])) {
            $payload['contacts'] = array_values(array_map(function (mixed $contact) {
                if (! is_array($contact)) {
                    return $contact;
                }

                foreach (['phone', 'whatsapp'] as $field) {
                    if (array_key_exists($field, $contact)) {
                        $contact[$field] = self::normalizePhone(
                            is_string($contact[$field]) ? $contact[$field] : null,
                        );
                    }
                }

                return $contact;
            }, $payload['contacts']));
        }

        return $payload;
    }

    /**
     * Formata campos brasileiros com máscara para persistência no banco.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function formatPartnerPayloadForStorage(array $payload): array
    {
        $payload = self::normalizeAgentPartnerAliases($payload);

        $partnerType = self::resolvePartnerType($payload['type'] ?? null);

        if (array_key_exists('document', $payload)) {
            $payload['document'] = self::formatDocument(
                is_string($payload['document']) ? $payload['document'] : null,
                $partnerType,
            );
        }

        foreach (['phone', 'phone_2', 'whatsapp'] as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = self::formatPhone(
                    is_string($payload[$field]) ? $payload[$field] : null,
                );
            }
        }

        if (isset($payload['address']) && is_array($payload['address'])) {
            $payload['address'] = self::formatAddressForStorage($payload['address']);
        }

        if (isset($payload['addresses']) && is_array($payload['addresses'])) {
            $payload['addresses'] = array_values(array_map(
                fn (mixed $address) => is_array($address) ? self::formatAddressForStorage($address) : $address,
                $payload['addresses'],
            ));
        }

        if (isset($payload['contacts']) && is_array($payload['contacts'])) {
            $payload['contacts'] = array_values(array_map(function (mixed $contact) {
                if (! is_array($contact)) {
                    return $contact;
                }

                return self::formatContactForStorage($contact);
            }, $payload['contacts']));
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    public static function formatContactForStorage(array $contact): array
    {
        foreach (['phone', 'whatsapp'] as $field) {
            if (array_key_exists($field, $contact)) {
                $contact[$field] = self::formatPhone(
                    is_string($contact[$field]) ? $contact[$field] : null,
                );
            }
        }

        return $contact;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    public static function formatAddressForStorage(array $address): array
    {
        if (array_key_exists('zip_code', $address)) {
            $address['zip_code'] = self::formatCep(
                is_string($address['zip_code']) ? $address['zip_code'] : null,
            );
        }

        if (isset($address['state']) && is_string($address['state'])) {
            $address['state'] = strtoupper(trim($address['state']));
        }

        if (isset($address['ibge_code'])) {
            $address['ibge_code'] = self::digitsOnly(
                is_string($address['ibge_code']) ? $address['ibge_code'] : null,
            );
        }

        if (isset($address['type']) && is_string($address['type'])) {
            $address['type'] = self::normalizeAddressTypeLabel($address['type']);
        }

        return $address;
    }

    public static function normalizeAddressTypeLabel(string $type): string
    {
        $normalized = mb_strtolower(trim($type));

        return match ($normalized) {
            'billing', 'cobranca', 'cobrança' => 'Cobrança',
            'delivery', 'entrega' => 'Entrega',
            'primary', 'principal', 'main' => 'Principal',
            'mailing', 'correspondencia', 'correspondência' => 'Correspondência',
            default => $type,
        };
    }

    /**
     * Corrige aliases comuns que o LLM envia no payload de parceiros.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalizeAgentPartnerAliases(array $payload): array
    {
        if ((! isset($payload['trade_name']) || trim((string) $payload['trade_name']) === '')
            && isset($payload['fantasy_name'])) {
            $payload['trade_name'] = $payload['fantasy_name'];
        }

        unset($payload['fantasy_name'], $payload['fantasy']);

        if (empty($payload['type']) && ! empty($payload['document'])) {
            $digits = self::digitsOnly(is_string($payload['document']) ? $payload['document'] : null);

            $payload['type'] = match (strlen($digits ?? '')) {
                14 => 'pj',
                11 => 'pf',
                default => $payload['type'] ?? null,
            };
        }

        $legalName = trim((string) ($payload['legal_name'] ?? ''));
        $tradeName = trim((string) ($payload['trade_name'] ?? ''));
        $name = trim((string) ($payload['name'] ?? ''));

        if ($legalName === '' && $name !== '') {
            $payload['legal_name'] = $name;
            $legalName = $name;
        }

        if ($legalName !== '') {
            $payload['name'] = $legalName;
        } elseif ($tradeName !== '') {
            $payload['name'] = $tradeName;
        } elseif ($name !== '') {
            $payload['name'] = $name;
        }

        return $payload;
    }

    public static function documentsMatch(?string $left, ?string $right): bool
    {
        $leftDigits = self::digitsOnly($left);
        $rightDigits = self::digitsOnly($right);

        return $leftDigits !== null && $leftDigits === $rightDigits;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalizeBranchPayload(array $payload): array
    {
        if (array_key_exists('document', $payload)) {
            $payload['document'] = self::normalizeDocument(
                is_string($payload['document']) ? $payload['document'] : null,
                'pj',
            );
        }

        if (array_key_exists('phone', $payload)) {
            $payload['phone'] = self::normalizePhone(
                is_string($payload['phone']) ? $payload['phone'] : null,
            );
        }

        if (isset($payload['address']) && is_array($payload['address'])) {
            $payload['address'] = self::normalizeAddress($payload['address']);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    public static function normalizeAddress(array $address): array
    {
        if (array_key_exists('zip_code', $address)) {
            $address['zip_code'] = self::normalizeCep(
                is_string($address['zip_code']) ? $address['zip_code'] : null,
            );
        }

        if (isset($address['state']) && is_string($address['state'])) {
            $address['state'] = strtoupper(trim($address['state']));
        }

        if (isset($address['ibge_code'])) {
            $address['ibge_code'] = self::digitsOnly(
                is_string($address['ibge_code']) ? $address['ibge_code'] : null,
            );
        }

        return $address;
    }

    public static function formatCep(?string $value): ?string
    {
        $digits = self::digitsOnly($value);

        if ($digits === null || strlen($digits) !== 8) {
            return $value;
        }

        return substr($digits, 0, 5).'-'.substr($digits, 5);
    }

    public static function formatDocument(?string $value, ?string $partnerType = null): ?string
    {
        $digits = self::digitsOnly($value);

        if ($digits === null) {
            return null;
        }

        if ($partnerType === 'pf') {
            return self::applyMask(substr($digits, 0, 11), '###.###.###-##');
        }

        if ($partnerType === 'pj') {
            return self::applyMask(substr($digits, 0, 14), '##.###.###/####-##');
        }

        if (strlen($digits) === 11) {
            return self::applyMask($digits, '###.###.###-##');
        }

        if (strlen($digits) === 14) {
            return self::applyMask($digits, '##.###.###/####-##');
        }

        return $digits;
    }

    /**
     * Formata campos escalares brasileiros para preview (assistente IA, confirmações).
     */
    public static function formatForPreview(string $key, mixed $value, ?string $partnerType = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $stringValue = (string) $value;

        return match ($key) {
            'document' => self::formatDocument($stringValue, $partnerType),
            'phone', 'phone_2', 'whatsapp' => self::formatPhone($stringValue),
            'zip_code', 'cep' => self::formatCep($stringValue),
            default => null,
        };
    }

    public static function formatPhone(?string $value): ?string
    {
        $digits = self::digitsOnly($value);

        if ($digits === null) {
            return null;
        }

        if (strlen($digits) <= 10) {
            return self::applyMask($digits, '(##) ####-####');
        }

        return self::applyMask($digits, '(##) #####-####');
    }

    private static function applyMask(string $digits, string $pattern): string
    {
        $result = '';
        $digitIndex = 0;
        $length = strlen($digits);

        for ($i = 0; $i < strlen($pattern) && $digitIndex < $length; $i++) {
            if ($pattern[$i] === '#') {
                $result .= $digits[$digitIndex];
                $digitIndex++;
            } else {
                $result .= $pattern[$i];
            }
        }

        return $result;
    }

    private static function resolvePartnerType(mixed $type): ?string
    {
        if (is_string($type)) {
            return $type;
        }

        if (is_object($type) && enum_exists($type::class) && $type instanceof \BackedEnum) {
            return (string) $type->value;
        }

        return null;
    }
}
