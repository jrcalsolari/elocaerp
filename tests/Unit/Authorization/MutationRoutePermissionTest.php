<?php

use App\Authorization\RoutePermissionHeuristics;
use App\Authorization\RoutePermissionResolver;

it('exige estornar para reverter baixa e faturar para mutações de ciclo', function () {
    expect(RoutePermissionHeuristics::resolve('financial.settlements.reverse'))->toBe('financial.settlements.delete')
        ->and(RoutePermissionHeuristics::resolve('financial.settlements.bulk-reverse'))->toBe('financial.settlements.delete')
        ->and(RoutePermissionHeuristics::resolve('fiscal.billing.generate'))->toBe('fiscal.billing.invoice')
        ->and(RoutePermissionHeuristics::resolve('fiscal.billing.bulk-generate'))->toBe('fiscal.billing.invoice')
        ->and(RoutePermissionHeuristics::resolve('fiscal.billing.process-recurring'))->toBe('fiscal.billing.invoice')
        ->and(RoutePermissionHeuristics::resolve('fiscal.billing.reverse'))->toBe('fiscal.billing.invoice')
        ->and(RoutePermissionResolver::permissionFor('financial.settlements.reverse'))->toBe('financial.settlements.delete')
        ->and(RoutePermissionResolver::permissionFor('fiscal.billing.generate'))->toBe('fiscal.billing.invoice')
        ->and(RoutePermissionResolver::permissionFor('fiscal.billing.reverse'))->toBe('fiscal.billing.invoice');
});

it('mapeia rotas Field Service para permissões granulares', function () {
    expect(RoutePermissionResolver::permissionFor('field.form-templates.index'))->toBe('field.form_templates.view')
        ->and(RoutePermissionResolver::permissionFor('field.teams.store'))->toBe('field.teams.create')
        ->and(RoutePermissionResolver::permissionFor('field.settings.modules.update'))->toBe('field.settings.manage')
        ->and(RoutePermissionResolver::permissionFor('field.partner-addresses.geocode'))->toBe('partners.update')
        ->and(RoutePermissionResolver::permissionFor('field.absences.index'))->toBe('field.technicians.view')
        ->and(RoutePermissionResolver::permissionFor('field.visits.transition'))->toBe('field.visits.transition');
});

it('deixa comentário e anexo passarem para a policy', function () {
    expect(RoutePermissionHeuristics::isAllowlisted('comments.destroy'))->toBeTrue()
        ->and(RoutePermissionHeuristics::isAllowlisted('attachments.download'))->toBeTrue()
        ->and(RoutePermissionHeuristics::isAllowlisted('attachments.update'))->toBeTrue()
        ->and(RoutePermissionHeuristics::isAllowlisted('attachments.destroy'))->toBeTrue()
        ->and(RoutePermissionHeuristics::isAllowlisted('financial.titles.cancel'))->toBeFalse();
});
