<?php

namespace App\Reports\Support;

use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\CashFlowEntryTqlFields;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\FinancialAccountTqlFields;
use App\Support\Tql\FinancialSettlementTqlFields;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;

/**
 * Rótulos pt-BR para colunas de relatório (fallback após TQL/export por relatório).
 */
final class ReportColumnLabels
{
    /** @var array<string, string>|null */
    private static ?array $catalog = null;

    /**
     * @param  array<string, string>  $overrides
     */
    public static function resolve(string $key, array $overrides = []): string
    {
        if (($overrides[$key] ?? '') !== '') {
            return $overrides[$key];
        }

        return self::catalog()[$key] ?? self::humanize($key);
    }

    /**
     * Rótulo gerado pelo fallback legado em inglês (ucfirst + underscores).
     */
    public static function isLegacyEnglishFallback(string $key, string $label): bool
    {
        return $label === $key
            || $label === ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * @return array<string, string>
     */
    public static function catalog(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }

        self::$catalog = array_merge(
            PartnerTqlFields::labels(),
            ProductTqlFields::labels(),
            AssetTqlFields::labels(),
            CommercialDocumentTqlFields::labels(),
            FinancialTitleTqlFields::labels(),
            CashFlowEntryTqlFields::labels(),
            FinancialSettlementTqlFields::labels(),
            FinancialAccountTqlFields::labels(),
            StockBalanceTqlFields::labels(),
            StockMovementTqlFields::labels(),
            FiscalDocumentTqlFields::labels(),
            InspectionTqlFields::labels(),
            BillingCycleTqlFields::labels(),
            ShipmentTqlFields::labels(),
            self::reportSpecific(),
        );

        return self::$catalog;
    }

    /**
     * @return array<string, string>
     */
    private static function reportSpecific(): array
    {
        return [
            'code' => 'Código',
            'document' => 'Documento',
            'date' => 'Data',
            'rank' => 'Posição',
            'percent' => '%',
            'accumulated_percent' => '% acumulado',
            'abc_class' => 'Classe ABC',
            'total_value' => 'Valor total',
            'orders_count' => 'Pedidos',
            'quantity' => 'Quantidade',
            'sku' => 'Código',
            'customer' => 'Cliente',
            'supplier' => 'Fornecedor',
            'seller' => 'Vendedor',
            'product' => 'Produto',
            'category' => 'Grupo',
            'branch' => 'Filial',
            'warehouse' => 'Depósito',
            'destination_warehouse' => 'Depósito destino',
            'available' => 'Disponível',
            'reserved' => 'Reservado',
            'as_of' => 'Na data',
            'balance_after' => 'Saldo após',
            'access_key' => 'Chave de acesso',
            'tax_total' => 'Impostos',
            'subtotal' => 'Subtotal',
            'rental_number' => 'Nº locação',
            'return_date' => 'Data devolução',
            'products' => 'Produtos',
            'cycle_number' => 'Ciclo',
            'period_start' => 'Início do período',
            'period_end' => 'Fim do período',
            'our_number' => 'Nosso número',
            'document_number' => 'Nº documento',
            'financial_account' => 'Conta financeira',
            'cost_center' => 'Centro de custo',
            'chart_of_account' => 'Plano de contas',
            'competence_date' => 'Competência',
            'amount_in' => 'Entradas',
            'amount_out' => 'Saídas',
            'entries' => 'Entradas',
            'exits' => 'Saídas',
            'balance' => 'Saldo',
            'account' => 'Conta bancária',
            'commission_percent' => '% comissão',
            'commission_value' => 'Valor comissão',
            'occurred_at' => 'Quando',
            'user' => 'Usuário',
            'event' => 'Evento',
            'subject' => 'Registro',
            'equipment' => 'Equipamento',
            'brand' => 'Marca',
            'model' => 'Modelo',
            'serial' => 'Série',
            'maintenance_type' => 'Tipo de O.S.',
            'entered_at' => 'Entrada na situação',
            'exited_at' => 'Saída da situação',
            'duration' => 'Tempo',
            'inspector' => 'Inspetor',
            'inspected_at' => 'Vistoriado em',
            'type' => 'Tipo',
            'channel' => 'Canal',
            'doc_number' => 'Nº documento',
            'product_sku' => 'Código produto',
            'customer_name' => 'Cliente',
            'service_order' => 'O.S.',
            'activity_type' => 'Tipo de atividade',
            'scheduled_at' => 'Agendada em',
        ];
    }

    private static function humanize(string $key): string
    {
        if (str_starts_with($key, 'cf_')) {
            return 'Campo extra — '.substr($key, 3);
        }

        if (str_starts_with($key, 'partner_')) {
            return 'Parceiro — '.self::resolve(substr($key, 8));
        }

        if (str_starts_with($key, 'doc_')) {
            return 'Doc. — '.self::resolve(substr($key, 4));
        }

        if (str_starts_with($key, 'product_')) {
            return 'Produto — '.self::resolve(substr($key, 8));
        }

        if (str_starts_with($key, 'customer_')) {
            return 'Cliente — '.self::resolve(substr($key, 9));
        }

        return ucfirst(str_replace('_', ' ', $key));
    }
}
