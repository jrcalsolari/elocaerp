<?php

namespace App\Support\Fiscal;

/**
 * Tipo de ente governamental — tag tpEnteGov (LC 214 / gCompraGov).
 */
final class TpEnteGov
{
    public const UNIAO = 1;

    public const ESTADO = 2;

    public const DISTRITO_FEDERAL = 3;

    public const MUNICIPIO = 4;

    /**
     * Slug interno usado em regras IN 1234 (retenção por esfera).
     */
    public static function sphereSlug(?int $tpEnteGov): string
    {
        return match ((int) ($tpEnteGov ?? 0)) {
            self::UNIAO => 'uniao',
            self::ESTADO => 'estado',
            self::DISTRITO_FEDERAL => 'df',
            self::MUNICIPIO => 'municipio',
            default => 'nenhum',
        };
    }

    public static function fromSphereSlug(?string $sphere): ?int
    {
        return match ($sphere) {
            'uniao' => self::UNIAO,
            'estado' => self::ESTADO,
            'df' => self::DISTRITO_FEDERAL,
            'municipio' => self::MUNICIPIO,
            default => null,
        };
    }

    public static function isGovernmentEntity(?int $tpEnteGov): bool
    {
        return in_array((int) ($tpEnteGov ?? 0), [
            self::UNIAO,
            self::ESTADO,
            self::DISTRITO_FEDERAL,
            self::MUNICIPIO,
        ], true);
    }
}
