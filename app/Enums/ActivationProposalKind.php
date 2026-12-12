<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationProposalKind: string
{
    case Partner = 'partner';
    case Product = 'product';
    case OperationNature = 'operation_nature';
    case FinancialTitle = 'financial_title';
    case CommercialDocument = 'commercial_document';
    case TaxGroupCreate = 'tax_group_create';
    case TaxGroupRules = 'tax_group_rules';
    case ProductTaxGroup = 'product_tax_group';
    case FiscalFinding = 'fiscal_finding';
    case Branch = 'branch';
    case Warehouse = 'warehouse';
    case ProductSupplier = 'product_supplier';
    case PaymentMethod = 'payment_method';

    public function label(): string
    {
        return match ($this) {
            self::Branch => 'Filial',
            self::Warehouse => 'Depósito',
            self::ProductSupplier => 'Produto × fornecedor',
            self::PaymentMethod => 'Forma de pagamento',
            self::Partner => 'Parceiro',
            self::Product => 'Produto',
            self::OperationNature => 'Natureza de operação',
            self::FinancialTitle => 'Título financeiro',
            self::CommercialDocument => 'Documento comercial',
            self::TaxGroupCreate => 'Novo grupo tributário',
            self::TaxGroupRules => 'Regras de grupo tributário',
            self::ProductTaxGroup => 'Grupo tributário do produto',
            self::FiscalFinding => 'Risco fiscal (informativo)',
        };
    }

    public function isFiscalAdjustment(): bool
    {
        return match ($this) {
            self::TaxGroupCreate, self::TaxGroupRules, self::ProductTaxGroup => true,
            default => false,
        };
    }

    public function requiresFiscalGateBeforeApproval(): bool
    {
        return match ($this) {
            self::TaxGroupCreate,
            self::TaxGroupRules,
            self::ProductTaxGroup,
            self::FiscalFinding,
            self::Branch,
            self::Warehouse,
            self::PaymentMethod,
            self::ProductSupplier => false,
            default => true,
        };
    }

    /** Propostas organizacionais liberadas antes da revisão tributária completa. */
    public function isOrganizational(): bool
    {
        return match ($this) {
            self::Branch, self::Warehouse => true,
            default => false,
        };
    }

    /** Histórico comercial e títulos só após revisão tributária e ajustes sugeridos. */
    public function requiresFullFiscalReviewBeforeApproval(): bool
    {
        return match ($this) {
            self::CommercialDocument, self::FinancialTitle => true,
            default => false,
        };
    }
}
