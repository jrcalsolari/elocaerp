<?php

namespace App\Support\Operation;

use App\Enums\CommercialDocumentType;
use App\Models\Shipment;
use Illuminate\Support\Collection;

final class RentalShipmentLookup
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function options(int $limit = 50): Collection
    {
        return Shipment::query()
            ->with('document:id,number,type')
            ->whereHas('document', fn ($query) => $query->where('type', CommercialDocumentType::Rental))
            ->latest()
            ->limit($limit)
            ->get(['id', 'status', 'scheduled_date', 'occurred_at', 'origin_document_id'])
            ->map(fn (Shipment $shipment) => self::toOption($shipment))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public static function toOption(Shipment $shipment): array
    {
        $document = $shipment->document;

        return [
            'id' => $shipment->id,
            'status' => $shipment->status,
            'scheduled_date' => $shipment->scheduled_date?->toDateString(),
            'occurred_at' => $shipment->occurred_at?->toIso8601String(),
            'commercial_document_id' => $shipment->commercial_document_id,
            'label' => self::label($shipment),
            'document' => $document ? [
                'id' => $document->id,
                'number' => $document->number,
                'type' => $document->type instanceof CommercialDocumentType
                    ? $document->type->value
                    : (string) $document->type,
            ] : null,
        ];
    }

    public static function label(Shipment $shipment): string
    {
        $number = trim((string) ($shipment->document?->number ?? ''));
        $date = $shipment->occurred_at ?? $shipment->scheduled_date;
        $shortDate = $date?->format('d/m');

        if ($number !== '' && $shortDate) {
            return "{$number} · Envio {$shortDate}";
        }

        if ($number !== '') {
            return "Envio de {$number}";
        }

        if ($shortDate) {
            return "Envio {$shortDate}";
        }

        return 'Envio';
    }
}
