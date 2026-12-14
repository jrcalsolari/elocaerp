<?php

namespace App\Services\Commercial;

use App\Models\CommercialDocument;
use App\Models\Partner;

/**
 * RN-COM-01/03 (QA2-COM-071): o contrato preserva o snapshot comercial. Na aprovação da locação os dados do
 * cliente (nome, documento, contato e endereço principal) ficam em `metadata.customer_snapshot` e os itens sem
 * descrição recebem o nome do produto daquele momento, no mesmo padrão do preço unitário e do endereço de
 * entrega já gravados no documento. Alterar o cadastro depois não retroage na impressão nem no painel.
 */
class RentalCustomerSnapshotService
{
    public const METADATA_KEY = 'customer_snapshot';

    public function capture(CommercialDocument $rental): void
    {
        $rental->loadMissing(['parties.partner.addresses', 'items.product']);

        $customer = $rental->parties
            ->first(fn ($party) => in_array($party->role, ['customer', 'client'], true))
            ?->partner;

        foreach ($rental->items as $item) {
            if (blank($item->description) && $item->product !== null) {
                $item->update(['description' => $item->product->name]);
            }
        }

        if (! $customer instanceof Partner) {
            return;
        }

        $rental->update([
            'metadata' => array_merge((array) ($rental->metadata ?? []), [
                self::METADATA_KEY => $this->snapshotOf($customer),
            ]),
        ]);
    }

    /**
     * Reabrir a locação (volta a rascunho) solta o snapshot: o contrato ainda pode mudar.
     */
    public function release(CommercialDocument $rental): void
    {
        $metadata = (array) ($rental->metadata ?? []);

        if (! array_key_exists(self::METADATA_KEY, $metadata)) {
            return;
        }

        unset($metadata[self::METADATA_KEY]);
        $rental->update(['metadata' => $metadata !== [] ? $metadata : null]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function snapshotFrom(CommercialDocument $document): ?array
    {
        $snapshot = ($document->metadata ?? [])[self::METADATA_KEY] ?? null;

        return is_array($snapshot) ? $snapshot : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotOf(Partner $customer): array
    {
        $address = $customer->addresses->firstWhere('is_primary', true) ?? $customer->addresses->first();

        return [
            'partner_id' => (string) $customer->id,
            'name' => $customer->name,
            'legal_name' => $customer->legal_name,
            'trade_name' => $customer->trade_name,
            'document' => $customer->document,
            'state_registration' => $customer->state_registration,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $address === null ? null : [
                'street' => $address->street,
                'number' => $address->number,
                'complement' => $address->complement,
                'neighborhood' => $address->neighborhood,
                'city' => $address->city,
                'state' => $address->state,
                'zip_code' => $address->zip_code,
            ],
            'captured_at' => now()->toIso8601String(),
        ];
    }
}
