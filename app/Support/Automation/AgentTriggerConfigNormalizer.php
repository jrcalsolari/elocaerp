<?php

declare(strict_types=1);

namespace App\Support\Automation;

/**
 * Normaliza trigger_config vindo do frontend (simples + cron).
 */
final class AgentTriggerConfigNormalizer
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $events = $input['events'] ?? [];
        if (! is_array($events)) {
            $events = [];
        }

        $schedule = is_array($input['schedule'] ?? null) ? $input['schedule'] : [];

        $poll = isset($schedule['poll_minutes']) ? (int) $schedule['poll_minutes'] : (int) ($input['interval_minutes'] ?? 0);
        $poll = $poll > 0 ? $poll : null;

        $dailyTimes = [];
        if (! empty($schedule['daily_times']) && is_array($schedule['daily_times'])) {
            $dailyTimes = self::normalizeTimes($schedule['daily_times']);
        } elseif (! empty($input['daily_at'])) {
            $dailyTimes = [(string) $input['daily_at']];
        }

        $mode = (string) ($schedule['mode'] ?? 'simple');
        $cron = isset($schedule['cron']) ? trim((string) $schedule['cron']) : null;
        if ($mode === 'cron' && $cron !== null && $cron !== '' && ! AgentScheduleEvaluator::isValidCron($cron)) {
            $cron = null;
        }

        $normalized = [
            'events' => array_values(array_unique(array_map('strval', $events))),
            'interval_minutes' => $poll,
            'schedule' => [
                'mode' => $mode,
                'poll_minutes' => $poll,
                'daily_times' => $dailyTimes,
                'weekly' => self::normalizeWeekly($schedule['weekly'] ?? null),
                'hourly_minute' => self::normalizeHourlyMinute($schedule['hourly_minute'] ?? null),
                'cron' => $mode === 'cron' ? $cron : null,
            ],
        ];

        if ($dailyTimes !== []) {
            $normalized['daily_at'] = $dailyTimes[0];
        }

        if ($mode === 'cron' && filled($cron)) {
            $normalized['cron'] = $cron;
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $times
     * @return list<string>
     */
    private static function normalizeTimes(array $times): array
    {
        $out = [];
        foreach ($times as $time) {
            $t = trim((string) $time);
            if (preg_match('/^\d{2}:\d{2}$/', $t)) {
                $out[] = $t;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @return ?array{days: list<int>, time: string}
     */
    private static function normalizeWeekly(mixed $weekly): ?array
    {
        if (! is_array($weekly) || empty($weekly['time'])) {
            return null;
        }

        $time = trim((string) $weekly['time']);
        if (! preg_match('/^\d{2}:\d{2}$/', $time)) {
            return null;
        }

        $days = array_values(array_unique(array_filter(array_map(
            'intval',
            is_array($weekly['days'] ?? null) ? $weekly['days'] : [],
        ), fn (int $d) => $d >= 1 && $d <= 7)));

        if ($days === []) {
            return null;
        }

        return ['days' => $days, 'time' => $time];
    }

    private static function normalizeHourlyMinute(mixed $minute): ?int
    {
        if ($minute === null || $minute === '') {
            return null;
        }

        $m = (int) $minute;

        return $m >= 0 && $m <= 59 ? $m : null;
    }
}
