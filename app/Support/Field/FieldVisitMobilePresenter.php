<?php

namespace App\Support\Field;

use App\Enums\FieldVisitStatus;
use App\Models\FieldVisit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class FieldVisitMobilePresenter
{
    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    public static function detail(FieldVisit $visit): array
    {
        $item = self::listItem($visit);

        $clientName = $visit->address?->partner?->name;
        if ($clientName === null && $visit->relationLoaded('serviceOrder')) {
            $clientName = $visit->serviceOrder?->parties
                ?->first(fn ($party) => $party->partner !== null)
                ?->partner?->name;
        }

        $statusEvents = $visit->relationLoaded('statusEvents')
            ? $visit->statusEvents
                ->sortBy('created_at')
                ->values()
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'from_status' => $event->from_status,
                    'to_status' => $event->to_status,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])
                ->all()
            : [];

        $address = $visit->address;

        return array_merge($item, [
            'sequence' => $visit->sequence,
            'responsible_technician_id' => $visit->responsible_technician_id,
            'responsible_technician' => $visit->responsibleTechnician ? [
                'id' => $visit->responsibleTechnician->id,
                'partner' => $visit->responsibleTechnician->partner ? [
                    'name' => $visit->responsibleTechnician->partner->name,
                ] : null,
            ] : null,
            'technician_name' => $visit->responsibleTechnician?->partner?->name,
            'client_name' => $clientName,
            'customer_email' => self::customerEmail($visit),
            'address' => $address ? [
                'street' => $address->street,
                'number' => $address->number,
                'district' => $address->district,
                'city' => $address->city,
                'state' => $address->state,
                'latitude' => $address->latitude,
                'longitude' => $address->longitude,
            ] : null,
            'address_label' => $item['address_label'],
            'sla_dispatch_due_at' => $visit->sla_dispatch_due_at?->toIso8601String(),
            'sla_on_site_due_at' => $visit->sla_on_site_due_at?->toIso8601String(),
            'signed_at' => $visit->signed_at?->toIso8601String(),
            'customer_signature' => $visit->customer_signature,
            'impediment_notes' => $visit->impediment_notes,
            'status_events' => $statusEvents,
            'service_order' => $visit->serviceOrder ? [
                'id' => $visit->serviceOrder->id,
                'number' => $visit->serviceOrder->number,
                'status' => $visit->serviceOrder->status instanceof \BackedEnum
                    ? $visit->serviceOrder->status->value
                    : (string) $visit->serviceOrder->status,
                'notes' => $visit->serviceOrder->notes,
            ] : $item['service_order'],
        ]);
    }

    private static function customerEmail(FieldVisit $visit): ?string
    {
        $candidates = [$visit->address?->partner?->email];

        $parties = $visit->serviceOrder?->relationLoaded('parties')
            ? $visit->serviceOrder->parties
            : null;
        if ($parties !== null) {
            $party = $parties->first(function ($row) {
                $role = (string) $row->role;

                return in_array($role, ['customer', 'client'], true) && filled($row->partner?->email);
            });
            $candidates[] = $party?->partner?->email;
        }

        foreach ($candidates as $email) {
            $email = is_string($email) ? trim($email) : '';
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    public static function listItem(FieldVisit $visit): array
    {
        $street = $visit->address?->street;
        $city = $visit->address?->city;

        return [
            'id' => $visit->id,
            'sequence' => $visit->sequence,
            'status' => $visit->status instanceof FieldVisitStatus
                ? $visit->status->value
                : (string) $visit->status,
            'scheduled_at' => $visit->scheduled_at?->toIso8601String(),
            'service_order' => $visit->serviceOrder ? [
                'id' => $visit->serviceOrder->id,
                'number' => $visit->serviceOrder->number,
            ] : null,
            'client_name' => $visit->address?->partner?->name,
            'activity_type' => $visit->activityType?->only(['id', 'name', 'color']),
            'address_label' => filled($street) || filled($city)
                ? trim(collect([$street, $city])->filter()->implode(', '))
                : null,
            'latitude' => $visit->address?->latitude,
            'longitude' => $visit->address?->longitude,
            'technician_name' => $visit->responsibleTechnician?->partner?->name,
        ];
    }

    /**
     * @param  Builder<FieldVisit>  $query
     */
    public static function applyIndexFilters(Builder $query, Request $request): void
    {
        $tab = $request->input('tab');
        $applyDayScope = $request->filled('date') || filled($tab);

        if ($applyDayScope) {
            $day = $request->input('date', now()->toDateString());
            $query->whereDate('scheduled_at', $day);
        }

        if ($tab === 'scheduled') {
            $query->whereIn('status', [
                FieldVisitStatus::Pending->value,
                FieldVisitStatus::Scheduled->value,
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ]);
        } elseif ($tab === 'impeded') {
            $query->where('status', FieldVisitStatus::Impeded->value);
        } elseif ($tab === 'completed') {
            $query->where('status', FieldVisitStatus::Completed->value);
        } elseif ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            $query->whereHas('serviceOrder', function (Builder $order) use ($search) {
                $order->where('number', 'like', '%'.$search.'%');
            });
        }
    }

    /**
     * @param  Builder<FieldVisit>  $query
     */
    public static function applyDayScope(Builder $query, Request $request): void
    {
        if ($request->filled('date') || $request->filled('tab')) {
            $day = $request->input('date', now()->toDateString());
            $query->whereDate('scheduled_at', $day);
        }
    }

    /**
     * @param  Builder<FieldVisit>  $query  Escopo de dia (sem filtro de aba)
     * @return array{scheduled: int, impeded: int, completed: int, total: int}
     */
    public static function summarizeDay(Builder $query): array
    {
        /** @var array<string, int> $byStatus */
        $byStatus = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();

        $scheduledStatuses = [
            FieldVisitStatus::Pending->value,
            FieldVisitStatus::Scheduled->value,
            FieldVisitStatus::EnRoute->value,
            FieldVisitStatus::InProgress->value,
            FieldVisitStatus::Paused->value,
        ];

        $scheduled = 0;
        foreach ($scheduledStatuses as $status) {
            $scheduled += (int) ($byStatus[$status] ?? 0);
        }

        $impeded = (int) ($byStatus[FieldVisitStatus::Impeded->value] ?? 0);
        $completed = (int) ($byStatus[FieldVisitStatus::Completed->value] ?? 0);

        return [
            'scheduled' => $scheduled,
            'impeded' => $impeded,
            'completed' => $completed,
            'total' => $scheduled + $impeded + $completed,
        ];
    }
}
