<?php

use App\Services\Field\FieldModuleRegistry;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    e2eCaptureCentralPdo();
    $this->seed(DatabaseSeeder::class);
});

afterEach(function () {
    e2eRestoreCentralPdo();
});

test('visitante é enviado ao login ao abrir o cockpit', function () {
    $this->get(route('cockpit.index'))->assertRedirect(route('login'));
});

test('cada tela do menu abre para o administrador', function () {
    actingAsTenantUser();

    app(FieldModuleRegistry::class)->sync([
        'activity_plans' => true,
        'territories' => true,
    ]);

    $failures = [];

    foreach (e2eMenuRoutes() as $name) {
        try {
            $response = $this->get(route($name));
        } catch (Throwable $exception) {
            $failures[] = $name.' lançou '.$exception::class.': '.$exception->getMessage();

            continue;
        }

        $hops = 0;

        while ($response->isRedirect() && $hops < 3) {
            $location = (string) $response->headers->get('Location');

            if (str_contains($location, '/login')) {
                $failures[] = $name.' redirecionou para o login';

                continue 2;
            }

            $response = $this->get($location);
            $hops++;
        }

        if ($response->status() !== 200) {
            $detail = $response->exception?->getMessage();
            $failures[] = trim($name.' respondeu HTTP '.$response->status().' '.($detail ?? ''));
        }
    }

    expect($failures)->toBe([]);
});

/**
 * Telas do menu lateral que não exigem parâmetro de rota.
 *
 * @return list<string>
 */
function e2eMenuRoutes(): array
{
    return [
        'cockpit.index',
        'partners.index',
        'partners.leads.index',
        'partners.clients.index',
        'partners.suppliers.index',
        'partners.carriers.index',
        'partners.employees.index',
        'partners.representatives.index',
        'products.index',
        'products.equipments.index',
        'settings.product-units.index',
        'settings.product-labels.index',
        'commercial.price-tables.index',
        'services.index',
        'fiscal.service-activities.index',
        'branches.index',
        'settings.warehouses.index',
        'fiscal.tax-groups.index',
        'fiscal.ncms.index',
        'fiscal.operation-natures.index',
        'fiscal.interstate-rates.index',
        'fiscal.contract-templates.index',
        'settings.chart-of-accounts.index',
        'settings.cost-centers.index',
        'settings.payment-methods.index',
        'settings.financial-accounts.index',
        'settings.contact-types.index',
        'settings.address-types.index',
        'settings.partner-origins.index',
        'settings.partner-classifications.index',
        'settings.sales-channels.index',
        'settings.pdv-registers.index',
        'settings.pdv-scales.index',
        'settings.pdv-settings.index',
        'settings.custom-fields.index',
        'settings.form-required-fields.index',
        'settings.form-field-defaults.index',
        'settings.statuses.index',
        'commercial.quotations.index',
        'commercial.rentals.index',
        'availability.index',
        'operation.sales.index',
        'operation.returns.index',
        'platform.pdv.index',
        'operation.commitments.index',
        'operation.shipments.index',
        'operation.rental-returns.index',
        'operation.inspections.index',
        'operation.service-orders.index',
        'stock.index',
        'stock.movements.index',
        'stock.transfers.index',
        'operation.purchase-quotes.index',
        'operation.purchases.index',
        'financial.titles.receivable',
        'financial.titles.payable',
        'financial.settlements.index',
        'financial.cash-flow.index',
        'financial.reports.dre',
        'financial.boletos.index',
        'platform.bank-reconciliation.index',
        'fiscal.documents.index',
        'fiscal.billing.index',
        'fiscal.contracts.index',
        'fiscal.reports.withholdings',
        'fiscal.simulator.index',
        'operation.tickets.index',
        'settings.sla-policies.index',
        'field.visits.index',
        'field.dispatch.calendar',
        'field.dispatch.timeline',
        'field.dispatch.map',
        'field.control-panel.index',
        'field.routes.history',
        'field.pendings.index',
        'field.activity-types.index',
        'field.form-templates.index',
        'field.skills.index',
        'field.teams.index',
        'field.recurrences.index',
        'field.expenses.index',
        'field.territories.index',
        'field.absences.index',
        'field.settings.public-links',
        'field.pmoc.import',
        'field.settings.modules',
        'field.settings.cellphone',
        'field.settings.satisfaction',
        'platform.report-hub.index',
        'platform.tenants.index',
        'platform.field-billing.index',
        'construtor.index',
        'platform.webhooks.index',
        'platform.activation.index',
        'settings.general.index',
        'settings.print-layouts.index',
        'settings.users.index',
        'settings.roles.index',
        'profile.edit',
    ];
}
