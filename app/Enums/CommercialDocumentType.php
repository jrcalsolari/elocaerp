<?php

namespace App\Enums;

enum CommercialDocumentType: string
{
    case Negotiation = 'negotiation';
    case Proposal = 'proposal';
    case Rental = 'rental';
    case Quotation = 'quotation';
    case PurchaseOrder = 'purchase_order';
    case Sale = 'sale';
    case ServiceOrder = 'service_order';
    case PurchaseQuote = 'purchase_quote';
    case Ticket = 'ticket';
    case SaleReturn = 'sale_return';
    case Reservation = 'reservation';
    case Shipment = 'shipment';
    case RentalReturn = 'rental_return';
    case Inspection = 'inspection';

    public function label(): string
    {
        return match ($this) {
            self::Negotiation => 'Negociação',
            self::Proposal => 'Proposta',
            self::Rental => 'Locação',
            self::Quotation => 'Orçamento',
            self::PurchaseOrder => 'Pedido de compra',
            self::Sale => 'Venda',
            self::ServiceOrder => 'Ordem de serviço',
            self::PurchaseQuote => 'Cotação de compra',
            self::Ticket => 'Chamado',
            self::SaleReturn => 'Devolução de venda',
            self::Reservation => 'Reserva',
            self::Shipment => 'Envio',
            self::RentalReturn => 'Retorno de locação',
            self::Inspection => 'Vistoria',
        };
    }

    /**
     * Gênero gramatical do rótulo, para concordar artigo e particípio ("Locação LOC-1 gerada", "Orçamento ORC-1 gerado").
     */
    public function hasFeminineLabel(): bool
    {
        return in_array($this, [
            self::Negotiation,
            self::Proposal,
            self::Rental,
            self::Sale,
            self::ServiceOrder,
            self::PurchaseQuote,
            self::SaleReturn,
            self::Reservation,
            self::Inspection,
        ], true);
    }

    public function isOperationalLogistics(): bool
    {
        return in_array($this, [
            self::Reservation,
            self::Shipment,
            self::RentalReturn,
            self::Inspection,
        ], true);
    }

    public function statusEntityType(): EntityType
    {
        return match ($this) {
            self::Quotation => EntityType::Quotation,
            self::Rental => EntityType::Rental,
            self::Sale, self::SaleReturn => EntityType::Sale,
            self::PurchaseOrder => EntityType::Purchase,
            self::PurchaseQuote => EntityType::PurchaseQuote,
            self::ServiceOrder => EntityType::ServiceOrder,
            self::Ticket => EntityType::Ticket,
            self::Shipment => EntityType::Shipment,
            self::RentalReturn => EntityType::StockReturn,
            self::Inspection => EntityType::Inspection,
            self::Negotiation, self::Proposal, self::Reservation => EntityType::CommercialDocument,
        };
    }
}
