<?php

namespace App\Enums;

enum AssetStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Allocated = 'allocated';
    case WithClient = 'with_client';
    case Maintenance = 'maintenance';
    case Sold = 'sold';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponível',
            self::Reserved => 'Reservado',
            self::Allocated => 'Alocado',
            self::WithClient => 'Com cliente',
            self::Maintenance => 'Manutenção',
            self::Sold => 'Vendido',
        };
    }

    /**
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Available => [self::Reserved, self::Maintenance, self::Sold],
            self::Reserved => [self::Available, self::Allocated],
            self::Allocated => [self::Reserved, self::WithClient],
            self::WithClient => [self::Maintenance, self::Available],
            self::Maintenance => [self::Available],
            self::Sold => [],
        };
    }

    public function isTransferable(): bool
    {
        return $this === self::Available;
    }

    public static function labelFor(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($value === 'rented') {
            return self::WithClient->label();
        }

        return self::tryFrom($value)?->label()
            ?? str_replace('_', ' ', $value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function catalog(): array
    {
        return collect(self::cases())
            ->map(fn (self $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])
            ->values()
            ->all();
    }
}
