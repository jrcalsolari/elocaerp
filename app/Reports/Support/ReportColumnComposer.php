<?php

namespace App\Reports\Support;

use App\Reports\ReportDefinition;
use App\Support\Export\CommercialLineListExportColumns;
use App\Support\Export\PartnerListExportColumns;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\ShipmentTqlFields;

final class ReportColumnComposer
{
    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public static function catalogFor(ReportDefinition $definition): array
    {
        $grain = self::grainFor($definition);

        return match ($grain) {
            ReportGrain::LineItem => CommercialLineListExportColumns::definitions(),
            ReportGrain::Partner => self::partnerCatalog($definition),
            ReportGrain::FinancialTitle => self::financialTitleColumns(),
            ReportGrain::OperationalCommitment => self::commitmentCatalog(),
            ReportGrain::OperationalShipment => self::shipmentColumns(),
            default => [],
        };
    }

    public static function grainFor(ReportDefinition $definition): ?ReportGrain
    {
        return match ($definition->engine) {
            'commercial_line' => ReportGrain::LineItem,
            'partner' => ReportGrain::Partner,
            'financial' => ReportGrain::FinancialTitle,
            'commitment' => ReportGrain::OperationalCommitment,
            'operational_shipment' => ReportGrain::OperationalShipment,
            default => null,
        };
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function partnerCatalog(ReportDefinition $definition): array
    {
        $columns = [];
        foreach (PartnerListExportColumns::definitions() as $column) {
            $columns[] = [
                'key' => $column['key'],
                'label' => $column['label'],
                'default' => in_array($column['key'], ['name', 'document', 'phone', 'email', 'status'], true),
            ];
        }

        if ($definition->option('preset') === 'aniversariantes') {
            foreach ($columns as &$column) {
                $column['default'] = in_array($column['key'], ['name', 'birth_date', 'phone', 'email'], true);
            }
        }

        return $columns;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public static function financialTitleColumns(): array
    {
        $labels = FinancialTitleTqlFields::labels();
        $defaults = ['partner', 'description', 'due_date', 'status', 'amount', 'commercial_document'];

        $keys = array_keys($labels);
        $keys = array_merge($keys, [
            'balance', 'paid_amount', 'competence_date', 'cost_center', 'notes',
            'gross_amount', 'withholding_amount', 'interest_amount', 'discount_amount',
            'doc_commercial_number', 'doc_commercial_total',
            'fiscal_number', 'partner_document', 'partner_email', 'partner_phone',
        ]);

        $extraLabels = [
            'balance' => 'Saldo',
            'paid_amount' => 'Pago',
            'competence_date' => 'Competência',
            'cost_center' => 'Centro de custo',
            'notes' => 'Observações',
            'gross_amount' => 'Valor bruto',
            'withholding_amount' => 'Retenções',
            'interest_amount' => 'Juros',
            'discount_amount' => 'Desconto',
            'doc_commercial_number' => 'Doc. comercial — número',
            'doc_commercial_total' => 'Doc. comercial — total',
            'fiscal_number' => 'Documento fiscal — número',
            'partner_document' => 'Parceiro — documento',
            'partner_email' => 'Parceiro — e-mail',
            'partner_phone' => 'Parceiro — telefone',
        ];

        $columns = [];
        foreach (array_unique($keys) as $key) {
            $columns[] = [
                'key' => $key,
                'label' => ReportColumnLabels::resolve($key, array_merge($labels, $extraLabels)),
                'default' => in_array($key, $defaults, true),
            ];
        }

        foreach (PartnerListExportColumns::definitions() as $column) {
            $key = 'partner_'.$column['key'];
            $columns[] = [
                'key' => $key,
                'label' => 'Parceiro — '.$column['label'],
                'default' => false,
            ];
        }

        return $columns;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public static function shipmentColumns(): array
    {
        $labels = ShipmentTqlFields::labels();
        $defaults = ['branch', 'number', 'document', 'customer', 'shipped_at', 'status', 'products'];
        $computed = [
            'number' => 'Código envio',
            'rental_number' => 'Locação',
            'customer' => 'Cliente',
            'shipment_date' => 'Data envio',
            'products' => 'Produtos',
        ];

        $keys = array_unique(array_merge(array_keys($labels), array_keys($computed)));

        $columns = [];
        foreach ($keys as $key) {
            $columns[] = [
                'key' => $key,
                'label' => ReportColumnLabels::resolve($key, array_merge($labels, $computed)),
                'default' => in_array($key, $defaults, true),
            ];
        }

        return $columns;
    }

    private static function commitmentCatalog(): array
    {
        return [
            ['key' => 'rental_number', 'label' => 'Locação', 'default' => true],
            ['key' => 'product', 'label' => 'Produto', 'default' => true],
            ['key' => 'asset', 'label' => 'Bem', 'default' => true],
            ['key' => 'asset_serial', 'label' => 'Bem — série'],
            ['key' => 'asset_tag', 'label' => 'Bem — patrimônio'],
            ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
            ['key' => 'branch', 'label' => 'Filial'],
            ['key' => 'start_date', 'label' => 'Início', 'default' => true],
            ['key' => 'end_date', 'label' => 'Fim', 'default' => true],
            ['key' => 'quantity', 'label' => 'Quantidade', 'default' => true],
            ['key' => 'status', 'label' => 'Situação', 'default' => true],
            ['key' => 'commitment_type', 'label' => 'Tipo'],
        ];
    }
}
