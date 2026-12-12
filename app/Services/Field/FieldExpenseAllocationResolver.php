<?php

namespace App\Services\Field;

use App\Models\FieldVisit;
use Illuminate\Support\Collection;

class FieldExpenseAllocationResolver
{
    /**
     * O.S. elegíveis para rateio: visitas do mesmo dia, mesmo endereço (quando houver)
     * e mesmo colaborador (responsável ou auxiliar) que a visita âncora.
     *
     * @return list<array{
     *     commercial_document_id: string,
     *     field_visit_id: string,
     *     service_order_number: string|null,
     *     visit_sequence: int
     * }>
     */
    public function candidatesForVisit(FieldVisit $anchor, string $technicianId): array
    {
        $anchor->loadMissing('serviceOrder:id,number');

        $date = $anchor->scheduled_at?->toDateString() ?? $anchor->created_at->toDateString();

        $query = FieldVisit::query()
            ->whereNull('archived_at')
            ->whereDate('scheduled_at', $date)
            ->where(function ($builder) use ($technicianId) {
                $builder->where('responsible_technician_id', $technicianId)
                    ->orWhereHas('secondaryTechnicians', fn ($q) => $q->where('field_technicians.id', $technicianId));
            });

        if ($anchor->partner_address_id) {
            $query->where('partner_address_id', $anchor->partner_address_id);
        }

        /** @var Collection<int, FieldVisit> $visits */
        $visits = $query->with('serviceOrder:id,number')->orderBy('commercial_document_id')->orderBy('sequence')->get();

        if ($visits->isEmpty()) {
            return [[
                'commercial_document_id' => $anchor->commercial_document_id,
                'field_visit_id' => $anchor->id,
                'service_order_number' => $anchor->serviceOrder?->number,
                'visit_sequence' => (int) $anchor->sequence,
            ]];
        }

        return $visits
            ->groupBy('commercial_document_id')
            ->map(function (Collection $group) {
                /** @var FieldVisit $visit */
                $visit = $group->sortBy('sequence')->first();

                return [
                    'commercial_document_id' => $visit->commercial_document_id,
                    'field_visit_id' => $visit->id,
                    'service_order_number' => $visit->serviceOrder?->number,
                    'visit_sequence' => (int) $visit->sequence,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array{commercial_document_id: string, field_visit_id: string, service_order_number?: string|null, visit_sequence?: int}>  $candidates
     * @return list<array{commercial_document_id: string, field_visit_id: string, amount: float, share_percent: float, service_order_number?: string|null, visit_sequence?: int}>
     */
    public function equalSplit(float $totalAmount, array $candidates): array
    {
        $count = count($candidates);
        if ($count === 0) {
            return [];
        }

        $totalCents = (int) round($totalAmount * 100);
        $baseCents = intdiv($totalCents, $count);
        $remainder = $totalCents % $count;

        $rows = [];
        foreach ($candidates as $index => $candidate) {
            $cents = $baseCents + ($index < $remainder ? 1 : 0);
            $amount = round($cents / 100, 2);
            $share = $totalAmount > 0 ? round(($amount / $totalAmount) * 100, 4) : round(100 / $count, 4);

            $rows[] = [
                ...$candidate,
                'amount' => $amount,
                'share_percent' => $share,
            ];
        }

        return $rows;
    }
}
