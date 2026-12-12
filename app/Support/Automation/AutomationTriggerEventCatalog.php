<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Enums\CommercialDocumentType;
use App\Models\InboundWebhook;
use App\Support\Onboarding\CompanyModuleCatalog as M;
use App\Support\Onboarding\CompanyModules;
use Illuminate\Support\Facades\Schema;

final class AutomationTriggerEventCatalog
{
    /** @var list<string> */
    private const ENTITY_ACTIONS = ['created', 'updated', 'deleted'];

    /**
     * Escopo de evento → módulos da empresa (basta um). Escopo ausente = sempre oferecido.
     *
     * @var array<string, list<string>>
     */
    private const SCOPE_MODULES = [
        'sale' => [M::MODULE_SALES],
        'sale_return' => [M::MODULE_SALES],
        'pdv_register' => [M::MODULE_SALES],
        'pdv_cash_session' => [M::MODULE_SALES],
        'rental' => [M::MODULE_RENTALS],
        'shipment' => [M::MODULE_RENTALS],
        'return_entry' => [M::MODULE_RENTALS],
        'inspection' => [M::MODULE_RENTALS],
        'operational_commitment' => [M::MODULE_RENTALS],
        'billing_cycle' => [M::MODULE_RENTALS],
        'contract_template' => [M::MODULE_RENTALS],
        'asset' => [M::MODULE_RENTALS, M::MODULE_SERVICE_ORDERS, M::MODULE_FIELD],
        'maintenance' => [M::MODULE_RENTALS, M::MODULE_SERVICE_ORDERS],
        'price_table' => [M::MODULE_SALES, M::MODULE_RENTALS],
        'ticket' => [M::MODULE_TICKETS],
        'service_order' => [M::MODULE_SERVICE_ORDERS],
        'purchase_order' => [M::MODULE_PURCHASES],
        'purchase_quote' => [M::MODULE_PURCHASES],
        'warehouse' => [M::MODULE_STOCK],
        'stock_movement' => [M::MODULE_STOCK],
        'stock_balance' => [M::MODULE_STOCK],
        'financial_title' => [M::MODULE_FINANCIAL],
        'financial_account' => [M::MODULE_FINANCIAL],
        'chart_of_account' => [M::MODULE_FINANCIAL],
        'cash_flow_entry' => [M::MODULE_FINANCIAL],
        'financial_settlement' => [M::MODULE_FINANCIAL],
        'fiscal_document' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'tax_group' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'ncm' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'field_visit' => [M::MODULE_FIELD],
        'field_pending' => [M::MODULE_FIELD],
        'field_expense' => [M::MODULE_FIELD],
    ];

    /**
     * @return list<array{title: string, events: list<array{value: string, label: string}>}>
     */
    public static function groups(): array
    {
        $grouped = [];

        foreach (AutomationFilterScopeRegistry::options() as $option) {
            $title = $option['group'];
            $scope = $option['id'];
            $entityLabel = $option['label'];

            if (! isset($grouped[$title])) {
                $grouped[$title] = [];
            }

            foreach (self::ENTITY_ACTIONS as $action) {
                $grouped[$title][] = [
                    'value' => "{$scope}.{$action}",
                    'label' => self::actionLabel($entityLabel, $action),
                ];
            }
        }

        $groups = [];
        foreach ($grouped as $title => $events) {
            $groups[] = ['title' => $title, 'events' => $events];
        }

        usort($groups, static fn (array $a, array $b): int => $a['title'] <=> $b['title']);

        $groups[] = [
            'title' => 'Webhooks de entrada',
            'events' => self::inboundWebhookEvents(),
        ];

        $groups[] = [
            'title' => 'Negócio (compatível)',
            'events' => self::legacyAndDomainEvents(),
        ];

        return $groups;
    }

    /**
     * Eventos de webhooks de entrada: qualquer webhook ou um específico, processado ou com falha.
     *
     * @return list<array{value: string, label: string}>
     */
    private static function inboundWebhookEvents(): array
    {
        $events = [
            ['value' => 'inbound_webhook.processed', 'label' => 'Qualquer webhook de entrada — processado'],
            ['value' => 'inbound_webhook.failed', 'label' => 'Qualquer webhook de entrada — falhou'],
        ];

        if (! tenancy()->initialized || ! Schema::hasTable('inbound_webhooks')) {
            return $events;
        }

        foreach (InboundWebhook::query()->orderBy('name')->get(['id', 'name']) as $webhook) {
            $events[] = ['value' => "inbound_webhook.{$webhook->id}.processed", 'label' => "{$webhook->name} — processado"];
            $events[] = ['value' => "inbound_webhook.{$webhook->id}.failed", 'label' => "{$webhook->name} — falhou"];
        }

        return $events;
    }

    /**
     * Grupos oferecidos no editor de gatilhos: só eventos dos módulos contratados pela empresa.
     * {@see groups()} continua completo para validar e rotular fluxos já existentes.
     *
     * @return list<array{title: string, events: list<array{value: string, label: string}>}>
     */
    public static function groupsForCompany(): array
    {
        $groups = [];

        foreach (self::groups() as $group) {
            $events = array_values(array_filter(
                $group['events'],
                static fn (array $event): bool => self::isEventAvailableForCompany($event['value']),
            ));

            if ($events !== []) {
                $groups[] = ['title' => $group['title'], 'events' => $events];
            }
        }

        return $groups;
    }

    public static function isEventAvailableForCompany(string $eventKey): bool
    {
        $scope = self::scopeFromEvent($eventKey);

        if ($scope !== null && ! isset(self::SCOPE_MODULES[$scope])) {
            $scope = self::legacyScopeFromEvent($eventKey);
        }

        if ($scope === null || ! isset(self::SCOPE_MODULES[$scope])) {
            return true;
        }

        return CompanyModules::has(self::SCOPE_MODULES[$scope]);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::groups() as $group) {
            foreach ($group['events'] as $event) {
                $labels[$event['value']] = $event['label'];
            }
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    public static function validKeys(): array
    {
        return array_keys(self::labels());
    }

    public static function scopeFromEvent(string $eventKey): ?string
    {
        if (! str_contains($eventKey, '.')) {
            return null;
        }

        $action = substr($eventKey, strrpos($eventKey, '.') + 1);
        if (! in_array($action, self::ENTITY_ACTIONS, true)) {
            return self::legacyScopeFromEvent($eventKey);
        }

        return substr($eventKey, 0, strrpos($eventKey, '.'));
    }

    public static function isCommercialDocumentPeriodicEvent(string $eventKey): bool
    {
        $scope = self::scopeFromEvent($eventKey);
        if ($scope === null) {
            return str_starts_with($eventKey, 'commercial.') || str_starts_with($eventKey, 'ticket.');
        }

        return in_array($scope, self::commercialDocumentScopes(), true);
    }

    /**
     * @return list<string>
     */
    public static function commercialDocumentScopes(): array
    {
        return [
            'commercial_document',
            'sale',
            'rental',
            'ticket',
            'service_order',
            'purchase_order',
            'purchase_quote',
            'sale_return',
        ];
    }

    public static function commercialDocumentTypeForScope(string $scope): ?CommercialDocumentType
    {
        return match ($scope) {
            'sale' => CommercialDocumentType::Sale,
            'rental' => CommercialDocumentType::Rental,
            'ticket' => CommercialDocumentType::Ticket,
            'service_order' => CommercialDocumentType::ServiceOrder,
            'purchase_order' => CommercialDocumentType::PurchaseOrder,
            'purchase_quote' => CommercialDocumentType::PurchaseQuote,
            'sale_return' => CommercialDocumentType::SaleReturn,
            default => null,
        };
    }

    /**
     * @return array<string, string> model class => scope (primeiro escopo do modelo)
     */
    public static function modelToScopeMap(): array
    {
        return AutomationFilterScopeRegistry::modelToScopeMap();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function legacyAndDomainEvents(): array
    {
        return [
            ['value' => 'commercial.sale.created', 'label' => 'Venda criada (legado)'],
            ['value' => 'commercial.sale.updated', 'label' => 'Venda alterada (legado)'],
            ['value' => 'commercial.sale.approved', 'label' => 'Venda aprovada'],
            ['value' => 'commercial.rental.created', 'label' => 'Locação criada (legado)'],
            ['value' => 'commercial.rental.updated', 'label' => 'Locação alterada (legado)'],
            ['value' => 'commercial.rental.approved', 'label' => 'Locação aprovada'],
            ['value' => 'ticket.created', 'label' => 'Chamado criado (legado)'],
            ['value' => 'operation.rental_return.created', 'label' => 'Retorno de locação registrado'],
            ['value' => 'fiscal.document.rejected', 'label' => 'Nota fiscal rejeitada'],
        ];
    }

    private static function actionLabel(string $entityLabel, string $action): string
    {
        return match ($action) {
            'created' => "{$entityLabel} — criado",
            'updated' => "{$entityLabel} — alterado",
            'deleted' => "{$entityLabel} — excluído",
            default => "{$entityLabel} — {$action}",
        };
    }

    private static function legacyScopeFromEvent(string $eventKey): ?string
    {
        return match (true) {
            str_starts_with($eventKey, 'inbound_webhook.') => null,
            str_contains($eventKey, 'fiscal') => 'fiscal_document',
            str_contains($eventKey, 'sale') => 'sale',
            str_contains($eventKey, 'rental') => 'rental',
            str_contains($eventKey, 'ticket') => 'ticket',
            default => null,
        };
    }
}
