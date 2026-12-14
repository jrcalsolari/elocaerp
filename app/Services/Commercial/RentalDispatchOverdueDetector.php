<?php

namespace App\Services\Commercial;

use App\Models\CommercialDocument;
use App\Models\Shipment;
use Carbon\CarbonInterface;

/**
 * QA2-COM-019 / RN-DSP-04: locação cuja vigência acabou sem nenhum envio. O compromisso dela expira sozinho na
 * disponibilidade (QA2-COM-007), então a tela precisa avisar: é um indicador derivado, não uma situação nova.
 */
class RentalDispatchOverdueDetector
{
    /**
     * Situações em que algo já saiu do pátio, ou em que a locação está encerrada.
     *
     * @var list<string>
     */
    private const NOT_APPLICABLE_STATUSES = [
        'partially_shipped', 'active', 'partially_returned', 'renewing', 'completed', 'cancelled', 'reversed',
    ];

    public function isExpiredWithoutShipment(CommercialDocument $rental): bool
    {
        $status = $rental->status instanceof \BackedEnum ? $rental->status->value : (string) $rental->status;
        $end = $rental->end_date instanceof CarbonInterface ? $rental->end_date->toDateString() : (string) ($rental->end_date ?? '');

        if ($end === '' || in_array($status, self::NOT_APPLICABLE_STATUSES, true) || $end >= now()->toDateString()) {
            return false;
        }

        return ! Shipment::query()
            ->where('origin_document_id', $rental->id)
            ->physicallyDispatched()
            ->exists();
    }
}
