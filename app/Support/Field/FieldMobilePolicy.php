<?php

namespace App\Support\Field;

use App\Models\FieldTechnician;
use App\Services\Organization\TenantSettingService;

final class FieldMobilePolicy
{
    public const SETTING_KEY = 'field.mobile.policy';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'allow_create_service_order' => false,
            'allow_create_service_order_for_other_technicians' => false,
            'allow_create_customer' => true,
            'list_customers_on_mobile' => true,
            'require_location_on_visit' => false,
            'notify_geolocation_disabled' => false,
            'show_pending_tasks_menu' => true,
            'agenda_browse_days' => 7,
            'allow_simultaneous_visits' => false,
            'allow_edit_custom_fields' => false,
            'mobile_tickets_enabled' => true,
            'custom_task_card_enabled' => false,
            'custom_task_card_config' => null,
            'photo_watermark' => [
                'address' => true,
                'coordinates' => true,
                'order_identifier' => true,
            ],
            'update_visit_after_completed' => false,
            'update_visit_after_completed_status' => null,
            'auto_geofence_checkin' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forTechnician(
        TenantSettingService $settings,
        ?FieldTechnician $technician,
    ): array {
        $base = array_merge(
            FieldMobileSettings::forBootstrap($settings),
            self::defaults(),
        );

        $tenantPolicy = $settings->get(self::SETTING_KEY);
        if (is_array($tenantPolicy)) {
            $base = array_replace_recursive($base, $tenantPolicy);
        }

        $override = $technician?->mobile_policy;
        if (is_array($override)) {
            $base = array_replace_recursive($base, $override);
        }

        return $base;
    }

    /**
     * Política do tenant sem extras de bootstrap (raio, galeria, etc.).
     *
     * @return array<string, mixed>
     */
    public static function forTenant(TenantSettingService $settings): array
    {
        return array_intersect_key(
            self::forTechnician($settings, null),
            self::defaults(),
        );
    }

    /**
     * @param  array<string, mixed>  $policy
     * @return array<string, mixed>
     */
    public static function sanitize(array $policy): array
    {
        $defaults = self::defaults();
        $filtered = array_intersect_key($policy, $defaults);

        if (isset($filtered['photo_watermark']) && is_array($filtered['photo_watermark'])) {
            $watermarkDefaults = $defaults['photo_watermark'];
            $filtered['photo_watermark'] = array_replace(
                $watermarkDefaults,
                array_intersect_key($filtered['photo_watermark'], $watermarkDefaults),
            );
        }

        $merged = array_replace_recursive($defaults, $filtered);

        foreach ($defaults as $key => $default) {
            if ($key === 'photo_watermark' && is_array($merged['photo_watermark'])) {
                foreach ($default as $watermarkKey => $watermarkDefault) {
                    $merged['photo_watermark'][$watermarkKey] = filter_var(
                        $merged['photo_watermark'][$watermarkKey] ?? $watermarkDefault,
                        FILTER_VALIDATE_BOOLEAN,
                    );
                }

                continue;
            }

            if (is_bool($default)) {
                $merged[$key] = filter_var($merged[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        $merged['agenda_browse_days'] = max(1, min(30, (int) ($merged['agenda_browse_days'] ?? 7)));

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $policy
     */
    public static function persistTenant(TenantSettingService $settings, array $policy): void
    {
        $settings->set(self::SETTING_KEY, self::sanitize($policy));
    }
}
