<?php

use App\Models\Branch;
use App\Services\Operation\BranchAttendanceCalendar;
use App\Services\Organization\BranchAttendanceService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('lists saturday and sunday as inactive attendance days on the branch form', function () {
    actingAsTenantUser();

    $this->post(route('branches.store'), [
        'name' => 'Filial dias',
        'active' => true,
        'is_main' => false,
    ])->assertRedirect(route('branches.index'));

    $branch = withTenant(fn () => Branch::query()->where('name', 'Filial dias')->first());

    $this->get(route('branches.index', [
        '_modal' => 'edit',
        '_record' => $branch->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->has('modalProps.attendance.windows', 7)
        ->where('modalProps.attendance.windows.0.weekday', 1)
        ->where('modalProps.attendance.windows.0.active', true)
        ->where('modalProps.attendance.windows.5.weekday', 6)
        ->where('modalProps.attendance.windows.5.active', false)
        ->where('modalProps.attendance.windows.6.weekday', 0)
        ->where('modalProps.attendance.windows.6.active', false));
});

it('counts saturday as business hours when that window is active and skips a closed sunday', function () {
    actingAsTenantUser();

    $branchId = withTenant(fn () => Branch::query()->create([
        'name' => 'Filial fim de semana',
        'active' => true,
        'is_main' => false,
    ])->id);

    $this->put(route('branches.update', $branchId), [
        'attendance' => [
            'timezone' => 'America/Sao_Paulo',
            'attendance_24x7' => false,
            'windows' => [
                ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
                ['weekday' => 2, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
                ['weekday' => 3, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
                ['weekday' => 4, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
                ['weekday' => 5, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
                ['weekday' => 6, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
                ['weekday' => 0, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => false],
            ],
            'holidays' => [],
        ],
    ])->assertRedirect(route('branches.index'));

    withTenant(function () use ($branchId) {
        $branch = Branch::query()->findOrFail($branchId);
        $calendar = app(BranchAttendanceCalendar::class);

        expect($calendar->isWithinBusinessHours(
            $branch,
            Carbon::parse('2026-10-24 10:00:00', 'America/Sao_Paulo'),
        ))->toBeTrue()
            ->and($calendar->isWithinBusinessHours(
                $branch,
                Carbon::parse('2026-10-25 10:00:00', 'America/Sao_Paulo'),
            ))->toBeFalse();

        $due = $calendar->addBusinessMinutes(
            $branch,
            Carbon::parse('2026-10-23 17:30:00', 'America/Sao_Paulo'),
            690,
        );

        expect($due->timezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-10-26 09:00')
            ->and($branch->attendanceWindows()->where('weekday', 6)->exists())->toBeTrue()
            ->and($branch->attendanceWindows()->where('weekday', 0)->exists())->toBeFalse();
    });
});

it('rejects an attendance weekday outside sunday through saturday', function () {
    actingAsTenantUser();

    $branch = withTenant(fn () => Branch::query()->where('active', true)->first());

    $this->put(route('branches.update', $branch), [
        'attendance' => [
            'windows' => [
                ['weekday' => 7, 'start_time' => '08:00', 'end_time' => '18:00', 'active' => true],
            ],
        ],
    ])->assertSessionHasErrors([
        'attendance.windows.0.weekday' => 'O campo attendance.windows.0.weekday deve ser entre 0 e 6.',
    ]);
});

it('keeps the default business calendar on weekdays when no weekend window is saved', function () {
    actingAsTenantUser();

    $branch = withTenant(function () {
        $branch = Branch::query()->create([
            'name' => 'Filial só semana',
            'active' => true,
            'is_main' => false,
        ]);
        app(BranchAttendanceService::class)->seedDefaults($branch);

        return $branch->fresh();
    });

    withTenant(function () use ($branch) {
        $branch = Branch::query()->findOrFail($branch->id);
        $calendar = app(BranchAttendanceCalendar::class);

        expect($calendar->isWithinBusinessHours(
            $branch,
            Carbon::parse('2026-10-23 10:00:00', 'America/Sao_Paulo'),
        ))->toBeTrue()
            ->and($calendar->isWithinBusinessHours(
                $branch,
                Carbon::parse('2026-10-24 10:00:00', 'America/Sao_Paulo'),
            ))->toBeFalse()
            ->and($calendar->isWithinBusinessHours(
                $branch,
                Carbon::parse('2026-10-25 10:00:00', 'America/Sao_Paulo'),
            ))->toBeFalse();
    });
});
