<?php

namespace App\Support\Auth;

use App\Services\Organization\TenantSettingService;

class TenantMfaPolicy
{
    public const METHOD_EMAIL = 'email';

    public const METHOD_TOTP = 'totp';

    public function __construct(private readonly TenantSettingService $settings) {}

    /**
     * @return list<string>
     */
    public function enabledMethods(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        $raw = $this->settings->get(TenantSettingService::SECURITY_MFA_METHODS, []);

        if (! is_array($raw)) {
            return [];
        }

        $allowed = [self::METHOD_EMAIL, self::METHOD_TOTP];

        return array_values(array_intersect($allowed, $raw));
    }

    public function requiresMfa(): bool
    {
        return $this->enabledMethods() !== [];
    }

    public function allowsEmail(): bool
    {
        return in_array(self::METHOD_EMAIL, $this->enabledMethods(), true);
    }

    public function allowsTotp(): bool
    {
        return in_array(self::METHOD_TOTP, $this->enabledMethods(), true);
    }
}
