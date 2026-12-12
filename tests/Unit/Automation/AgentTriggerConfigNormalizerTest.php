<?php

declare(strict_types=1);

use App\Support\Automation\AgentTriggerConfigNormalizer;

it('normaliza múltiplos horários e legado daily_at', function (): void {
    $normalized = AgentTriggerConfigNormalizer::normalize([
        'events' => ['commercial.sale.created'],
        'daily_at' => '09:00',
        'interval_minutes' => 5,
        'schedule' => [
            'mode' => 'simple',
            'daily_times' => ['08:00', '08:00', 'invalid', '12:30'],
            'poll_minutes' => 5,
        ],
    ]);

    expect($normalized['schedule']['daily_times'])->toBe(['08:00', '12:30'])
        ->and($normalized['daily_at'])->toBe('08:00')
        ->and($normalized['interval_minutes'])->toBe(5);
});

it('rejeita cron inválido no modo cron', function (): void {
    $normalized = AgentTriggerConfigNormalizer::normalize([
        'schedule' => [
            'mode' => 'cron',
            'cron' => 'não é cron',
        ],
    ]);

    expect($normalized['schedule']['cron'])->toBeNull()
        ->and($normalized)->not->toHaveKey('cron');
});

it('persiste cron válido', function (): void {
    $normalized = AgentTriggerConfigNormalizer::normalize([
        'schedule' => [
            'mode' => 'cron',
            'cron' => '0 8 * * 1-5',
        ],
    ]);

    expect($normalized['schedule']['cron'])->toBe('0 8 * * 1-5')
        ->and($normalized['cron'])->toBe('0 8 * * 1-5');
});

it('normaliza agenda semanal', function (): void {
    $normalized = AgentTriggerConfigNormalizer::normalize([
        'schedule' => [
            'weekly' => ['days' => [1, 8, 3], 'time' => '14:00'],
        ],
    ]);

    expect($normalized['schedule']['weekly'])->toBe(['days' => [1, 3], 'time' => '14:00']);
});
