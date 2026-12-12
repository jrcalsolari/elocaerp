<?php

namespace App\Services\Organization;

use App\Models\Branch;
use Illuminate\Support\Facades\DB;

class BranchAttendanceService
{
    /**
     * Segunda a domingo. Carbon usa 0 = domingo … 6 = sábado.
     *
     * @var list<int>
     */
    public const WEEKDAYS = [1, 2, 3, 4, 5, 6, 0];

    /**
     * @param  array<string, mixed>  $attendance
     */
    public function sync(Branch $branch, array $attendance): void
    {
        DB::transaction(function () use ($branch, $attendance) {
            $settings = $branch->settings ?? [];
            $settings['timezone'] = $attendance['timezone'] ?? 'America/Sao_Paulo';
            $settings['attendance_24x7'] = (bool) ($attendance['attendance_24x7'] ?? false);
            $branch->update(['settings' => $settings]);

            $branch->attendanceWindows()->delete();
            foreach ($attendance['windows'] ?? [] as $window) {
                if (empty($window['active'])) {
                    continue;
                }

                $branch->attendanceWindows()->create([
                    'weekday' => (int) $window['weekday'],
                    'start_time' => $window['start_time'],
                    'end_time' => $window['end_time'],
                    'active' => true,
                ]);
            }

            $branch->holidays()->delete();
            foreach ($attendance['holidays'] ?? [] as $holiday) {
                $branch->holidays()->create([
                    'date' => $holiday['date'],
                    'name' => $holiday['name'],
                    'recurring' => (bool) ($holiday['recurring'] ?? false),
                ]);
            }
        });
    }

    public function seedDefaults(Branch $branch): void
    {
        if ($branch->attendanceWindows()->exists()) {
            return;
        }

        $windows = [];
        for ($day = 1; $day <= 5; $day++) {
            $windows[] = [
                'weekday' => $day,
                'start_time' => '08:00',
                'end_time' => '18:00',
                'active' => true,
            ];
        }

        $this->sync($branch, [
            'timezone' => 'America/Sao_Paulo',
            'attendance_24x7' => false,
            'windows' => $windows,
            'holidays' => [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(Branch $branch): array
    {
        $branch->load(['attendanceWindows', 'holidays']);

        return [
            'timezone' => $branch->attendanceTimezone(),
            'attendance_24x7' => $branch->isAttendance24x7(),
            'windows' => $this->presentWindows($branch->attendanceWindows),
            'holidays' => $branch->holidays->map(fn ($h) => [
                'date' => $h->date->toDateString(),
                'name' => $h->name,
                'recurring' => (bool) $h->recurring,
            ])->values()->all(),
        ];
    }

    /**
     * Sempre devolve os sete dias. Dia sem janela gravada fica inativo,
     * exceto segunda a sexta quando a filial ainda não tem nenhuma janela.
     *
     * @param  iterable<int, mixed>  $stored
     * @return list<array{weekday: int, start_time: string, end_time: string, active: bool}>
     */
    public function presentWindows(iterable $stored): array
    {
        $rows = collect($stored)->keyBy(fn ($window) => (int) (is_array($window) ? $window['weekday'] : $window->weekday));

        $windows = [];
        foreach (self::WEEKDAYS as $day) {
            $row = $rows->get($day);
            if ($row === null) {
                $windows[] = [
                    'weekday' => $day,
                    'start_time' => '08:00',
                    'end_time' => '18:00',
                    'active' => $rows->isEmpty() && $day >= 1 && $day <= 5,
                ];

                continue;
            }

            $start = is_array($row) ? ($row['start_time'] ?? '08:00') : $row->start_time;
            $end = is_array($row) ? ($row['end_time'] ?? '18:00') : $row->end_time;
            $active = is_array($row) ? ($row['active'] ?? false) : $row->active;

            $windows[] = [
                'weekday' => $day,
                'start_time' => substr((string) $start, 0, 5),
                'end_time' => substr((string) $end, 0, 5),
                'active' => (bool) $active,
            ];
        }

        return $windows;
    }
}
