<?php

namespace App\Enums;

enum ServiceOrderMaintenanceType: string
{
    case Corrective = 'corrective';
    case Preventive = 'preventive';
    case TechnicalAssistance = 'technical_assistance';
    case Installation = 'installation';
    case Inspection = 'inspection';
    case Calibration = 'calibration';
    case Warranty = 'warranty';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Corrective => 'Manutenção corretiva',
            self::Preventive => 'Manutenção preventiva',
            self::TechnicalAssistance => 'Assistência técnica',
            self::Installation => 'Instalação',
            self::Inspection => 'Inspeção',
            self::Calibration => 'Calibração',
            self::Warranty => 'Garantia',
            self::Other => 'Outros',
        };
    }

    public static function labelFor(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::tryFrom($value)?->label() ?? $value;
    }

    public static function normalize(?string $value): string
    {
        return self::tryFrom((string) ($value ?? ''))?->value ?? self::Corrective->value;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function catalog(): array
    {
        return collect(self::cases())
            ->map(fn (self $type) => ['id' => $type->value, 'name' => $type->label()])
            ->all();
    }
}
