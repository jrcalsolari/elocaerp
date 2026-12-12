<?php

namespace App\Services\Operation;

use App\Models\Branch;
use App\Models\BranchHoliday;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class BranchAttendanceCalendar
{
    /**
     * @return list<array{weekday: int, start: string, end: string}>
     */
    public function windowsForBranch(Branch $branch): array
    {
        if ($branch->isAttendance24x7()) {
            return [];
        }

        $windows = $branch->relationLoaded('attendanceWindows')
            ? $branch->attendanceWindows->where('active', true)->values()
            : $branch->attendanceWindows()->where('active', true)->get();

        if ($windows->isEmpty()) {
            $main = Branch::query()->where('is_main', true)->where('active', true)->first();
            if ($main && $main->id !== $branch->id) {
                return $this->windowsForBranch($main->load('attendanceWindows'));
            }

            return $this->defaultWeekdayWindows();
        }

        return $windows->map(fn ($w) => [
            'weekday' => (int) $w->weekday,
            'start' => substr((string) $w->start_time, 0, 5),
            'end' => substr((string) $w->end_time, 0, 5),
        ])->values()->all();
    }

    /**
     * @return list<array{weekday: int, start: string, end: string}>
     */
    public function defaultWeekdayWindows(): array
    {
        $windows = [];
        for ($day = 1; $day <= 5; $day++) {
            $windows[] = ['weekday' => $day, 'start' => '08:00', 'end' => '18:00'];
        }

        return $windows;
    }

    public function isWithinBusinessHours(Branch $branch, CarbonInterface $moment): bool
    {
        if ($branch->isAttendance24x7()) {
            return ! $this->isHoliday($branch, $moment);
        }

        if ($this->isHoliday($branch, $moment)) {
            return false;
        }

        $tz = $branch->attendanceTimezone();
        $local = $moment->copy()->timezone($tz);
        $weekday = (int) $local->dayOfWeek;
        $time = $local->format('H:i');

        foreach ($this->windowsForBranch($branch) as $window) {
            if ((int) $window['weekday'] === $weekday && $time >= $window['start'] && $time < $window['end']) {
                return true;
            }
        }

        return false;
    }

    public function isHoliday(Branch $branch, CarbonInterface $moment): bool
    {
        $tz = $branch->attendanceTimezone();
        $local = $moment->copy()->timezone($tz);
        $date = $local->toDateString();
        $monthDay = $local->format('m-d');

        $holidays = BranchHoliday::query()
            ->where(function ($q) use ($branch) {
                $q->whereNull('branch_id')->orWhere('branch_id', $branch->id);
            })
            ->get();

        foreach ($holidays as $holiday) {
            if ($holiday->recurring) {
                if ($holiday->date->format('m-d') === $monthDay) {
                    return true;
                }
            } elseif ($holiday->date->toDateString() === $date) {
                return true;
            }
        }

        return false;
    }

    public function addBusinessMinutes(Branch $branch, CarbonInterface $start, int $minutes, bool $useBusinessHours = true): CarbonInterface
    {
        if (! $useBusinessHours || $branch->isAttendance24x7()) {
            return $start->copy()->addMinutes($minutes);
        }

        $tz = $branch->attendanceTimezone();
        $cursor = $start->copy()->timezone($tz);
        $remaining = $minutes;
        $guard = 0;

        while ($remaining > 0 && $guard < 525600) {
            $guard++;

            if (! $this->isWithinBusinessHours($branch, $cursor)) {
                $cursor = $this->nextBusinessOpen($branch, $cursor);

                continue;
            }

            $minutesUntilClose = $this->minutesUntilWindowClose($branch, $cursor);
            $chunk = min($remaining, max(1, $minutesUntilClose));

            $cursor->addMinutes($chunk);
            $remaining -= $chunk;

            if ($remaining > 0 && ! $this->isWithinBusinessHours($branch, $cursor)) {
                $cursor = $this->nextBusinessOpen($branch, $cursor);
            }
        }

        return $cursor;
    }

    public function businessMinutesBetween(
        Branch $branch,
        CarbonInterface $from,
        CarbonInterface $to,
        bool $useBusinessHours = true,
    ): int {
        if ($to->lte($from)) {
            return 0;
        }

        if (! $useBusinessHours || $branch->isAttendance24x7()) {
            return (int) $from->diffInMinutes($to);
        }

        $tz = $branch->attendanceTimezone();
        $cursor = $from->copy()->timezone($tz);
        $end = $to->copy()->timezone($tz);
        $total = 0;
        $guard = 0;

        while ($cursor->lt($end) && $guard < 525600) {
            $guard++;

            if (! $this->isWithinBusinessHours($branch, $cursor)) {
                $cursor = $this->nextBusinessOpen($branch, $cursor);
                if ($cursor->gte($end)) {
                    break;
                }

                continue;
            }

            $minutesUntilClose = $this->minutesUntilWindowClose($branch, $cursor);
            $segmentEnd = $cursor->copy()->addMinutes($minutesUntilClose);
            if ($segmentEnd->gt($end)) {
                $total += (int) $cursor->diffInMinutes($end);
                break;
            }

            $total += $minutesUntilClose;
            $cursor = $segmentEnd;
        }

        return $total;
    }

    private function minutesUntilWindowClose(Branch $branch, CarbonInterface $moment): int
    {
        $tz = $branch->attendanceTimezone();
        $local = $moment->copy()->timezone($tz);
        $weekday = (int) $local->dayOfWeek;
        $time = $local->format('H:i');

        foreach ($this->windowsForBranch($branch) as $window) {
            if ((int) $window['weekday'] === $weekday && $time >= $window['start'] && $time < $window['end']) {
                [$h, $m] = array_map('intval', explode(':', $window['end']));
                $close = $local->copy()->setTime($h, $m, 0);

                return max(1, (int) $local->diffInMinutes($close));
            }
        }

        return 1;
    }

    private function nextBusinessOpen(Branch $branch, CarbonInterface $moment): CarbonInterface
    {
        $tz = $branch->attendanceTimezone();
        $cursor = $moment->copy()->timezone($tz)->addMinute();
        $guard = 0;

        while ($guard < 366 * 24 * 60) {
            $guard++;

            if ($this->isHoliday($branch, $cursor)) {
                $cursor->addDay()->startOfDay();

                continue;
            }

            $weekday = (int) $cursor->dayOfWeek;
            foreach ($this->windowsForBranch($branch) as $window) {
                if ((int) $window['weekday'] === $weekday) {
                    [$h, $m] = array_map('intval', explode(':', $window['start']));
                    $open = $cursor->copy()->setTime($h, $m, 0);
                    if ($open->gt($cursor)) {
                        return $open;
                    }
                    if ($this->isWithinBusinessHours($branch, $cursor)) {
                        return $cursor;
                    }
                }
            }

            $cursor->addDay()->startOfDay();
        }

        return $cursor;
    }

    /**
     * @return array{label: string, open: bool, windows: list<string>}
     */
    public function todaySummary(Branch $branch): array
    {
        $tz = $branch->attendanceTimezone();
        $now = Carbon::now($tz);

        if ($branch->isAttendance24x7()) {
            return ['label' => 'Atendimento 24/7', 'open' => true, 'windows' => ['24 horas']];
        }

        $weekday = (int) $now->dayOfWeek;
        $todayWindows = array_filter(
            $this->windowsForBranch($branch),
            fn ($w) => (int) $w['weekday'] === $weekday,
        );

        if ($todayWindows === [] || $this->isHoliday($branch, $now)) {
            return ['label' => 'Fora do expediente hoje', 'open' => false, 'windows' => []];
        }

        $labels = array_map(fn ($w) => "{$w['start']}–{$w['end']}", $todayWindows);
        $open = $this->isWithinBusinessHours($branch, $now);

        return [
            'label' => $open ? 'Dentro do expediente' : 'Fora do expediente',
            'open' => $open,
            'windows' => array_values($labels),
        ];
    }
}
