<?php

namespace App\Ai\Support;

use App\Enums\CommercialDocumentType;

/**
 * Telas de documentos comerciais atendidas pelo copiloto comercial: prefixo de rota → tipo do documento,
 * com a permissão de visualização e a tela/modal onde o registro abre.
 */
final class CommercialDocumentScreens
{
    /**
     * @var array<string, array{type: CommercialDocumentType, route: string, show_modal: string, permission: string}>
     */
    private const SCREENS = [
        'commercial.rentals.' => ['type' => CommercialDocumentType::Rental, 'route' => 'commercial.rentals.index', 'show_modal' => 'show-rental', 'permission' => 'commercial.rentals.view'],
        'commercial.quotations.' => ['type' => CommercialDocumentType::Quotation, 'route' => 'commercial.quotations.index', 'show_modal' => 'show-quotation', 'permission' => 'commercial.quotations.view'],
        'operation.sales.' => ['type' => CommercialDocumentType::Sale, 'route' => 'operation.sales.index', 'show_modal' => 'show-sale', 'permission' => 'commercial.sales.view'],
        'operation.service-orders.' => ['type' => CommercialDocumentType::ServiceOrder, 'route' => 'operation.service-orders.index', 'show_modal' => 'show', 'permission' => 'operation.service_orders.view'],
        'operation.purchases.' => ['type' => CommercialDocumentType::PurchaseOrder, 'route' => 'operation.purchases.index', 'show_modal' => 'show-purchase', 'permission' => 'operation.purchases.view'],
        'operation.purchase-quotes.' => ['type' => CommercialDocumentType::PurchaseQuote, 'route' => 'operation.purchase-quotes.index', 'show_modal' => 'show-quote', 'permission' => 'operation.purchase_quotes.view'],
        'operation.tickets.' => ['type' => CommercialDocumentType::Ticket, 'route' => 'operation.tickets.index', 'show_modal' => 'show', 'permission' => 'tickets.view'],
        'operation.shipments.' => ['type' => CommercialDocumentType::Shipment, 'route' => 'operation.shipments.index', 'show_modal' => 'show', 'permission' => 'operation.shipments.view'],
        'operation.rental-returns.' => ['type' => CommercialDocumentType::RentalReturn, 'route' => 'operation.rental-returns.index', 'show_modal' => 'show', 'permission' => 'operation.rental_returns.view'],
        'operation.returns.' => ['type' => CommercialDocumentType::SaleReturn, 'route' => 'operation.returns.index', 'show_modal' => 'show', 'permission' => 'operation.returns.view'],
        'operation.inspections.' => ['type' => CommercialDocumentType::Inspection, 'route' => 'operation.inspections.index', 'show_modal' => 'show', 'permission' => 'operation.inspections.view'],
        'operation.commitments.' => ['type' => CommercialDocumentType::Reservation, 'route' => 'operation.commitments.index', 'show_modal' => 'show', 'permission' => 'operation.commitments.view'],
        'fiscal.contracts.' => ['type' => CommercialDocumentType::Rental, 'route' => 'fiscal.contracts.index', 'show_modal' => 'show', 'permission' => 'fiscal.contracts.view'],
    ];

    /**
     * Tipos cuja parte principal é o fornecedor (e não o cliente).
     */
    private const SUPPLIER_TYPES = ['purchase_order', 'purchase_quote'];

    /**
     * Documentos logísticos: o cliente está no documento de origem (a locação ou venda).
     */
    private const ORIGIN_PARTY_TYPES = ['shipment', 'rental_return', 'inspection', 'reservation'];

    public static function typeForRoute(?string $route): ?CommercialDocumentType
    {
        return self::screenForRoute($route)['type'] ?? null;
    }

    /**
     * @return array{type: CommercialDocumentType, route: string, show_modal: string, permission: string}|null
     */
    public static function screenForRoute(?string $route): ?array
    {
        if (! is_string($route) || $route === '') {
            return null;
        }

        foreach (self::SCREENS as $prefix => $screen) {
            if (str_starts_with($route, $prefix)) {
                return $screen;
            }
        }

        return null;
    }

    /**
     * @return array{type: CommercialDocumentType, route: string, show_modal: string, permission: string}|null
     */
    public static function screenForType(string $type): ?array
    {
        foreach (self::SCREENS as $screen) {
            if ($screen['type']->value === $type) {
                return $screen;
            }
        }

        return null;
    }

    /**
     * Permissão de visualização do tipo; tipos sem tela própria caem na permissão genérica de documentos.
     */
    public static function viewPermission(string $type): string
    {
        return self::screenForType($type)['permission'] ?? 'commercial.documents.view';
    }

    /**
     * Papéis da parte principal do documento (cliente ou fornecedor).
     *
     * @return list<string>
     */
    public static function partyRoles(string $type): array
    {
        return in_array($type, self::SUPPLIER_TYPES, true) ? ['supplier'] : ['customer', 'client'];
    }

    public static function partyLabel(string $type): string
    {
        return in_array($type, self::SUPPLIER_TYPES, true) ? 'fornecedor' : 'cliente';
    }

    /**
     * Se a parte principal deve ser lida no documento de origem (envio, retorno, vistoria, reserva).
     */
    public static function usesOriginParty(string $type): bool
    {
        return in_array($type, self::ORIGIN_PARTY_TYPES, true);
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_values(array_map(fn (array $screen) => $screen['type']->value, self::SCREENS));
    }
}
