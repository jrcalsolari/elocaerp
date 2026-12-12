<?php

namespace App\Cnab;

use App\Cnab\Contracts\CnabBankAdapter;
use InvalidArgumentException;

final class CnabBankAdapterFactory
{
    /** @var array<string, class-string<CnabBankAdapter>>|null */
    private static ?array $adaptersByCode = null;

    /** @var array<string, class-string<CnabBankAdapter>>|null */
    private static ?array $adaptersBySlug = null;

    public static function forBankCode(string $bankCode): CnabBankAdapter
    {
        $normalized = str_pad(preg_replace('/\D/', '', $bankCode) ?? '', 3, '0', STR_PAD_LEFT);

        $class = self::discover()['byCode'][$normalized] ?? null;

        if ($class === null) {
            throw new InvalidArgumentException("Banco {$normalized} sem adapter CNAB registrado.");
        }

        return app($class);
    }

    public static function forSlug(string $slug): CnabBankAdapter
    {
        $class = self::discover()['bySlug'][$slug] ?? null;

        if ($class === null) {
            throw new InvalidArgumentException("Adapter CNAB '{$slug}' não encontrado.");
        }

        return app($class);
    }

    /**
     * @return list<CnabBankAdapter>
     */
    public static function all(): array
    {
        return array_map(
            fn (string $class) => app($class),
            array_values(self::discover()['bySlug']),
        );
    }

    /**
     * @return array{byCode: array<string, class-string<CnabBankAdapter>>, bySlug: array<string, class-string<CnabBankAdapter>>}
     */
    private static function discover(): array
    {
        if (self::$adaptersByCode !== null && self::$adaptersBySlug !== null) {
            return ['byCode' => self::$adaptersByCode, 'bySlug' => self::$adaptersBySlug];
        }

        self::$adaptersByCode = [];
        self::$adaptersBySlug = [];

        $basePath = app_path('Cnab/Banks');

        if (! is_dir($basePath)) {
            return ['byCode' => self::$adaptersByCode, 'bySlug' => self::$adaptersBySlug];
        }

        foreach (scandir($basePath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'Concerns') {
                continue;
            }

            $adapterFile = "{$basePath}/{$entry}/Adapter.php";

            if (! is_file($adapterFile)) {
                continue;
            }

            $class = "App\\Cnab\\Banks\\{$entry}\\Adapter";

            if (! class_exists($class) || ! is_subclass_of($class, CnabBankAdapter::class)) {
                continue;
            }

            /** @var class-string<CnabBankAdapter> $class */
            $code = $class::bankCode();
            $slug = $class::slug();

            self::$adaptersByCode[$code] = $class;
            self::$adaptersBySlug[$slug] = $class;
        }

        return ['byCode' => self::$adaptersByCode, 'bySlug' => self::$adaptersBySlug];
    }
}
