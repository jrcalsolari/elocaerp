<?php

namespace App\Support\Commercial;

/**
 * Regras de valor do documento comercial validadas no FormRequest (tela, API e copiloto pelas mesmas rotas).
 * QA2-COM-032: o desconto não pode passar do subtotal dos itens (o total nunca fica negativo).
 */
class DocumentAmountRules
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function discountViolations(array $input): array
    {
        $discount = $input['discount'] ?? null;

        if (! is_numeric($discount) || (float) $discount <= 0) {
            return [];
        }

        $subtotal = self::itemsSubtotal((array) ($input['items'] ?? []));

        if ($subtotal === null || (float) $discount <= $subtotal + 0.005) {
            return [];
        }

        return [
            'discount' => sprintf(
                'O desconto (R$ %s) não pode ser maior que o subtotal dos itens (R$ %s).',
                number_format((float) $discount, 2, ',', '.'),
                number_format($subtotal, 2, ',', '.'),
            ),
        ];
    }

    /**
     * Subtotal informado no payload; null quando algum item ainda vai receber o preço do cadastro/tabela.
     *
     * @param  array<int|string, mixed>  $items
     */
    public static function itemsSubtotal(array $items): ?float
    {
        $subtotal = 0.0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (isset($item['total']) && is_numeric($item['total'])) {
                $subtotal += (float) $item['total'];

                continue;
            }

            if (! isset($item['unit_price']) || ! is_numeric($item['unit_price'])) {
                return null;
            }

            $subtotal += (float) ($item['quantity'] ?? 1) * (float) $item['unit_price'];
        }

        return round($subtotal, 2);
    }
}
