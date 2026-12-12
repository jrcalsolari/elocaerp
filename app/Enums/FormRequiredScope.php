<?php

namespace App\Enums;

enum FormRequiredScope: string
{
    case Generic = 'generic';
    case Product = 'product';
    case Asset = 'asset';
    case Receivable = 'receivable';
    case Payable = 'payable';
    case Leads = 'leads';
    case Clients = 'clients';
    case Suppliers = 'suppliers';
    case Carriers = 'carriers';
    case Employees = 'employees';
    case Representatives = 'representatives';
    case Quotation = 'quotation';
    case Rental = 'rental';
    case Sale = 'sale';
    case PurchaseOrder = 'purchase_order';
    case PurchaseQuote = 'purchase_quote';
    case ServiceOrder = 'service_order';
    case SaleReturn = 'sale_return';
    case Shipment = 'shipment';
    case StockReturn = 'stock_return';
    case Inspection = 'inspection';
    case Ticket = 'ticket';

    public static function forPartnerRole(?PartnerRoleKind $role): self
    {
        if ($role === null) {
            return self::Generic;
        }

        return self::from($role->value);
    }

    public static function forFinancialTitleType(FinancialTitleType $type): self
    {
        return match ($type) {
            FinancialTitleType::Receivable => self::Receivable,
            FinancialTitleType::Payable => self::Payable,
        };
    }

    public static function forCommercialDocumentType(CommercialDocumentType $type): self
    {
        return match ($type) {
            CommercialDocumentType::Quotation => self::Quotation,
            CommercialDocumentType::Rental => self::Rental,
            CommercialDocumentType::Sale => self::Sale,
            CommercialDocumentType::PurchaseOrder => self::PurchaseOrder,
            CommercialDocumentType::PurchaseQuote => self::PurchaseQuote,
            CommercialDocumentType::ServiceOrder => self::ServiceOrder,
            CommercialDocumentType::SaleReturn => self::SaleReturn,
            default => self::Generic,
        };
    }

    public static function forEntity(
        EntityType $entity,
        ?PartnerRoleKind $role = null,
        ?FinancialTitleType $financialTitleType = null,
        ?FormRequiredScope $scope = null,
    ): self {
        if ($scope !== null) {
            return $scope;
        }

        return match ($entity) {
            EntityType::Partner => self::forPartnerRole($role),
            EntityType::Product => self::Product,
            EntityType::Asset => self::Asset,
            EntityType::FinancialTitle => self::forFinancialTitleType(
                $financialTitleType ?? FinancialTitleType::Receivable,
            ),
            EntityType::CommercialDocument => self::Quotation,
            EntityType::Shipment => self::Shipment,
            EntityType::StockReturn => self::StockReturn,
            EntityType::Inspection => self::Inspection,
            EntityType::Ticket => self::Ticket,
            default => throw new \InvalidArgumentException("Entity type [{$entity->value}] does not support form required fields."),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Generic => 'Cadastro genérico',
            self::Product => 'Produto',
            self::Asset => 'Bem seriado',
            self::Receivable => 'Conta a receber',
            self::Payable => 'Conta a pagar',
            self::Quotation => 'Orçamento',
            self::Rental => 'Locação',
            self::Sale => 'Venda',
            self::PurchaseOrder => 'Compra',
            self::PurchaseQuote => 'Cotação de compra',
            self::ServiceOrder => 'Ordem de serviço',
            self::SaleReturn => 'Devolução de venda',
            self::Shipment => 'Envio',
            self::StockReturn => 'Retorno de locação',
            self::Inspection => 'Vistoria',
            self::Ticket => 'Chamado',
            default => PartnerRoleKind::from($this->value)->labelSingular(),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function partnerOptions(): array
    {
        $options = [
            ['value' => self::Generic->value, 'label' => self::Generic->label()],
        ];

        foreach (PartnerRoleKind::cases() as $role) {
            $options[] = [
                'value' => $role->value,
                'label' => $role->labelSingular(),
            ];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function financialTitleOptions(): array
    {
        return [
            ['value' => self::Receivable->value, 'label' => self::Receivable->label()],
            ['value' => self::Payable->value, 'label' => self::Payable->label()],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function commercialDocumentOptions(): array
    {
        return [
            ['value' => self::Quotation->value, 'label' => self::Quotation->label()],
            ['value' => self::Rental->value, 'label' => self::Rental->label()],
            ['value' => self::Sale->value, 'label' => self::Sale->label()],
            ['value' => self::PurchaseOrder->value, 'label' => self::PurchaseOrder->label()],
            ['value' => self::PurchaseQuote->value, 'label' => self::PurchaseQuote->label()],
            ['value' => self::ServiceOrder->value, 'label' => self::ServiceOrder->label()],
            ['value' => self::SaleReturn->value, 'label' => self::SaleReturn->label()],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function operationalOptions(): array
    {
        return [
            ['value' => self::Shipment->value, 'label' => self::Shipment->label()],
            ['value' => self::StockReturn->value, 'label' => self::StockReturn->label()],
            ['value' => self::Inspection->value, 'label' => self::Inspection->label()],
            ['value' => self::Ticket->value, 'label' => self::Ticket->label()],
        ];
    }
}
