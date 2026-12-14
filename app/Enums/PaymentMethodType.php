<?php

namespace App\Enums;

/**
 * Tipo da forma de pagamento: fonte única da validação (`ValidatesPaymentMethodPayload`), das opções do formulário
 * (`paymentMethodTypeOptions` em resources/js/config/constants.js, conferido por teste) e dos rótulos (QA2-X-008).
 */
enum PaymentMethodType: string
{
    case Cash = 'cash';
    case Pix = 'pix';
    case Card = 'card';
    case BankSlip = 'bank_slip';
    case Transfer = 'transfer';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Dinheiro',
            self::Pix => 'PIX',
            self::Card => 'Cartão',
            self::BankSlip => 'Boleto',
            self::Transfer => 'Transferência',
            self::Other => 'Outro',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
