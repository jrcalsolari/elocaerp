<?php

namespace App\Reports\Support;

use App\Enums\BankSlipStatus;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Enums\TicketStatus;
use App\Reports\ReportDefinition;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Financial\FinancialTitleStatusService;
use App\Support\Api\ApiLabelPresenter;

final class ReportDisplayFormatter
{
    public function __construct(
        private readonly ApiLabelPresenter $labels,
        private readonly FinancialTitleStatusService $titleStatus,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function localizeRows(ReportDefinition $definition, array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }

        return array_map(
            fn (array $row) => $this->localizeRow($definition, $row),
            $rows,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function localizeRow(ReportDefinition $definition, array $row): array
    {
        foreach ($row as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if ($this->isStatusColumn((string) $key)) {
                $row[$key] = $this->formatStatus($definition, (string) $key, $value);

                continue;
            }

            if ($this->isTypeColumn((string) $key)) {
                $row[$key] = $this->formatType($definition, $value);
            }
        }

        return $row;
    }

    private function isStatusColumn(string $key): bool
    {
        return in_array($key, ['status', 'situation', 'situacao'], true)
            || str_ends_with($key, '_status');
    }

    private function isTypeColumn(string $key): bool
    {
        return $key === 'type' || str_ends_with($key, '_type');
    }

    private function formatStatus(ReportDefinition $definition, string $columnKey, mixed $value): string
    {
        $raw = $this->labels->enumValue($value) ?? (string) $value;

        if ($raw === '') {
            return '';
        }

        $commercialType = $this->commercialDocumentType($definition, $columnKey);
        if ($commercialType !== null) {
            return $this->commercialDocumentStatusLabel($commercialType, $raw);
        }

        $entity = $this->statusEntity($definition, $columnKey);

        if ($entity === EntityType::FinancialTitle) {
            return $this->titleStatus->catalogForFrontend()['labels'][$raw] ?? $raw;
        }

        if ($entity !== null) {
            $fromCatalog = $this->labels->statusLabel($entity, $raw);
            if ($fromCatalog !== null && $fromCatalog !== $raw) {
                return $fromCatalog;
            }
        }

        return $this->enumStatusFallback($raw) ?? $raw;
    }

    private function formatType(ReportDefinition $definition, mixed $value): string
    {
        if (is_object($value) && method_exists($value, 'label')) {
            return (string) $value->label();
        }

        $raw = $this->labels->enumValue($value) ?? (string) $value;

        if ($raw === '') {
            return '';
        }

        return match ($definition->engine) {
            'financial', 'bank_slip' => FinancialTitleType::tryFrom($raw)?->label() ?? $raw,
            'fiscal' => FiscalDocumentType::tryFrom($raw)?->label() ?? $raw,
            'commercial_document', 'commercial_line', 'commission' => CommercialDocumentType::tryFrom($raw)?->label() ?? $raw,
            default => $this->labels->enumLabel($value) ?? $raw,
        };
    }

    private function statusEntity(ReportDefinition $definition, string $columnKey): ?EntityType
    {
        if (str_starts_with($columnKey, 'product_') || $columnKey === 'product_status') {
            return EntityType::Product;
        }

        if (str_starts_with($columnKey, 'partner_') || str_starts_with($columnKey, 'customer_')) {
            return EntityType::Partner;
        }

        return match ($definition->engine) {
            'partner' => EntityType::Partner,
            'product', 'stock', 'abc' => EntityType::Product,
            'financial' => EntityType::FinancialTitle,
            'bank_slip' => EntityType::BankSlip,
            'operational_shipment' => EntityType::Shipment,
            'operational_return' => EntityType::StockReturn,
            'inspection' => EntityType::Inspection,
            'fiscal' => EntityType::FiscalDocument,
            'billing_cycle' => EntityType::BillingCycle,
            'ticket_stage_time' => EntityType::Ticket,
            'field_visit', 'field_visit_status_time' => EntityType::FieldVisit,
            'field_pending' => EntityType::FieldPending,
            'field_expense' => EntityType::FieldExpense,
            'commercial_document', 'commission', 'status_time' => $this->commercialDocumentType($definition, $columnKey)?->statusEntityType(),
            'commercial_line' => $this->commercialDocumentType($definition, $columnKey)?->statusEntityType(),
            default => null,
        };
    }

    private function commercialDocumentType(ReportDefinition $definition, string $columnKey): ?CommercialDocumentType
    {
        if (str_starts_with($columnKey, 'product_')) {
            return null;
        }

        $types = $definition->option('types') ?? $definition->option('document_types') ?? [];
        if (is_array($types) && isset($types[0])) {
            return CommercialDocumentType::tryFrom((string) $types[0]);
        }

        return match ((string) $definition->option('preset', '')) {
            'locacoes', 'equipamentos_locados', 'servicos_locados' => CommercialDocumentType::Rental,
            'vendas', 'trocas', 'devolucoes', 'comissao_venda', 'comissao_produto', 'comissao_servico' => CommercialDocumentType::Sale,
            'orcamentos' => CommercialDocumentType::Quotation,
            'os', 'comissao_os_vendedor', 'comissao_os_tecnico' => CommercialDocumentType::ServiceOrder,
            'compras', 'produtos_comprados', 'servicos_contratados' => CommercialDocumentType::PurchaseOrder,
            'cotacoes' => CommercialDocumentType::PurchaseQuote,
            default => null,
        };
    }

    private function commercialDocumentStatusLabel(CommercialDocumentType $type, string $status): string
    {
        if ($type === CommercialDocumentType::Rental) {
            return RentalStateMachine::statusLabel($status);
        }

        if ($type === CommercialDocumentType::Ticket) {
            $fromCatalog = $this->labels->statusLabel(EntityType::Ticket, $status);

            return $fromCatalog !== null && $fromCatalog !== $status
                ? $fromCatalog
                : (TicketStatus::tryFrom($status)?->label() ?? $status);
        }

        $entity = $type->statusEntityType();
        $fromCatalog = $this->labels->statusLabel($entity, $status);
        if ($fromCatalog !== null && $fromCatalog !== $status) {
            return $fromCatalog;
        }

        return CommercialDocumentStatus::tryFrom($status)?->label() ?? $status;
    }

    private function enumStatusFallback(string $raw): ?string
    {
        return TicketStatus::tryFrom($raw)?->label()
            ?? CommercialDocumentStatus::tryFrom($raw)?->label()
            ?? BankSlipStatus::tryFrom($raw)?->label();
    }
}
