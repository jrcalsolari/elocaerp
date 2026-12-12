<?php

namespace App\Support\Field;

use App\Services\Organization\TenantSettingService;

final class FieldSatisfactionSettings
{
    public const SETTING_KEY = 'field.satisfaction';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'auto_email_on_visit_completed' => true,
            'auto_email_visit_report' => true,
            'min_stars' => 1,
            'max_stars' => 5,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forTenant(TenantSettingService $settings): array
    {
        $stored = $settings->get(self::SETTING_KEY);
        if (! is_array($stored)) {
            return self::defaults();
        }

        return array_replace_recursive(self::defaults(), $stored);
    }
}
