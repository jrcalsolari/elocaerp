<?php

namespace App\Reports\Support;

final class ReportTotalsLabels
{
    /** @var array<string, string> */
    private const LABELS = [
        'count' => 'Registros',
        'total_value' => 'Valor total',
        'total_cost' => 'Custo total',
        'total_profit' => 'Lucro',
        'entries' => 'Entradas',
        'exits' => 'Saídas',
        'balance' => 'Saldo',
        'total_amount' => 'Valor',
        'total_paid' => 'Pago',
        'total_commission' => 'Comissão',
        'revenue' => 'Receitas',
        'expense' => 'Despesas',
        'result' => 'Resultado',
        'total' => 'Total',
        'quantity' => 'Quantidade',
        'amount' => 'Valor',
    ];

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }
}
