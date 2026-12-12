<?php

namespace App\Support\Stock;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\Model;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockMovement;

final class StockMovementReferencePresenter
{
    /**
     * @return array{label: string, document?: array{id: string, type: string, number: string|null}, route_name?: string, modal?: string, record_id?: string}|null
     */
    public static function present(StockMovement $movement): ?array
    {
        $reference = $movement->relationLoaded('reference')
            ? $movement->getRelation('reference')
            : null;

        if (! $reference instanceof Model) {
            return null;
        }

        if ($reference instanceof Shipment || $reference instanceof ReturnEntry) {
            $type = $reference->type instanceof CommercialDocumentType
                ? $reference->type
                : CommercialDocumentType::tryFrom((string) $reference->type);

            $documentNumber = $reference->relationLoaded('originDocument')
                ? $reference->originDocument?->number
                : null;

            $label = $type?->label() ?? 'Movimento';
            if ($documentNumber) {
                $label .= ' — '.$documentNumber;
            }

            $routeName = match ($type) {
                CommercialDocumentType::Shipment => 'operation.shipments.index',
                CommercialDocumentType::RentalReturn => 'operation.rental-returns.index',
                default => null,
            };

            if ($routeName === null) {
                return ['label' => $label];
            }

            return [
                'label' => $label,
                'route_name' => $routeName,
                'modal' => 'show',
                'record_id' => (string) $reference->id,
            ];
        }

        if ($reference instanceof CommercialDocument) {
            $type = $reference->type instanceof CommercialDocumentType
                ? $reference->type
                : CommercialDocumentType::tryFrom((string) $reference->type);

            if ($type?->isOperationalLogistics()) {
                return null;
            }

            $typeLabel = $type?->label() ?? 'Documento';
            $number = $reference->number;

            return [
                'label' => trim($typeLabel.' '.($number ?? '')),
                'document' => [
                    'id' => (string) $reference->id,
                    'type' => $type?->value ?? (string) $reference->type,
                    'number' => $number,
                ],
            ];
        }

        return [
            'label' => class_basename($reference),
        ];
    }
}
