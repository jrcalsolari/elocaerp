<?php

namespace App\Enums;

enum EntityType: string
{
    case Partner = 'partner';
    case Product = 'product';
    case Asset = 'asset';
    case CommercialDocument = 'commercial_document';
    case Quotation = 'quotation';
    case Rental = 'rental';
    case Sale = 'sale';
    case Purchase = 'purchase';
    case PurchaseQuote = 'purchase_quote';
    case ServiceOrder = 'service_order';
    case Contract = 'contract';
    case Ticket = 'ticket';
    case FinancialTitle = 'financial_title';
    case BillingCycle = 'billing_cycle';
    case Shipment = 'shipment';
    case StockReturn = 'stock_return';
    case Inspection = 'inspection';
    case FiscalDocument = 'fiscal_document';
    case FieldVisit = 'field_visit';
    case FieldPending = 'field_pending';
    case FieldExpense = 'field_expense';
    case BankSlip = 'bank_slip';
    case InboundWebhook = 'inbound_webhook';
    case InboundWebhookDelivery = 'inbound_webhook_delivery';

    public function label(): string
    {
        return match ($this) {
            self::Partner => 'Parceiro',
            self::Product => 'Produto',
            self::Asset => 'Bem',
            self::CommercialDocument => 'Documento comercial',
            self::Quotation => 'Orçamento',
            self::Rental => 'Locação',
            self::Sale => 'Venda',
            self::Purchase => 'Compra',
            self::PurchaseQuote => 'Cotação de compra',
            self::ServiceOrder => 'Ordem de serviço',
            self::Contract => 'Contrato',
            self::Ticket => 'Chamado',
            self::FinancialTitle => 'Título financeiro',
            self::BillingCycle => 'Ciclo de faturamento',
            self::Shipment => 'Envio',
            self::StockReturn => 'Retorno',
            self::Inspection => 'Vistoria',
            self::FiscalDocument => 'Documento fiscal',
            self::FieldVisit => 'Visita de campo',
            self::FieldPending => 'Pendência de campo',
            self::FieldExpense => 'Despesa de campo',
            self::BankSlip => 'Boleto',
            self::InboundWebhook => 'Webhook de entrada',
            self::InboundWebhookDelivery => 'Evento de webhook recebido',
        };
    }
}
