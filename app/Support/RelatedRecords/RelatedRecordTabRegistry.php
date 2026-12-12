<?php

namespace App\Support\RelatedRecords;

use App\Enums\CommercialDocumentType;
use App\Enums\PartnerRoleKind;
use App\Support\Onboarding\CompanyModuleCatalog as Modules;
use App\Support\Onboarding\CompanyModules;

final class RelatedRecordTabRegistry
{
    /**
     * Aba relacionada (por id) → módulos da empresa que a justificam (basta um). Ausente = sempre visível.
     * Ex.: empresa que não loca não vê Locações/Envios/Vistorias; sem chamados não vê Chamados.
     *
     * @var array<string, list<string>>
     */
    private const TAB_MODULES = [
        'orcamentos' => [Modules::MODULE_SALES, Modules::MODULE_RENTALS],
        'negociacoes' => [Modules::MODULE_SALES, Modules::MODULE_RENTALS],
        'propostas' => [Modules::MODULE_SALES, Modules::MODULE_RENTALS],
        'precos' => [Modules::MODULE_SALES, Modules::MODULE_RENTALS],
        'locacoes' => [Modules::MODULE_RENTALS],
        'locacoes_vendedor' => [Modules::MODULE_RENTALS],
        'vendas' => [Modules::MODULE_SALES],
        'vendas_vendedor' => [Modules::MODULE_SALES],
        'chamados' => [Modules::MODULE_TICKETS],
        'os' => [Modules::MODULE_SERVICE_ORDERS],
        'titulos' => [Modules::MODULE_FINANCIAL],
        'notas' => [Modules::MODULE_NFE, Modules::MODULE_NFCE, Modules::MODULE_NFSE],
        'faturamento' => [Modules::MODULE_RENTALS],
        'envios' => [Modules::MODULE_RENTALS],
        'retornos' => [Modules::MODULE_RENTALS],
        'vistorias' => [Modules::MODULE_RENTALS],
        'compromissos' => [Modules::MODULE_RENTALS],
        'avarias' => [Modules::MODULE_RENTALS],
        'substituicoes' => [Modules::MODULE_RENTALS],
        'manutencoes' => [Modules::MODULE_RENTALS, Modules::MODULE_SERVICE_ORDERS],
        'compras' => [Modules::MODULE_PURCHASES],
        'cotacoes' => [Modules::MODULE_PURCHASES],
        'bens' => [Modules::MODULE_RENTALS, Modules::MODULE_SERVICE_ORDERS, Modules::MODULE_FIELD],
        'posicao' => [Modules::MODULE_STOCK],
        'movimentacoes' => [Modules::MODULE_STOCK],
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private const PARTNER_ROLE_TABS = [
        'clients' => [
            ['id' => 'orcamentos', 'label' => 'Orçamentos', 'icon' => 'file-lines', 'profile' => 'commercial_document', 'document_type' => 'quotation', 'party_roles' => ['customer', 'client']],
            ['id' => 'negociacoes', 'label' => 'Negociações', 'icon' => 'comments', 'profile' => 'commercial_document', 'document_type' => 'negotiation', 'party_roles' => ['customer', 'client']],
            ['id' => 'propostas', 'label' => 'Propostas', 'icon' => 'file-contract', 'profile' => 'commercial_document', 'document_type' => 'proposal', 'party_roles' => ['customer', 'client']],
            ['id' => 'locacoes', 'label' => 'Locações', 'icon' => 'key', 'profile' => 'commercial_document', 'document_type' => 'rental', 'party_roles' => ['customer', 'client'], 'show' => 'rental'],
            ['id' => 'vendas', 'label' => 'Vendas', 'icon' => 'cart-shopping', 'profile' => 'commercial_document', 'document_type' => 'sale', 'party_roles' => ['customer', 'client'], 'show' => 'sale'],
            ['id' => 'chamados', 'label' => 'Chamados', 'icon' => 'headset', 'profile' => 'commercial_document', 'document_type' => 'ticket', 'party_roles' => ['customer', 'client'], 'show' => 'ticket'],
            ['id' => 'os', 'label' => 'Ordens de serviço', 'icon' => 'screwdriver-wrench', 'profile' => 'commercial_document', 'document_type' => 'service_order', 'party_roles' => ['customer', 'client'], 'show' => 'service_order'],
            ['id' => 'titulos', 'label' => 'Títulos', 'icon' => 'money-bill-wave', 'profile' => 'financial_title', 'show' => 'financial_title'],
            ['id' => 'notas', 'label' => 'NFs', 'icon' => 'file-invoice', 'profile' => 'fiscal_document', 'show' => 'fiscal_document'],
            ['id' => 'faturamento', 'label' => 'Faturamento', 'icon' => 'calendar-days', 'profile' => 'billing_cycle', 'show' => 'billing_cycle'],
            ['id' => 'envios', 'label' => 'Envios', 'icon' => 'truck-fast', 'profile' => 'shipment', 'scope' => 'partner_customer', 'show' => 'shipment'],
            ['id' => 'retornos', 'label' => 'Retornos', 'icon' => 'rotate-left', 'profile' => 'return', 'scope' => 'partner_customer', 'show' => 'return'],
            ['id' => 'vistorias', 'label' => 'Vistorias', 'icon' => 'clipboard-check', 'profile' => 'inspection', 'scope' => 'partner_customer', 'show' => 'inspection'],
            ['id' => 'manutencoes', 'label' => 'Manutenções', 'icon' => 'wrench', 'profile' => 'maintenance', 'scope' => 'partner_customer', 'show' => 'maintenance'],
        ],
        'suppliers' => [
            ['id' => 'compras', 'label' => 'Compras', 'icon' => 'cart-flatbed', 'profile' => 'commercial_document', 'document_type' => 'purchase_order', 'party_roles' => ['supplier'], 'show' => 'purchase'],
            ['id' => 'cotacoes', 'label' => 'Cotações', 'icon' => 'file-circle-question', 'profile' => 'commercial_document', 'document_type' => 'purchase_quote', 'party_roles' => ['supplier'], 'show' => 'purchase_quote'],
            ['id' => 'titulos', 'label' => 'Títulos', 'icon' => 'money-bill-wave', 'profile' => 'financial_title', 'show' => 'financial_title'],
            ['id' => 'notas', 'label' => 'NFs', 'icon' => 'file-invoice', 'profile' => 'fiscal_document', 'show' => 'fiscal_document'],
            ['id' => 'produtos', 'label' => 'Produtos fornecidos', 'icon' => 'boxes-stacked', 'profile' => 'product_supplier', 'show' => 'product'],
            ['id' => 'bens', 'label' => 'Bens', 'icon' => 'barcode', 'profile' => 'asset_supplier', 'show' => 'asset'],
        ],
        'carriers' => [
            ['id' => 'envios', 'label' => 'Envios', 'icon' => 'truck-fast', 'profile' => 'shipment', 'scope' => 'carrier', 'show' => 'shipment'],
            ['id' => 'retornos', 'label' => 'Retornos', 'icon' => 'rotate-left', 'profile' => 'return', 'scope' => 'carrier', 'show' => 'return'],
            ['id' => 'notas', 'label' => 'NFs', 'icon' => 'file-invoice', 'profile' => 'fiscal_document', 'scope' => 'carrier_fiscal', 'show' => 'fiscal_document'],
        ],
        'representatives' => [
            ['id' => 'vendas_vendedor', 'label' => 'Vendas como vendedor', 'icon' => 'handshake', 'profile' => 'commercial_document', 'document_type' => 'sale', 'party_roles' => ['salesperson'], 'show' => 'sale'],
            ['id' => 'locacoes_vendedor', 'label' => 'Locações como vendedor', 'icon' => 'key', 'profile' => 'commercial_document', 'document_type' => 'rental', 'party_roles' => ['salesperson'], 'show' => 'rental'],
        ],
    ];

    /** @var list<array<string, mixed>> */
    private const PRODUCT_TABS = [
        ['id' => 'posicao', 'label' => 'Posição', 'icon' => 'warehouse', 'profile' => 'stock_balance', 'requires_stock' => true],
        ['id' => 'movimentacoes', 'label' => 'Movimentações', 'icon' => 'arrows-rotate', 'profile' => 'stock_movement', 'requires_stock' => true],
        ['id' => 'locacoes', 'label' => 'Locações', 'icon' => 'key', 'profile' => 'commercial_document', 'document_type' => 'rental', 'scope' => 'product_items', 'show' => 'rental'],
        ['id' => 'vendas', 'label' => 'Vendas', 'icon' => 'cart-shopping', 'profile' => 'commercial_document', 'document_type' => 'sale', 'scope' => 'product_items', 'show' => 'sale'],
        ['id' => 'orcamentos', 'label' => 'Orçamentos', 'icon' => 'file-lines', 'profile' => 'commercial_document', 'document_type' => 'quotation', 'scope' => 'product_items', 'show' => 'quotation'],
        ['id' => 'compras', 'label' => 'Compras', 'icon' => 'cart-flatbed', 'profile' => 'commercial_document', 'document_type' => 'purchase_order', 'scope' => 'product_items', 'show' => 'purchase'],
        ['id' => 'cotacoes', 'label' => 'Cotações', 'icon' => 'file-circle-question', 'profile' => 'commercial_document', 'document_type' => 'purchase_quote', 'scope' => 'product_items', 'show' => 'purchase_quote'],
        ['id' => 'notas', 'label' => 'NFs', 'icon' => 'file-invoice', 'profile' => 'fiscal_document', 'scope' => 'product_items', 'show' => 'fiscal_document'],
        ['id' => 'chamados', 'label' => 'Chamados', 'icon' => 'headset', 'profile' => 'commercial_document', 'document_type' => 'ticket', 'scope' => 'product_ticket', 'show' => 'ticket'],
        ['id' => 'os', 'label' => 'Ordens de serviço', 'icon' => 'screwdriver-wrench', 'profile' => 'commercial_document', 'document_type' => 'service_order', 'scope' => 'product_items', 'show' => 'service_order'],
        ['id' => 'envios', 'label' => 'Envios e retornos', 'icon' => 'truck-fast', 'profile' => 'movement_item', 'scope' => 'product', 'show' => 'shipment'],
        ['id' => 'compromissos', 'label' => 'Compromissos', 'icon' => 'calendar-check', 'profile' => 'operational_commitment', 'scope' => 'product'],
        ['id' => 'faturamento', 'label' => 'Faturamento', 'icon' => 'calendar-days', 'profile' => 'billing_cycle', 'scope' => 'product', 'show' => 'billing_cycle'],
        ['id' => 'precos', 'label' => 'Tabelas de preço', 'icon' => 'tags', 'profile' => 'price_table_item', 'show' => 'price_table'],
        ['id' => 'kits', 'label' => 'Usado em kits', 'icon' => 'cubes', 'profile' => 'product_bom', 'show' => 'product'],
        ['id' => 'manutencoes', 'label' => 'Manutenções', 'icon' => 'wrench', 'profile' => 'maintenance', 'scope' => 'product_assets', 'requires_serialized' => true, 'show' => 'maintenance'],
        ['id' => 'vistorias', 'label' => 'Vistorias', 'icon' => 'clipboard-check', 'profile' => 'inspection', 'scope' => 'product_assets', 'requires_serialized' => true, 'show' => 'inspection'],
        ['id' => 'avarias', 'label' => 'Avarias', 'icon' => 'triangle-exclamation', 'profile' => 'damage', 'scope' => 'product_assets', 'requires_serialized' => true],
        ['id' => 'substituicoes', 'label' => 'Substituições', 'icon' => 'right-left', 'profile' => 'substitution', 'scope' => 'product_assets', 'requires_serialized' => true],
    ];

    /** @var list<array<string, mixed>> */
    private const ASSET_TABS = [
        ['id' => 'movimentacoes', 'label' => 'Movimentações', 'icon' => 'arrows-rotate', 'profile' => 'stock_movement', 'scope' => 'asset'],
        ['id' => 'locacoes', 'label' => 'Locações', 'icon' => 'key', 'profile' => 'operational_commitment', 'scope' => 'asset_rental', 'show' => 'rental'],
        ['id' => 'envios', 'label' => 'Envios', 'icon' => 'truck-fast', 'profile' => 'movement_item', 'scope' => 'asset_shipment', 'show' => 'shipment'],
        ['id' => 'retornos', 'label' => 'Retornos', 'icon' => 'rotate-left', 'profile' => 'movement_item', 'scope' => 'asset_return', 'show' => 'return'],
        ['id' => 'vistorias', 'label' => 'Vistorias', 'icon' => 'clipboard-check', 'profile' => 'inspection', 'scope' => 'asset', 'show' => 'inspection'],
        ['id' => 'chamados', 'label' => 'Chamados', 'icon' => 'headset', 'profile' => 'commercial_document', 'document_type' => 'ticket', 'scope' => 'asset_document', 'show' => 'ticket'],
        ['id' => 'os', 'label' => 'Ordens de serviço', 'icon' => 'screwdriver-wrench', 'profile' => 'commercial_document', 'document_type' => 'service_order', 'scope' => 'asset_document', 'show' => 'service_order'],
        ['id' => 'manutencoes', 'label' => 'Manutenções', 'icon' => 'wrench', 'profile' => 'maintenance', 'scope' => 'asset', 'show' => 'maintenance'],
        ['id' => 'avarias', 'label' => 'Avarias', 'icon' => 'triangle-exclamation', 'profile' => 'damage', 'scope' => 'asset'],
        ['id' => 'substituicoes', 'label' => 'Substituições', 'icon' => 'right-left', 'profile' => 'substitution', 'scope' => 'asset_substitution'],
        ['id' => 'vendas', 'label' => 'Vendas', 'icon' => 'cart-shopping', 'profile' => 'stock_movement', 'scope' => 'asset_sale', 'show' => 'sale'],
    ];

    /**
     * @return list<string>
     */
    public static function tabIdsForPartnerRole(PartnerRoleKind $role): array
    {
        return array_column(self::enabledTabs(self::PARTNER_ROLE_TABS[$role->value] ?? []), 'id');
    }

    /**
     * @return list<array{id: string, label: string, icon: string}>
     */
    public static function frontendTabsForPartnerRole(PartnerRoleKind $role): array
    {
        return array_map(
            fn (array $tab) => ['id' => $tab['id'], 'label' => $tab['label'], 'icon' => $tab['icon']],
            self::enabledTabs(self::PARTNER_ROLE_TABS[$role->value] ?? []),
        );
    }

    /**
     * @return list<array{id: string, label: string, icon: string}>
     */
    public static function frontendTabsForProduct(): array
    {
        return array_map(
            fn (array $tab) => ['id' => $tab['id'], 'label' => $tab['label'], 'icon' => $tab['icon']],
            self::enabledTabs(self::PRODUCT_TABS),
        );
    }

    /**
     * @return list<array{id: string, label: string, icon: string}>
     */
    public static function frontendTabsForAsset(): array
    {
        return array_map(
            fn (array $tab) => ['id' => $tab['id'], 'label' => $tab['label'], 'icon' => $tab['icon']],
            self::enabledTabs(self::ASSET_TABS),
        );
    }

    public static function isRelatedTab(string $context, string $tabId): bool
    {
        $tab = self::find($context, $tabId);

        return $tab !== null && self::isTabEnabled($tab);
    }

    /**
     * @param  array<string, mixed>  $tab
     */
    public static function isTabEnabled(array $tab): bool
    {
        return CompanyModules::has(self::TAB_MODULES[$tab['id']] ?? []);
    }

    /**
     * @param  list<array<string, mixed>>  $tabs
     * @return list<array<string, mixed>>
     */
    private static function enabledTabs(array $tabs): array
    {
        return array_values(array_filter($tabs, fn (array $tab) => self::isTabEnabled($tab)));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $context, string $tabId): ?array
    {
        foreach (self::definitionsForContext($context) as $tab) {
            if ($tab['id'] === $tabId) {
                return $tab;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function definitionsForContext(string $context): array
    {
        return match ($context) {
            'product' => self::PRODUCT_TABS,
            'asset' => self::ASSET_TABS,
            default => self::PARTNER_ROLE_TABS[$context] ?? [],
        };
    }

    public static function partnerContext(PartnerRoleKind $role): string
    {
        return $role->value;
    }

    public static function documentTypeValue(?string $type): ?CommercialDocumentType
    {
        if ($type === null) {
            return null;
        }

        return CommercialDocumentType::tryFrom($type);
    }
}
