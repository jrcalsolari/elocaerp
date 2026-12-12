<?php

namespace App\Cnab;

final class BankCapabilityRegistry
{
    /** @var array<string, BankCapability>|null */
    private static ?array $cache = null;

    public static function forBankCode(string $bankCode): ?BankCapability
    {
        $normalized = str_pad(preg_replace('/\D/', '', $bankCode) ?? '', 3, '0', STR_PAD_LEFT);

        return self::all()[$normalized] ?? null;
    }

    /**
     * @return array<string, BankCapability>
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        self::$cache = [];

        foreach (CnabBankAdapterFactory::all() as $adapter) {
            $capability = $adapter->capability();
            self::$cache[$capability->bankCode] = $capability;
        }

        ksort(self::$cache);

        return self::$cache;
    }

    public static function accountFieldsFor(string $bankCode): array
    {
        return self::forBankCode($bankCode)?->requiredAccountFields ?? [];
    }
}
