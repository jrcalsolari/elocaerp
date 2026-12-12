<?php

namespace App\Reports\Support;

use App\Reports\ReportDefinition;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\FieldExpenseTqlFields;
use App\Support\Tql\FieldFormSubmissionTqlFields;
use App\Support\Tql\FieldPendingTqlFields;
use App\Support\Tql\FieldVisitTqlFields;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\OperationalCommitmentTqlFields;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\StockMovementTqlFields;
use App\Support\Tql\TqlRelationValues;

final class ReportFilterSchema
{
    /** @var array<string, string> */
    private const HUB_LABELS = [
        'cadastros' => 'Cadastros',
        'financeiro' => 'Financeiro',
        'contratos' => 'Contratos',
        'vendas' => 'Vendas',
        'os' => 'Ordens de serviço',
        'campo' => 'Serviços de campo',
        'estoque' => 'Estoque',
        'fiscal' => 'Fiscal',
        'atendimentos' => 'Atendimentos',
        'logs' => 'Auditoria',
    ];

    public static function hubLabel(string $hub): string
    {
        return self::HUB_LABELS[$hub] ?? $hub;
    }

    /**
     * @return array{tqlSchema: array|null, fieldLabels: array<string, string>}
     */
    public static function forDefinition(ReportDefinition $definition): array
    {
        $fields = self::fieldDefinitions($definition);

        if ($fields === []) {
            return [
                'tqlSchema' => null,
                'fieldLabels' => [],
            ];
        }

        return [
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => self::fieldLabels($definition),
        ];
    }

    /**
     * @return array<string, array>
     */
    private static function fieldDefinitions(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', '');
        $customFields = app(EntityCustomFieldColumns::class);
        $context = ReportEntityContext::forDefinition($definition);

        $base = match ($definition->engine) {
            'partner' => TqlRelationValues::enrichPartnerFields(PartnerTqlFields::definitions()),
            'product' => ProductTqlFields::definitions(),
            'asset' => TqlRelationValues::enrichAssetFields(AssetTqlFields::definitions()),
            'commercial_document' => TqlRelationValues::enrichCommercialDocumentFields(
                CommercialDocumentTqlFields::forReportTypes((array) $definition->option('types', [])),
            ),
            'commercial_line' => TqlRelationValues::enrichCommercialDocumentFields(CommercialDocumentTqlFields::definitions()),
            'financial' => TqlRelationValues::enrichFinancialTitleFields(FinancialTitleTqlFields::definitions()),
            'bank_slip' => FinancialTitleTqlFields::definitions(),
            'fiscal' => FiscalDocumentTqlFields::definitions(),
            'operational_shipment' => TqlRelationValues::enrichShipmentFields(ShipmentTqlFields::definitions()),
            'operational_return' => TqlRelationValues::enrichReturnEntryFields(ReturnEntryTqlFields::definitions()),
            'inspection' => InspectionTqlFields::definitions(),
            'commitment' => TqlRelationValues::enrichCommitmentFields(OperationalCommitmentTqlFields::definitions()),
            'billing_cycle' => BillingCycleTqlFields::definitions(),
            'activity' => [],
            'field_visit' => FieldVisitTqlFields::definitions(),
            'field_pending' => FieldPendingTqlFields::definitions(),
            'field_expense' => FieldExpenseTqlFields::definitions(),
            'field_form_submission' => FieldFormSubmissionTqlFields::definitions(),
            'field_visit_status_time' => FieldVisitTqlFields::definitions(),
            'stock' => match ($preset) {
                'movimentacoes', 'transferencias' => StockMovementTqlFields::definitions(),
                default => ProductTqlFields::definitions(),
            },
            default => [],
        };

        if ($base === [] || $context['entity'] === null) {
            return $base;
        }

        return $customFields->tqlFields($context['entity'], $base, $context['scope']);
    }

    /**
     * @return array<string, string>
     */
    private static function fieldLabels(ReportDefinition $definition): array
    {
        $customFields = app(EntityCustomFieldColumns::class);
        $context = ReportEntityContext::forDefinition($definition);

        $base = match ($definition->engine) {
            'partner' => PartnerTqlFields::labels(),
            'product' => ProductTqlFields::labels(),
            'asset' => AssetTqlFields::labels(),
            'commercial_document' => CommercialDocumentTqlFields::labelsForReportTypes((array) $definition->option('types', [])),
            'commercial_line' => CommercialDocumentTqlFields::labels(),
            'financial', 'bank_slip' => FinancialTitleTqlFields::labels(),
            'fiscal' => FiscalDocumentTqlFields::labels(),
            'operational_shipment' => ShipmentTqlFields::labels(),
            'operational_return' => ReturnEntryTqlFields::labels(),
            'inspection' => InspectionTqlFields::labels(),
            'commitment' => OperationalCommitmentTqlFields::labels(),
            'billing_cycle' => BillingCycleTqlFields::labels(),
            'activity' => [],
            'field_visit' => FieldVisitTqlFields::labels(),
            'field_pending' => FieldPendingTqlFields::labels(),
            'field_expense' => FieldExpenseTqlFields::labels(),
            'field_form_submission' => FieldFormSubmissionTqlFields::labels(),
            'field_visit_status_time' => FieldVisitTqlFields::labels(),
            'stock' => match ((string) $definition->option('preset', '')) {
                'movimentacoes', 'transferencias' => StockMovementTqlFields::labels(),
                default => ProductTqlFields::labels(),
            },
            default => [],
        };

        if ($base === [] || $context['entity'] === null) {
            return $base;
        }

        return $customFields->tqlLabels($context['entity'], $base, $context['scope']);
    }
}
