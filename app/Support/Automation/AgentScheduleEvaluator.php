<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\AgentAutomation;
use Cron\CronExpression;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Avalia gatilhos por tempo (intervalo, horários, semanal, cron).
 */
final class AgentScheduleEvaluator
{
    /**
     * @return array{due: bool, schedule_key: ?string, kind: ?string}
     */
    public function evaluatePeriodic(AgentAutomation $automation, Carbon $now): array
    {
        $config = $automation->trigger_config ?? [];
        $schedule = is_array($config['schedule'] ?? null) ? $config['schedule'] : [];

        $poll = $this->pollMinutes($config, $schedule);
        if ($poll !== null && $poll >= 1) {
            $last = $automation->last_triggered_at ?? $automation->created_at;
            if ($last === null || $last->diffInMinutes($now) >= $poll) {
                return [
                    'due' => true,
                    'schedule_key' => 'poll:'.(int) floor($now->timestamp / 60),
                    'kind' => 'interval',
                ];
            }
        }

        $dailyKey = $this->evaluateDailyWindows($automation, $config, $schedule, $now);
        if ($dailyKey !== null) {
            return ['due' => true, 'schedule_key' => $dailyKey, 'kind' => 'schedule'];
        }

        $weeklyKey = $this->evaluateWeekly($automation, $schedule, $now);
        if ($weeklyKey !== null) {
            return ['due' => true, 'schedule_key' => $weeklyKey, 'kind' => 'schedule'];
        }

        $hourlyKey = $this->evaluateHourly($automation, $schedule, $now);
        if ($hourlyKey !== null) {
            return ['due' => true, 'schedule_key' => $hourlyKey, 'kind' => 'schedule'];
        }

        $cronKey = $this->evaluateCron($automation, $config, $schedule, $now);
        if ($cronKey !== null) {
            return ['due' => true, 'schedule_key' => $cronKey, 'kind' => 'schedule'];
        }

        return ['due' => false, 'schedule_key' => null, 'kind' => null];
    }

    public static function isValidCron(string $expression): bool
    {
        try {
            CronExpression::factory(trim($expression));

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $schedule
     * @return list<string>
     */
    public static function dailyTimesFromConfig(array $config, array $schedule): array
    {
        if (! empty($schedule['daily_times']) && is_array($schedule['daily_times'])) {
            return array_values(array_filter(array_map('strval', $schedule['daily_times'])));
        }

        if (! empty($config['daily_at'])) {
            return [(string) $config['daily_at']];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $schedule
     */
    private function pollMinutes(array $config, array $schedule): ?int
    {
        if (isset($schedule['poll_minutes'])) {
            $v = (int) $schedule['poll_minutes'];

            return $v > 0 ? $v : null;
        }

        if (isset($config['interval_minutes'])) {
            $v = (int) $config['interval_minutes'];

            return $v > 0 ? $v : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $schedule
     */
    private function evaluateDailyWindows(AgentAutomation $automation, array $config, array $schedule, Carbon $now): ?string
    {
        foreach (self::dailyTimesFromConfig($config, $schedule) as $time) {
            $target = Carbon::parse($now->toDateString().' '.$time, config('app.timezone'));
            if ($now->lt($target)) {
                continue;
            }

            $key = 'daily:'.$now->toDateString().':'.$time;
            if ($this->alreadyRan($automation, $key, $now)) {
                continue;
            }

            return $key;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    private function evaluateWeekly(AgentAutomation $automation, array $schedule, Carbon $now): ?string
    {
        $weekly = $schedule['weekly'] ?? null;
        if (! is_array($weekly) || empty($weekly['time'])) {
            return null;
        }

        $days = $weekly['days'] ?? [];
        if (! is_array($days) || $days === []) {
            return null;
        }

        $dayIso = (int) $now->isoWeekday();
        if (! in_array($dayIso, array_map('intval', $days), true)) {
            return null;
        }

        $target = Carbon::parse($now->toDateString().' '.(string) $weekly['time'], config('app.timezone'));
        if ($now->lt($target)) {
            return null;
        }

        $key = 'weekly:'.$now->toDateString().':'.(string) $weekly['time'];
        if ($this->alreadyRan($automation, $key, $now)) {
            return null;
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>  $schedule
     */
    private function evaluateHourly(AgentAutomation $automation, array $schedule, Carbon $now): ?string
    {
        if (! isset($schedule['hourly_minute'])) {
            return null;
        }

        $minute = (int) $schedule['hourly_minute'];
        if ($minute < 0 || $minute > 59) {
            return null;
        }

        if ((int) $now->minute !== $minute) {
            return null;
        }

        $key = 'hourly:'.$now->format('Y-m-d-H');
        if ($this->alreadyRan($automation, $key, $now)) {
            return null;
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $schedule
     */
    private function evaluateCron(AgentAutomation $automation, array $config, array $schedule, Carbon $now): ?string
    {
        $expr = null;
        if (($schedule['mode'] ?? '') === 'cron' && filled($schedule['cron'] ?? null)) {
            $expr = trim((string) $schedule['cron']);
        } elseif (filled($config['cron'] ?? null)) {
            $expr = trim((string) $config['cron']);
        }

        if ($expr === null || $expr === '') {
            return null;
        }

        if (! self::isValidCron($expr)) {
            return null;
        }

        $cron = CronExpression::factory($expr);
        if (! $cron->isDue($now, config('app.timezone'))) {
            return null;
        }

        $key = 'cron:'.$expr.':'.$now->format('Y-m-d-H-i');
        if ($this->alreadyRan($automation, $key, $now)) {
            return null;
        }

        return $key;
    }

    private function alreadyRan(AgentAutomation $automation, string $key, Carbon $now): bool
    {
        $idempotency = substr("{$automation->id}:{$key}", 0, 191);

        return $automation->runs()
            ->where('trigger_kind', 'schedule')
            ->where('idempotency_key', $idempotency)
            ->exists();
    }
}
