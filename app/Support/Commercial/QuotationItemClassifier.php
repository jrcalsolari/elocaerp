<?php

namespace App\Support\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialItemIntent;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Product;

class QuotationItemClassifier
{
    /**
     * @return list<CommercialItemIntent>
     */
    public static function availableIntents(?Product $product): array
    {
        if ($product === null) {
            return [CommercialItemIntent::Sale];
        }

        if ($product->is_service) {
            return [CommercialItemIntent::Service];
        }

        $intents = [];

        if ($product->sale_enabled !== false) {
            $intents[] = CommercialItemIntent::Sale;
        }

        if ($product->rental_enabled !== false) {
            $intents[] = CommercialItemIntent::Rental;
        }

        return $intents !== [] ? $intents : [CommercialItemIntent::Sale];
    }

    public static function defaultIntent(?Product $product): CommercialItemIntent
    {
        $intents = self::availableIntents($product);

        if (in_array(CommercialItemIntent::Service, $intents, true)) {
            return CommercialItemIntent::Service;
        }

        if (count($intents) === 1) {
            return $intents[0];
        }

        return CommercialItemIntent::Sale;
    }

    public static function resolve(CommercialDocumentItem $item, ?Product $product = null): CommercialItemIntent
    {
        $product ??= $item->product;
        $available = self::availableIntents($product);
        $raw = $item->commercial_intent;
        $stored = $raw instanceof CommercialItemIntent
            ? $raw
            : CommercialItemIntent::tryFrom(is_string($raw) ? $raw : '');

        if ($stored && in_array($stored, $available, true)) {
            return $stored;
        }

        return self::defaultIntent($product);
    }

    /**
     * Classifica itens sem consultar campos obrigatórios de conversão.
     * Usado por preview() e missingFields() — não pode chamar missingFields().
     *
     * @return array{
     *     can_convert: bool,
     *     block_reason: string|null,
     *     has_sale: bool,
     *     has_rental: bool,
     *     sale_count: int,
     *     rental_count: int,
     *     service_count: int,
     *     sale_total: float,
     *     rental_total: float,
     *     summary: string
     * }
     */
    public static function breakdown(CommercialDocument $document): array
    {
        $document->loadMissing(['items.product']);

        $status = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        $saleItems = [];
        $rentalItems = [];
        $serviceCount = 0;

        foreach ($document->items as $item) {
            $intent = self::resolve($item);

            if ($intent === CommercialItemIntent::Rental) {
                $rentalItems[] = $item;

                continue;
            }

            if ($intent === CommercialItemIntent::Service) {
                $serviceCount++;
            }

            $saleItems[] = $item;
        }

        $saleTotal = self::itemsTotal($saleItems);
        $rentalTotal = self::itemsTotal($rentalItems);
        $hasSale = $saleItems !== [];
        $hasRental = $rentalItems !== [];

        $blockReason = null;

        if (in_array($status, ['cancelled', 'completed'], true)) {
            $blockReason = $status === 'completed'
                ? 'Este orçamento já foi convertido.'
                : 'Orçamento cancelado não pode ser convertido.';
        } elseif ($document->items->isEmpty()) {
            $blockReason = 'Inclua ao menos um item para converter.';
        }

        /** Artigo concorda com o gênero do documento gerado (QA2-X-009: "uma locação", não "um locação"). */
        $targets = [];

        if ($hasSale) {
            $targets[] = 'um pedido de venda';
        }

        if ($hasRental) {
            $targets[] = 'uma locação';
        }

        $summary = match (count($targets)) {
            0 => 'Nenhum documento será gerado.',
            1 => ($hasRental ? 'Será gerada ' : 'Será gerado ').$targets[0].'.',
            default => 'Serão gerados '.implode(' e ', $targets).'.',
        };

        return [
            'can_convert' => $blockReason === null && ($hasSale || $hasRental),
            'block_reason' => $blockReason,
            'has_sale' => $hasSale,
            'has_rental' => $hasRental,
            'sale_count' => count($saleItems) - $serviceCount,
            'rental_count' => count($rentalItems),
            'service_count' => $serviceCount,
            'sale_total' => $saleTotal,
            'rental_total' => $rentalTotal,
            'summary' => $summary,
        ];
    }

    /**
     * @return array{
     *     can_convert: bool,
     *     ready: bool,
     *     block_reason: string|null,
     *     has_sale: bool,
     *     has_rental: bool,
     *     sale_count: int,
     *     rental_count: int,
     *     service_count: int,
     *     sale_total: float,
     *     rental_total: float,
     *     summary: string,
     *     missing_fields: array<string, string>,
     *     expiry_warning: string|null
     * }
     */
    public static function preview(CommercialDocument $document): array
    {
        $breakdown = self::breakdown($document);
        $context = QuotationConversionContext::fromDocument($document);
        $missingFields = $breakdown['can_convert']
            ? QuotationConversionContext::missingFields($document, $context, $breakdown)
            : [];

        return [
            ...$breakdown,
            'ready' => $breakdown['can_convert'] && $missingFields === [],
            'missing_fields' => $missingFields,
            'expiry_warning' => self::expiryWarning($document),
        ];
    }

    /**
     * QA2-COM-037: orçamento vencido converte, mas o modal avisa que os preços podem ter mudado.
     */
    public static function expiryWarning(CommercialDocument $document): ?string
    {
        $validUntil = $document->valid_until;

        if ($validUntil === null || $validUntil->toDateString() >= now()->toDateString()) {
            return null;
        }

        return "Este orçamento venceu em {$validUntil->format('d/m/Y')}. Confira preços e condições com o cliente antes de converter.";
    }

    /**
     * @param  list<CommercialDocumentItem>  $items
     */
    public static function itemsTotal(array $items): float
    {
        return (float) collect($items)->sum(
            fn (CommercialDocumentItem $item) => (float) ($item->total ?? ((float) $item->quantity * (float) $item->unit_price)),
        );
    }
}
