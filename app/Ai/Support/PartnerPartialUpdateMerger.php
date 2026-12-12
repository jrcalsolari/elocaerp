<?php

namespace App\Ai\Support;

use App\Models\AddressType;
use App\Models\Partner;
use App\Services\Integrations\ViaCepService;
use App\Services\Partner\PartnerService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use RuntimeException;

class PartnerPartialUpdateMerger
{
    public function __construct(
        private readonly PartnerService $partnerService,
    ) {}

    /**
     * @param  array<string, mixed>  $partial
     * @return array<string, mixed>
     */
    public function build(Partner $partner, array $partial): array
    {
        $partner->loadMissing(['addresses', 'contacts', 'bankAccounts']);

        $update = [];

        foreach ($partial as $key => $value) {
            if ($value === null) {
                continue;
            }

            $update[$key] = match ($key) {
                'addresses' => is_array($value)
                    ? $this->mergeAddresses($partner, $value)
                    : $value,
                'contacts' => is_array($value)
                    ? $this->mergeContacts($partner, $value)
                    : $value,
                'bank_accounts' => is_array($value)
                    ? $this->mergeBankAccounts($partner, $value)
                    : $value,
                default => $value,
            };
        }

        return $update;
    }

    /**
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function mergeAddresses(Partner $partner, array $incoming): array
    {
        $existing = $partner->addresses
            ->map(fn ($address) => $this->addressToArray($address->toArray()))
            ->values()
            ->all();

        foreach ($incoming as $address) {
            if (! is_array($address)) {
                continue;
            }

            $normalized = $this->normalizeAddress($address);
            $existing = $this->upsertAddress($existing, $normalized);
        }

        return $existing;
    }

    /**
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function mergeContacts(Partner $partner, array $incoming): array
    {
        $existing = $partner->contacts
            ->map(fn ($contact) => collect($contact->toArray())->only([
                'name', 'role', 'email', 'phone', 'whatsapp', 'whatsapp_country_code', 'is_primary',
            ])->all())
            ->values()
            ->all();

        $normalizedIncoming = array_map(
            fn (array $contact) => $this->partnerService->prepareContactForStorage($contact),
            array_values(array_filter($incoming, is_array(...))),
        );

        return array_values(array_merge($existing, $normalizedIncoming));
    }

    /**
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function mergeBankAccounts(Partner $partner, array $incoming): array
    {
        $existing = $partner->bankAccounts
            ->map(fn ($account) => collect($account->toArray())->only([
                'bank_code', 'bank_name', 'agency', 'account_number', 'account_type', 'pix_key', 'is_primary',
            ])->all())
            ->values()
            ->all();

        return array_values(array_merge($existing, $incoming));
    }

    /**
     * @param  array<int, array<string, mixed>>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function upsertAddress(array $existing, array $incoming): array
    {
        $type = $incoming['type'] ?? null;

        if ($type) {
            $existing = array_values(array_filter(
                $existing,
                fn (array $address) => ($address['type'] ?? null) !== $type,
            ));
        }

        $existing[] = $incoming;

        return $existing;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function normalizeAddress(array $address): array
    {
        $address = $this->partnerService->prepareAddressForStorage($address);
        $address = $this->enrichAddressFromCep($address);
        $address['type'] = $this->normalizeAddressType($address['type'] ?? null);
        $address['country'] ??= 'BR';

        return $address;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function enrichAddressFromCep(array $address): array
    {
        if (! empty($address['street']) || ! empty($address['city'])) {
            return $address;
        }

        $digits = BrazilianInputNormalizer::digitsOnly((string) ($address['zip_code'] ?? '')) ?? '';

        if (strlen($digits) !== 8) {
            return $address;
        }

        try {
            $result = app(ViaCepService::class)->lookup($digits);
        } catch (RuntimeException) {
            return $address;
        }

        if (! is_array($result)) {
            return $address;
        }

        foreach (['street', 'neighborhood', 'city', 'state', 'complement', 'ibge_code'] as $field) {
            if (empty($address[$field]) && ! empty($result[$field])) {
                $address[$field] = $result[$field];
            }
        }

        $address['zip_code'] = BrazilianInputNormalizer::formatCep($digits) ?? $digits;

        return $address;
    }

    private function normalizeAddressType(?string $type): string
    {
        if ($type === null || trim($type) === '') {
            return AddressType::primaryName();
        }

        return match (strtolower(trim($type))) {
            'billing', 'cobranca', 'cobrança' => 'Cobrança',
            'delivery', 'entrega' => 'Entrega',
            'primary', 'principal' => AddressType::primaryName(),
            'mailing', 'correspondencia', 'correspondência' => 'Correspondência',
            default => $type,
        };
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function addressToArray(array $address): array
    {
        return collect($address)->only([
            'type', 'zip_code', 'street', 'number', 'complement', 'neighborhood', 'city', 'state', 'ibge_code', 'country', 'is_primary',
        ])->all();
    }
}
