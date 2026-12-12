<?php

namespace App\Reports\Support;

use App\Reports\ReportDefinition;

/**
 * Quais totais aparecem no rodapé (hub, print, export) por relatório.
 */
final class ReportFooterTotals
{
    /**
     * @param  array<string, mixed>  $totals
     * @return array<string, mixed>
     */
    public static function filter(ReportDefinition $definition, array $totals): array
    {
        $allowed = array_flip(self::allowedKeys($definition));
        $filtered = [];

        foreach ($totals as $key => $value) {
            if (! isset($allowed[$key])) {
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $filtered[$key] = $value;
        }

        return $filtered;
    }

    /**
     * @return list<string>
     */
    public static function allowedKeys(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', '');

        return match ($definition->engine) {
            'partner', 'product', 'asset', 'operational_shipment', 'operational_return', 'commitment',
            'inspection', 'activity', 'equipment', 'status_time', 'ticket_stage_time', 'field_visit',
            'field_pending', 'field_form_submission', 'field_visit_status_time', 'abc' => ['count'],
            'field_expense' => ['count', 'total_amount'],
            'commercial_line' => ['count', 'total_value'],
            'ranking' => ['count', 'total_value'],
            'fiscal' => ['count', 'total_value'],
            'stock' => ['count'],
            'bank_slip' => ['count', 'total_amount'],
            'billing_cycle' => ['count', 'total_amount'],
            'commission' => self::commissionKeys($preset),
            'financial' => self::financialKeys($preset),
            'commercial_document' => self::commercialDocumentKeys($preset),
            default => ['count'],
        };
    }

    /**
     * @return list<string>
     */
    private static function commercialDocumentKeys(string $preset): array
    {
        if ($preset === 'chamados') {
            return ['count'];
        }

        if (in_array($preset, ['vendas', 'os', 'compras', 'trocas', 'devolucoes', 'devolucoes_locacao'], true)) {
            return ['count', 'total_value', 'total_cost', 'total_profit'];
        }

        if (in_array($preset, ['orcamentos', 'cotacoes', 'locacoes', 'assinaturas', 'contratos_servico', 'propostas', 'negociacoes'], true)) {
            return ['count', 'total_value'];
        }

        return ['count', 'total_value', 'total_cost', 'total_profit'];
    }

    /**
     * @return list<string>
     */
    private static function financialKeys(string $preset): array
    {
        return match ($preset) {
            'extrato' => ['count', 'entries', 'exits', 'balance'],
            'contas_receber', 'contas_pagar' => ['count', 'total_amount', 'total_paid'],
            'baixas' => ['count', 'total_amount'],
            'centro_custos', 'plano_contas', 'contas_bancarias' => ['count'],
            default => ['count', 'total_amount', 'total_paid'],
        };
    }

    /**
     * @return list<string>
     */
    private static function commissionKeys(string $preset): array
    {
        if (in_array($preset, ['comissao_produto', 'comissao_servico', 'comissao_os_tecnico'], true)) {
            return ['count'];
        }

        return ['count', 'total_commission'];
    }
}
