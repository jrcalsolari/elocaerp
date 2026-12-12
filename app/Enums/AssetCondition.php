<?php

namespace App\Enums;

enum AssetCondition: string
{
    case Excellent = 'excellent';
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';

    public function label(): string
    {
        return match ($this) {
            self::Excellent => 'Ótimo',
            self::Good => 'Bom',
            self::Fair => 'Regular',
            self::Poor => 'Ruim',
        };
    }
}
