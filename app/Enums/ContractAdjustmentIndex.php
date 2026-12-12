<?php

namespace App\Enums;

enum ContractAdjustmentIndex: string
{
    case Ipca = 'ipca';
    case Igpm = 'igpm';
    case Inpc = 'inpc';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Ipca => 'IPCA',
            self::Igpm => 'IGP-M',
            self::Inpc => 'INPC',
            self::Fixed => 'Percentual fixo',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $index) => ['value' => $index->value, 'label' => $index->label()], self::cases());
    }
}
