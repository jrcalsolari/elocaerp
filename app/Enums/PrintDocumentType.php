<?php

namespace App\Enums;

enum PrintDocumentType: string
{
    case Invoice = 'invoice';
    case Receipt = 'receipt';
    case Fiscal = 'fiscal';
    case Boleto = 'boleto';
    case Carne = 'carne';
    case Quotation = 'quotation';
    case Proposal = 'proposal';
    case Rental = 'rental';
    case Sale = 'sale';
    case PurchaseOrder = 'purchase_order';
    case ServiceOrder = 'service_order';
    case Contract = 'contract';
    case PdvReceipt = 'pdv_receipt';
    case Shipment = 'shipment';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Fatura',
            self::Receipt => 'Recibo',
            self::PdvReceipt => 'Recibo PDV (não fiscal)',
            self::Fiscal => 'Documento fiscal',
            self::Boleto => 'Boleto',
            self::Carne => 'Carnê',
            self::Quotation => 'Orçamento',
            self::Proposal => 'Proposta',
            self::Rental => 'Locação',
            self::Sale => 'Venda',
            self::PurchaseOrder => 'Pedido de compra',
            self::ServiceOrder => 'Ordem de serviço',
            self::Contract => 'Contrato',
            self::Shipment => 'Romaneio de envio',
        };
    }

    public static function fromCommercialType(CommercialDocumentType $type): ?self
    {
        return match ($type) {
            CommercialDocumentType::Quotation => self::Quotation,
            CommercialDocumentType::Proposal => self::Proposal,
            CommercialDocumentType::Rental => self::Rental,
            CommercialDocumentType::Sale => self::Sale,
            CommercialDocumentType::SaleReturn => self::Sale,
            CommercialDocumentType::PurchaseOrder => self::PurchaseOrder,
            CommercialDocumentType::ServiceOrder => self::ServiceOrder,
            default => null,
        };
    }

    /**
     * @return list<self>
     */
    public static function seedable(): array
    {
        return [
            self::Invoice,
            self::Receipt,
            self::Fiscal,
            self::Boleto,
            self::Carne,
            self::Quotation,
            self::Proposal,
            self::Rental,
            self::Sale,
            self::PurchaseOrder,
            self::ServiceOrder,
            self::Contract,
            self::PdvReceipt,
            self::Shipment,
        ];
    }
}
