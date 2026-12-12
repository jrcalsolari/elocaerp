<?php

use App\Support\Onboarding\CompanyModuleCatalog;

it('libera tudo para empresas sem restrição de módulos', function () {
    expect(CompanyModuleCatalog::isRouteAllowed('settings.sla-policies.index', null))->toBeTrue()
        ->and(CompanyModuleCatalog::isRouteAllowed('products.equipments.index', null))->toBeTrue();
});

it('aplica regras específicas antes do prefixo genérico de configurações', function (string $routeName, array $enabled, bool $allowed) {
    expect(CompanyModuleCatalog::isRouteAllowed($routeName, $enabled))->toBe($allowed);
})->with([
    'SLA exige chamados' => ['settings.sla-policies.index', ['sales'], false],
    'SLA com chamados' => ['settings.sla-policies.index', ['tickets'], true],
    'PDV exige vendas' => ['settings.pdv-registers.index', ['rentals'], false],
    'equipamentos exigem locação ou serviço' => ['products.equipments.index', ['sales'], false],
    'equipamentos com locação' => ['products.equipments.index', ['rentals'], true],
    'plano de contas exige financeiro' => ['settings.chart-of-accounts.index', ['sales'], false],
    'contratos são de locação, não de nota' => ['fiscal.contracts.index', ['nfe'], false],
    'faturamento de locação com locação' => ['fiscal.billing.index', ['rentals'], true],
    'NF-e continua exigindo módulo fiscal' => ['fiscal.documents.index', ['nfse'], true],
    'formas de pagamento são sempre visíveis' => ['settings.payment-methods.index', ['tickets'], true],
    'parceiros são sempre visíveis' => ['partners.index', ['tickets'], true],
    'chamado aberto por link direto' => ['operation.tickets.show', ['sales'], true],
]);

it('considera estoque habilitado por vendas, locação ou compras', function () {
    expect(CompanyModuleCatalog::isRouteAllowed('settings.warehouses.index', ['sales']))->toBeTrue()
        ->and(CompanyModuleCatalog::isRouteAllowed('settings.warehouses.index', ['tickets']))->toBeFalse();
});
