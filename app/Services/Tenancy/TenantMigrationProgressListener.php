<?php

namespace App\Services\Tenancy;

use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Support\Facades\Event;

class TenantMigrationProgressListener
{
    private static ?self $instance = null;

    private static bool $registered = false;

    /** @var array<string, array{reporter: TenantProvisionProgressReporter, total: int, done: int}> */
    private array $sessions = [];

    public static function instance(): self
    {
        return self::$instance ??= new self;
    }

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        Event::listen(MigrationEnded::class, self::instance());
        self::$registered = true;
    }

    public function start(string $tenantId, TenantProvisionProgressReporter $reporter, int $total): void
    {
        $this->sessions[$tenantId] = [
            'reporter' => $reporter,
            'total' => max($total, 1),
            'done' => 0,
        ];
    }

    public function stop(string $tenantId): void
    {
        unset($this->sessions[$tenantId]);
    }

    public function __invoke(MigrationEnded $event): void
    {
        if ($event->method !== 'up' || ! tenancy()->initialized) {
            return;
        }

        $tenantId = (string) tenant('id');
        $session = $this->sessions[$tenantId] ?? null;

        if ($session === null) {
            return;
        }

        $session['done']++;
        $this->sessions[$tenantId] = $session;

        $name = is_string($event->name) && $event->name !== ''
            ? $event->name
            : class_basename($event->migration);
        $percent = 15 + (int) round(($session['done'] / $session['total']) * 75);

        $session['reporter']->update(min(90, $percent), 'migration:'.$name);
    }
}
