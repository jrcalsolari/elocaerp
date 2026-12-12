<?php

namespace App\Support\Field;

use App\Enums\FieldVisitStatus;
use App\Models\FieldVisit;

final class FieldVisitTransitionCatalog
{
    /**
     * Fluxo operacional mobile (deslocamento → execução → encerramento).
     *
     * @var array<string, list<FieldVisitStatus>>
     */
    private const MOBILE_FROM = [
        'pending' => [
            FieldVisitStatus::Scheduled,
            FieldVisitStatus::Cancelled,
        ],
        'scheduled' => [
            FieldVisitStatus::EnRoute,
            FieldVisitStatus::Impeded,
            FieldVisitStatus::Cancelled,
        ],
        'en_route' => [
            FieldVisitStatus::InProgress,
            FieldVisitStatus::Impeded,
        ],
        'in_progress' => [
            FieldVisitStatus::Paused,
            FieldVisitStatus::Completed,
            FieldVisitStatus::Impeded,
        ],
        'paused' => [
            FieldVisitStatus::InProgress,
            FieldVisitStatus::Completed,
            FieldVisitStatus::Impeded,
        ],
    ];

    /**
     * @return array{transitions: list<string>, labels: array<string, string>}
     */
    public static function forVisit(FieldVisit $visit, bool $mobile = true): array
    {
        $current = FieldVisitStatus::tryFrom((string) $visit->status);

        if ($current === null) {
            return ['transitions' => [], 'labels' => []];
        }

        if ($current->isTerminal()) {
            return ['transitions' => [], 'labels' => []];
        }

        $targets = $mobile
            ? (self::MOBILE_FROM[$current->value] ?? [])
            : collect(FieldVisitStatus::cases())
                ->filter(fn (FieldVisitStatus $status) => $status !== $current && ! $status->isTerminal())
                ->all();

        $transitions = collect($targets)
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->values()
            ->all();

        $labels = collect($transitions)
            ->mapWithKeys(fn (string $key) => [$key => FieldVisitStatus::from($key)->label()])
            ->all();

        return [
            'transitions' => $transitions,
            'labels' => $labels,
        ];
    }
}
