<?php

namespace App\Support\Fiscal;

use App\Enums\CommercialDocumentStatus;
use App\Models\BillingCycle;
use Illuminate\Database\Eloquent\Builder;

final class BillingCycleBillability
{
    public static function isBillable(BillingCycle $cycle): bool
    {
        return self::blockingReason($cycle) === null;
    }

    /**
     * @return list<string>
     */
    public static function blockingDocumentStatuses(): array
    {
        return [
            'draft',
            'negotiation',
            'pending',
            CommercialDocumentStatus::Cancelled->value,
            CommercialDocumentStatus::Completed->value,
        ];
    }

    /**
     * @param  Builder<BillingCycle>  $query
     * @return Builder<BillingCycle>
     */
    public static function scopePendingBillable(Builder $query): Builder
    {
        return $query->where('billing_cycles.status', 'pending')
            ->whereHas('document', function (Builder $document) {
                $document->whereNotIn('status', self::blockingDocumentStatuses());
            });
    }

    public static function blockingReason(BillingCycle $cycle): ?string
    {
        if ($cycle->status === 'cancelled') {
            return 'Este ciclo de faturamento foi cancelado.';
        }

        if ($cycle->status === 'invoiced') {
            return 'Ciclo já faturado.';
        }

        $cycle->loadMissing('document');
        $document = $cycle->document;

        if (! $document) {
            return 'Locação vinculada ao ciclo não encontrada.';
        }

        $statusValue = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        if (in_array($statusValue, ['draft', 'negotiation', 'pending'], true)) {
            return 'Aprove a locação antes de faturar.';
        }

        $status = CommercialDocumentStatus::tryFrom($statusValue);

        return match ($status) {
            CommercialDocumentStatus::Cancelled => 'A locação está cancelada — não é possível gerar novas cobranças.',
            CommercialDocumentStatus::Completed => 'A locação está concluída — não é possível gerar novas cobranças.',
            default => null,
        };
    }
}
