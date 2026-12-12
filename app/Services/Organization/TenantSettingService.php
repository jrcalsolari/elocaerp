<?php

namespace App\Services\Organization;

use App\Models\TenantSetting;
use Illuminate\Support\Facades\Schema;

class TenantSettingService
{
    public const RENTAL_ASSET_SELECTION_ENABLED = 'rental.asset_selection.enabled';

    public const RENTAL_ASSET_SELECTION_REQUIRED = 'rental.asset_selection.required';

    public const PDV_DEFAULT_CONSUMER_PARTNER_ID = 'pdv.default_consumer_partner_id';

    public const TIMEZONE = 'company.timezone';

    public const DEFAULT_TIMEZONE = 'America/Sao_Paulo';

    public const SECURITY_MFA_METHODS = 'security.mfa_methods';

    public const SHIPMENT_SERVICE_ORDER_MODE = 'operation.shipment.service_order_mode';

    public const SHIPMENT_SERVICE_ORDER_GROUPING = 'operation.shipment.service_order_grouping';

    public const RENTAL_RETURN_SERVICE_ORDER_MODE = 'operation.rental_return.service_order_mode';

    public const RENTAL_RETURN_SERVICE_ORDER_GROUPING = 'operation.rental_return.service_order_grouping';

    public const SERVICE_ORDER_MODE_OFF = 'off';

    public const SERVICE_ORDER_MODE_MANUAL = 'manual';

    public const SERVICE_ORDER_MODE_AUTO = 'auto';

    public const SERVICE_ORDER_GROUPING_ALL = 'all';

    public const SERVICE_ORDER_GROUPING_PER_EQUIPMENT = 'per_equipment';

    public function timezone(?string $fallback = null): string
    {
        $stored = $this->get(self::TIMEZONE);

        if (is_string($stored) && $stored !== '') {
            return $stored;
        }

        return $fallback ?? (string) config('app.timezone', self::DEFAULT_TIMEZONE);
    }

    /**
     * @return array{enabled: bool, required: bool}
     */
    public function rentalAssetSelection(): array
    {
        return [
            'enabled' => (bool) $this->get(self::RENTAL_ASSET_SELECTION_ENABLED, false),
            'required' => (bool) $this->get(self::RENTAL_ASSET_SELECTION_REQUIRED, false),
        ];
    }

    /**
     * @param  array{enabled?: bool, required?: bool}  $settings
     */
    public function syncRentalAssetSelection(array $settings): void
    {
        $enabled = (bool) ($settings['enabled'] ?? false);

        $this->set(self::RENTAL_ASSET_SELECTION_ENABLED, $enabled);
        $this->set(
            self::RENTAL_ASSET_SELECTION_REQUIRED,
            $enabled && (bool) ($settings['required'] ?? false),
        );
    }

    /**
     * @return array{
     *     shipment_mode: string,
     *     shipment_grouping: string,
     *     rental_return_mode: string,
     *     rental_return_grouping: string
     * }
     */
    public function logisticsServiceOrderSettings(): array
    {
        return [
            'shipment_mode' => $this->normalizeServiceOrderMode(
                $this->get(self::SHIPMENT_SERVICE_ORDER_MODE, self::SERVICE_ORDER_MODE_OFF),
            ),
            'shipment_grouping' => $this->normalizeServiceOrderGrouping(
                $this->get(self::SHIPMENT_SERVICE_ORDER_GROUPING, self::SERVICE_ORDER_GROUPING_ALL),
            ),
            'rental_return_mode' => $this->normalizeServiceOrderMode(
                $this->get(self::RENTAL_RETURN_SERVICE_ORDER_MODE, self::SERVICE_ORDER_MODE_OFF),
            ),
            'rental_return_grouping' => $this->normalizeServiceOrderGrouping(
                $this->get(self::RENTAL_RETURN_SERVICE_ORDER_GROUPING, self::SERVICE_ORDER_GROUPING_ALL),
            ),
        ];
    }

    /**
     * @param  array{
     *     shipment_mode?: string,
     *     shipment_grouping?: string,
     *     rental_return_mode?: string,
     *     rental_return_grouping?: string
     * }  $settings
     */
    public function syncLogisticsServiceOrderSettings(array $settings): void
    {
        if (array_key_exists('shipment_mode', $settings)) {
            $this->set(
                self::SHIPMENT_SERVICE_ORDER_MODE,
                $this->normalizeServiceOrderMode($settings['shipment_mode']),
            );
        }

        if (array_key_exists('shipment_grouping', $settings)) {
            $this->set(
                self::SHIPMENT_SERVICE_ORDER_GROUPING,
                $this->normalizeServiceOrderGrouping($settings['shipment_grouping']),
            );
        }

        if (array_key_exists('rental_return_mode', $settings)) {
            $this->set(
                self::RENTAL_RETURN_SERVICE_ORDER_MODE,
                $this->normalizeServiceOrderMode($settings['rental_return_mode']),
            );
        }

        if (array_key_exists('rental_return_grouping', $settings)) {
            $this->set(
                self::RENTAL_RETURN_SERVICE_ORDER_GROUPING,
                $this->normalizeServiceOrderGrouping($settings['rental_return_grouping']),
            );
        }
    }

    public function normalizeServiceOrderMode(mixed $value): string
    {
        $modes = [
            self::SERVICE_ORDER_MODE_OFF,
            self::SERVICE_ORDER_MODE_MANUAL,
            self::SERVICE_ORDER_MODE_AUTO,
        ];

        return in_array($value, $modes, true)
            ? (string) $value
            : self::SERVICE_ORDER_MODE_OFF;
    }

    public function normalizeServiceOrderGrouping(mixed $value): string
    {
        $groupings = [
            self::SERVICE_ORDER_GROUPING_ALL,
            self::SERVICE_ORDER_GROUPING_PER_EQUIPMENT,
        ];

        return in_array($value, $groupings, true)
            ? (string) $value
            : self::SERVICE_ORDER_GROUPING_ALL;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (! Schema::hasTable('tenant_settings')) {
            return $default;
        }

        $setting = TenantSetting::query()->where('key', $key)->first();

        if ($setting === null || $setting->value === null) {
            return $default;
        }

        return $setting->value;
    }

    public function set(string $key, mixed $value): void
    {
        TenantSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }

    /**
     * @param  list<string>  $methods
     */
    public function syncMfaMethods(array $methods): void
    {
        $allowed = ['email', 'totp'];
        $normalized = array_values(array_unique(array_intersect($allowed, $methods)));

        $this->set(self::SECURITY_MFA_METHODS, $normalized);
    }

    /**
     * @return list<string>
     */
    public function mfaMethods(): array
    {
        $value = $this->get(self::SECURITY_MFA_METHODS, []);

        return is_array($value) ? $value : [];
    }
}
