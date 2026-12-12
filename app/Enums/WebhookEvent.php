<?php

namespace App\Enums;

enum WebhookEvent: string
{
    case PartnerCreated = 'partner.created';
    case PartnerUpdated = 'partner.updated';
    case PartnerDeleted = 'partner.deleted';
    case ProductCreated = 'product.created';
    case ProductUpdated = 'product.updated';
    case ProductDeleted = 'product.deleted';
    case ServiceCreated = 'service.created';
    case ServiceUpdated = 'service.updated';
    case ServiceDeleted = 'service.deleted';
    case CommercialDocumentCreated = 'commercial_document.created';
    case CommercialDocumentUpdated = 'commercial_document.updated';
    case CommercialDocumentApproved = 'commercial_document.approved';
    case CommercialDocumentCancelled = 'commercial_document.cancelled';
    case CommercialDocumentDeleted = 'commercial_document.deleted';
    case FinancialTitleCreated = 'financial_title.created';
    case FinancialTitleUpdated = 'financial_title.updated';
    case FinancialTitleSettled = 'financial_title.settled';
    case FinancialTitleCancelled = 'financial_title.cancelled';
    case FinancialTitleDeleted = 'financial_title.deleted';
    case FiscalDocumentCreated = 'fiscal_document.created';
    case FiscalDocumentAuthorized = 'fiscal_document.authorized';
    case FiscalDocumentCancelled = 'fiscal_document.cancelled';
    case FiscalDocumentRejected = 'fiscal_document.rejected';
    case TicketCreated = 'ticket.created';
    case TicketUpdated = 'ticket.updated';
    case TicketResolved = 'ticket.resolved';
    case TicketCancelled = 'ticket.cancelled';
    case ShipmentCreated = 'shipment.created';
    case ShipmentUpdated = 'shipment.updated';
    case ShipmentCancelled = 'shipment.cancelled';
    case ReturnCreated = 'return.created';

    public function label(): string
    {
        return match ($this) {
            self::PartnerCreated => 'Parceiro criado',
            self::PartnerUpdated => 'Parceiro atualizado',
            self::PartnerDeleted => 'Parceiro excluído',
            self::ProductCreated => 'Produto criado',
            self::ProductUpdated => 'Produto atualizado',
            self::ProductDeleted => 'Produto excluído',
            self::ServiceCreated => 'Serviço criado',
            self::ServiceUpdated => 'Serviço atualizado',
            self::ServiceDeleted => 'Serviço excluído',
            self::CommercialDocumentCreated => 'Documento comercial criado',
            self::CommercialDocumentUpdated => 'Documento comercial atualizado',
            self::CommercialDocumentApproved => 'Documento comercial aprovado',
            self::CommercialDocumentCancelled => 'Documento comercial cancelado',
            self::CommercialDocumentDeleted => 'Documento comercial excluído',
            self::FinancialTitleCreated => 'Título financeiro criado',
            self::FinancialTitleUpdated => 'Título financeiro atualizado',
            self::FinancialTitleSettled => 'Título financeiro baixado',
            self::FinancialTitleCancelled => 'Título financeiro cancelado',
            self::FinancialTitleDeleted => 'Título financeiro excluído',
            self::FiscalDocumentCreated => 'Documento fiscal criado',
            self::FiscalDocumentAuthorized => 'Documento fiscal autorizado',
            self::FiscalDocumentCancelled => 'Documento fiscal cancelado',
            self::FiscalDocumentRejected => 'Documento fiscal rejeitado',
            self::TicketCreated => 'Chamado criado',
            self::TicketUpdated => 'Chamado atualizado',
            self::TicketResolved => 'Chamado resolvido',
            self::TicketCancelled => 'Chamado cancelado',
            self::ShipmentCreated => 'Envio criado',
            self::ShipmentUpdated => 'Envio atualizado',
            self::ShipmentCancelled => 'Envio cancelado',
            self::ReturnCreated => 'Retorno criado',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::PartnerCreated, self::PartnerUpdated, self::PartnerDeleted => 'partners',
            self::ProductCreated, self::ProductUpdated, self::ProductDeleted => 'products',
            self::ServiceCreated, self::ServiceUpdated, self::ServiceDeleted => 'services',
            self::CommercialDocumentCreated, self::CommercialDocumentUpdated,
            self::CommercialDocumentApproved, self::CommercialDocumentCancelled,
            self::CommercialDocumentDeleted => 'commercial_documents',
            self::FinancialTitleCreated, self::FinancialTitleUpdated, self::FinancialTitleSettled,
            self::FinancialTitleCancelled, self::FinancialTitleDeleted => 'financial_titles',
            self::FiscalDocumentCreated, self::FiscalDocumentAuthorized, self::FiscalDocumentCancelled,
            self::FiscalDocumentRejected => 'fiscal_documents',
            self::TicketCreated, self::TicketUpdated, self::TicketResolved,
            self::TicketCancelled => 'tickets',
            self::ShipmentCreated, self::ShipmentUpdated, self::ShipmentCancelled,
            self::ReturnCreated => 'operations',
        };
    }

    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'partners' => 'Parceiros',
            'products' => 'Produtos',
            'services' => 'Serviços',
            'commercial_documents' => 'Documentos comerciais',
            'financial_titles' => 'Títulos financeiros',
            'fiscal_documents' => 'Documentos fiscais',
            'tickets' => 'Chamados',
            'operations' => 'Operação (envios e retornos)',
            default => $group,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $event) => ['value' => $event->value, 'label' => $event->label()],
            self::cases(),
        );
    }

    /**
     * @return list<array{key: string, label: string, events: list<array{value: string, label: string}>}>
     */
    public static function groupedOptions(): array
    {
        $groups = [];

        foreach (self::cases() as $event) {
            $group = $event->group();
            $groups[$group]['key'] = $group;
            $groups[$group]['label'] = self::groupLabel($group);
            $groups[$group]['events'][] = [
                'value' => $event->value,
                'label' => $event->label(),
            ];
        }

        return array_values($groups);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function tqlValues(): array
    {
        return array_map(
            fn (self $event) => ['id' => $event->value, 'name' => $event->label()],
            self::cases(),
        );
    }
}
