<?php

namespace App\Support\Field;

use App\Services\Organization\TenantSettingService;

final class FieldMobileSettings
{
    public const KEY_CHECK_IN_RADIUS_M = 'field.mobile.check_in_radius_m';

    public const KEY_ENFORCE_COMPLETION = 'field.mobile.enforce_completion_checklist';

    public const KEY_ALLOW_REORDER_AGENDA = 'field.mobile.allow_reorder_agenda';

    public const KEY_ALLOW_OUT_OF_ORDER_START = 'field.mobile.allow_out_of_order_start';

    public const KEY_ALLOW_PHOTO_GALLERY = 'field.mobile.allow_photo_gallery';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'check_in_radius_meters' => 300,
            'enforce_completion_checklist' => true,
            'allow_reorder_agenda' => false,
            'allow_out_of_order_start' => true,
            'allow_photo_gallery' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forBootstrap(TenantSettingService $settings): array
    {
        $radius = (int) $settings->get(self::KEY_CHECK_IN_RADIUS_M, 300);

        return [
            'check_in_radius_meters' => max(50, min(2000, $radius)),
            'enforce_completion_checklist' => (bool) $settings->get(self::KEY_ENFORCE_COMPLETION, true),
            'allow_reorder_agenda' => (bool) $settings->get(self::KEY_ALLOW_REORDER_AGENDA, false),
            'allow_out_of_order_start' => (bool) $settings->get(self::KEY_ALLOW_OUT_OF_ORDER_START, true),
            'allow_photo_gallery' => (bool) $settings->get(self::KEY_ALLOW_PHOTO_GALLERY, true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forPanel(TenantSettingService $settings): array
    {
        return [
            'check_in_radius_m' => (int) $settings->get(self::KEY_CHECK_IN_RADIUS_M, 300),
            'enforce_completion_checklist' => (bool) $settings->get(self::KEY_ENFORCE_COMPLETION, true),
            'allow_reorder_agenda' => (bool) $settings->get(self::KEY_ALLOW_REORDER_AGENDA, false),
            'allow_out_of_order_start' => (bool) $settings->get(self::KEY_ALLOW_OUT_OF_ORDER_START, true),
            'allow_photo_gallery' => (bool) $settings->get(self::KEY_ALLOW_PHOTO_GALLERY, true),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function syncFromPanel(TenantSettingService $settings, array $validated): void
    {
        if (array_key_exists('check_in_radius_m', $validated)) {
            $settings->set(self::KEY_CHECK_IN_RADIUS_M, (int) $validated['check_in_radius_m']);
        }
        if (array_key_exists('enforce_completion_checklist', $validated)) {
            $settings->set(self::KEY_ENFORCE_COMPLETION, (bool) $validated['enforce_completion_checklist']);
        }
        if (array_key_exists('allow_reorder_agenda', $validated)) {
            $settings->set(self::KEY_ALLOW_REORDER_AGENDA, (bool) $validated['allow_reorder_agenda']);
        }
        if (array_key_exists('allow_out_of_order_start', $validated)) {
            $settings->set(self::KEY_ALLOW_OUT_OF_ORDER_START, (bool) $validated['allow_out_of_order_start']);
        }
        if (array_key_exists('allow_photo_gallery', $validated)) {
            $settings->set(self::KEY_ALLOW_PHOTO_GALLERY, (bool) $validated['allow_photo_gallery']);
        }
    }
}
