<?php

declare(strict_types=1);

use App\Support\Automation\AgentScheduleEvaluator;

it('valida expressões cron conhecidas', function (): void {
    expect(AgentScheduleEvaluator::isValidCron('0 8 * * 1-5'))->toBeTrue()
        ->and(AgentScheduleEvaluator::isValidCron('foo bar'))->toBeFalse();
});

it('lê horários diários do schedule ou legado daily_at', function (): void {
    $fromSchedule = AgentScheduleEvaluator::dailyTimesFromConfig([], [
        'daily_times' => ['08:00', '12:00'],
    ]);
    $fromLegacy = AgentScheduleEvaluator::dailyTimesFromConfig(['daily_at' => '09:30'], []);

    expect($fromSchedule)->toBe(['08:00', '12:00'])
        ->and($fromLegacy)->toBe(['09:30']);
});
