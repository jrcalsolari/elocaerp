<?php

namespace App\Enums;

enum LineType: string
{
    case RentalMovable = 'rental_movable';
    case RentalRealty = 'rental_realty';
    case Service = 'service';
    case Freight = 'freight';
    case Deposit = 'deposit';
    case Damage = 'damage';
    case Goods = 'goods';
    case LaborAssignment = 'labor_assignment';

    /**
     * @return list<string>
     */
    public static function aliases(self $type): array
    {
        return match ($type) {
            self::RentalMovable => ['rental', 'rental_movable', 'locacao', 'aluguel'],
            self::RentalRealty => ['rental_realty', 'realty', 'imovel', 'imóvel'],
            self::Service => ['service', 'servico', 'serviço'],
            self::Freight => ['freight', 'frete'],
            self::Deposit => ['deposit', 'caucao', 'caução'],
            self::Damage => ['damage', 'dano', 'multa', 'penalty'],
            self::Goods => ['goods', 'sale', 'merchandise', 'peca', 'peça'],
            self::LaborAssignment => ['labor_assignment', 'cessao_mo', 'mao_de_obra'],
        };
    }

    public static function fromAlias(string $raw): self
    {
        $normalized = strtolower(trim($raw));

        foreach (self::cases() as $case) {
            if (in_array($normalized, self::aliases($case), true)) {
                return $case;
            }
        }

        return self::RentalMovable;
    }

    public function isTaxableRental(): bool
    {
        return in_array($this, [self::RentalMovable, self::RentalRealty], true);
    }

    public function isExcludedFromBase(): bool
    {
        return $this === self::Deposit;
    }
}
