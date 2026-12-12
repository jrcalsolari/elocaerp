<?php

namespace App\Models;

use App\Casts\SlaPolicyFieldTargetsCast;
use App\Casts\SlaPolicyTargetsCast;
use App\Enums\TicketPriority;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SlaPolicy extends Model
{
    protected $fillable = [
        'name',
        'is_default',
        'pause_on_waiting',
        'use_business_hours',
        'targets',
        'field_targets',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'pause_on_waiting' => 'boolean',
            'use_business_hours' => 'boolean',
            'targets' => SlaPolicyTargetsCast::class,
            'field_targets' => SlaPolicyFieldTargetsCast::class,
        ];
    }

    public function ticketDetails(): HasMany
    {
        return $this->hasMany(TicketDetail::class);
    }

    /**
     * @return array<string, array{first_response_minutes: int, resolution_minutes: int}>
     */
    public static function defaultTargets(): array
    {
        return [
            'critical' => ['first_response_minutes' => 60, 'resolution_minutes' => 240],
            'high' => ['first_response_minutes' => 240, 'resolution_minutes' => 1440],
            'medium' => ['first_response_minutes' => 480, 'resolution_minutes' => 2880],
            'low' => ['first_response_minutes' => 1440, 'resolution_minutes' => 7200],
        ];
    }

    /**
     * Aceita mapa por prioridade ou lista `[{priority, first_response_minutes, resolution_minutes}]`.
     *
     * @return array<string, array{first_response_minutes: int, resolution_minutes: int}>
     */
    public static function normalizeTargets(mixed $targets): array
    {
        $defaults = self::defaultTargets();
        $incoming = $targets;

        if (is_string($incoming)) {
            $incoming = json_decode($incoming, true);
        }

        if (! is_array($incoming)) {
            return $defaults;
        }

        $keyed = [];

        foreach ($incoming as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $priority = is_string($key) && TicketPriority::tryFrom($key)
                ? $key
                : (isset($row['priority']) && is_string($row['priority']) && TicketPriority::tryFrom($row['priority'])
                    ? $row['priority']
                    : null);

            if ($priority === null) {
                continue;
            }

            $keyed[$priority] = [
                'first_response_minutes' => (int) ($row['first_response_minutes'] ?? $defaults[$priority]['first_response_minutes']),
                'resolution_minutes' => (int) ($row['resolution_minutes'] ?? $defaults[$priority]['resolution_minutes']),
            ];
        }

        $normalized = [];

        foreach ($defaults as $priority => $default) {
            $normalized[$priority] = [
                'first_response_minutes' => (int) ($keyed[$priority]['first_response_minutes'] ?? $default['first_response_minutes']),
                'resolution_minutes' => (int) ($keyed[$priority]['resolution_minutes'] ?? $default['resolution_minutes']),
            ];
        }

        return $normalized;
    }

    /**
     * @return array<string, array{dispatch_minutes: int, on_site_minutes: int}>
     */
    public static function defaultFieldTargets(): array
    {
        return [
            'critical' => ['dispatch_minutes' => 30, 'on_site_minutes' => 120],
            'high' => ['dispatch_minutes' => 120, 'on_site_minutes' => 480],
            'medium' => ['dispatch_minutes' => 480, 'on_site_minutes' => 1440],
            'low' => ['dispatch_minutes' => 1440, 'on_site_minutes' => 4320],
        ];
    }

    /**
     * @return array<string, array{dispatch_minutes: int, on_site_minutes: int}>
     */
    public static function normalizeFieldTargets(mixed $targets): array
    {
        $defaults = self::defaultFieldTargets();
        $incoming = is_array($targets) ? $targets : [];

        $normalized = [];
        foreach ($defaults as $priority => $default) {
            $row = $incoming[$priority] ?? [];
            $normalized[$priority] = [
                'dispatch_minutes' => (int) ($row['dispatch_minutes'] ?? $default['dispatch_minutes']),
                'on_site_minutes' => (int) ($row['on_site_minutes'] ?? $default['on_site_minutes']),
            ];
        }

        return $normalized;
    }
}
