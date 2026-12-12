<?php

namespace App\Services\Organization;

use App\Authorization\PermissionCatalog;
use App\Support\Onboarding\CompanyModulePermissions;

class TenantNotificationSettingService
{
    public const SETTING_KEY = 'notifications.channels';

    /**
     * @return array<string, array{key: string, label: string, description: string}>
     */
    public static function catalog(): array
    {
        $catalog = [];

        foreach (PermissionCatalog::notificationEvents() as $key => $event) {
            $catalog[$key] = [
                'key' => $key,
                'label' => $event['label'],
                'description' => $event['description'],
            ];
        }

        return $catalog;
    }

    public function __construct(
        private readonly TenantSettingService $tenantSettings,
    ) {}

    /**
     * @return array{events: list<array{key: string, label: string, description: string}>, channels: array<string, array{in_app: bool, email: bool}>}
     */
    public function all(): array
    {
        return [
            'events' => array_values(array_intersect_key(
                self::catalog(),
                CompanyModulePermissions::visibleNotificationEvents(PermissionCatalog::notificationEvents()),
            )),
            'channels' => $this->channels(),
        ];
    }

    /**
     * @return array<string, array{in_app: bool, email: bool}>
     */
    public function channels(): array
    {
        $stored = $this->tenantSettings->get(self::SETTING_KEY, []);
        $stored = is_array($stored) ? $stored : [];

        $channels = [];

        foreach (self::catalog() as $key => $event) {
            $row = is_array($stored[$key] ?? null) ? $stored[$key] : [];

            $channels[$key] = [
                'in_app' => array_key_exists('in_app', $row) ? (bool) $row['in_app'] : true,
                'email' => array_key_exists('email', $row) ? (bool) $row['email'] : false,
            ];
        }

        return $channels;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sync(array $data): void
    {
        $incoming = $data['notification_channels'] ?? $data['channels'] ?? [];
        $incoming = is_array($incoming) ? $incoming : [];

        $channels = [];

        foreach (self::catalog() as $key => $event) {
            $row = is_array($incoming[$key] ?? null) ? $incoming[$key] : [];

            $channels[$key] = [
                'in_app' => $this->booleanOrDefault($row['in_app'] ?? null, true),
                'email' => $this->booleanOrDefault($row['email'] ?? null, false),
            ];
        }

        $this->tenantSettings->set(self::SETTING_KEY, $channels);
    }

    public function enabled(string $event, string $channel): bool
    {
        $channels = $this->channels();

        return (bool) ($channels[$event][$channel] ?? false);
    }

    private function booleanOrDefault(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
