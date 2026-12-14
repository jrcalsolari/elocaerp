<?php

namespace App\Enums;

/**
 * Condição em que o item volta da locação: danificado vai para manutenção/vistoria, ausente não entra no estoque.
 */
enum ReturnItemCondition: string
{
    case Good = 'good';
    case Damaged = 'damaged';
    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Bom',
            self::Damaged => 'Danificado',
            self::Missing => 'Ausente',
        };
    }
}
