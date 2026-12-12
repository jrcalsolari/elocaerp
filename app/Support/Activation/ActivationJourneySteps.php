<?php

declare(strict_types=1);

namespace App\Support\Activation;

final class ActivationJourneySteps
{
    /**
     * @return list<string>
     */
    public static function orderedIds(): array
    {
        return [
            'collect',
            'diagnostico',
            'propostas',
            'confirmacao',
            'historico',
            'resultado',
        ];
    }

    public static function indexOf(string $stepId): int
    {
        $index = array_search($stepId, self::orderedIds(), true);

        return $index === false ? 0 : $index;
    }

    public static function tabForStep(string $stepId): string
    {
        return match ($stepId) {
            'collect' => 'files',
            'diagnostico' => 'diagnostics',
            'propostas' => 'proposals',
            'confirmacao' => 'confirmation',
            'historico' => 'history',
            'resultado' => 'readiness',
            default => 'files',
        };
    }

    public static function adjacent(string $stepId, int $delta): ?string
    {
        $steps = self::orderedIds();
        $index = self::indexOf($stepId) + $delta;

        return $steps[$index] ?? null;
    }
}
