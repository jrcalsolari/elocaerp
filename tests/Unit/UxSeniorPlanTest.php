<?php

use Illuminate\Support\Facades\File;

test('plano de contas usa chartOfAccountTypeLabels sem accountTypes indefinido', function () {
    $source = file_get_contents(resource_path('js/Pages/Settings/ChartOfAccounts/Index.jsx'));

    expect($source)->toContain('labels: chartOfAccountTypeLabels')
        ->and($source)->not->toContain('accountTypes');
});

test('chips de titulos financeiros respeitam direction receivable vs payable', function () {
    $source = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleSummaryCards.jsx'));

    expect($source)->toContain("payable: 'Pagos'")
        ->and($source)->toContain("receivable: 'Recebidos'");
});

test('contas a receber usa apenas summary cards como filtro rapido', function () {
    $index = file_get_contents(resource_path('js/Pages/Financial/Titles/Index.jsx'));

    expect($index)->toContain('FinancialTitleSummaryCards')
        ->and($index)->not->toContain('FinancialTitleFilterPresets');
});

test('faturamento usa o painel de indicadores no lugar dos chips', function () {
    $index = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));

    expect($index)->toContain('logisticsDashboardTop')
        ->and($index)->toContain('asideLayout="grid"')
        ->and($index)->not->toContain('BillingSummaryCards')
        ->and($index)->not->toContain('BillingFilterPresets');
});

test('commercial document form usa barra de contexto e ordem cronologica', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('<FormContextBar items={contextItems} />')
        ->and($form)->toContain("key: 'branch_id'")
        ->and($form)->toContain('FormDetailSection')
        ->and($form)->not->toContain('showEssentialCreate ? (');

    // Filial (contexto) → cliente → vendedor, na ordem em que o usuário decide.
    $contextBar = strpos($form, '<FormContextBar');
    $partner = strpos($form, 'htmlFor="partner_id"');
    $salesperson = strpos($form, '{showSalespersonInMain && (');
    $items = strpos($form, 'dataTourSection="itens"');
    $payment = strpos($form, "title={isQuotation ? 'Pagamento da venda' : 'Pagamento'}");

    expect($contextBar)->toBeLessThan($partner)
        ->and($partner)->toBeLessThan($salesperson)
        ->and($salesperson)->toBeLessThan($items)
        ->and($items)->toBeLessThan($payment);
});

test('financial title create form usa secoes de detalhe nomeadas', function () {
    $form = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleCreateForm.jsx'));

    expect($form)->toContain('FormDetailSection')
        ->and($form)->toContain('title="Classificação"')
        ->and($form)->toContain('defaultOpen={reqAny(')
        ->and($form)->toContain('fixedType');
});

test('service form edit passa id e create usa secoes de detalhe', function () {
    $form = file_get_contents(resource_path('js/Pages/Services/Partials/ServiceForm.jsx'));
    $edit = file_get_contents(resource_path('js/Pages/Services/Partials/ServiceEditForm.jsx'));
    $editPage = file_get_contents(resource_path('js/Pages/Services/Edit.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('tabsForShell')
        ->and($form)->toContain('FormDetailSection')
        ->and($form)->not->toContain('<ModuleTabsShell tabs={advancedTabs}');
    expect($edit)->toContain('serviceId={service?.id ?? null}');
    expect($editPage)->toContain('serviceId={service?.id ?? null}');
});

test('product form compact create filtra abas e agrupa detalhes por assunto', function () {
    $form = file_get_contents(resource_path('js/Pages/Products/Partials/ProductForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('tabsForShell')
        ->and($form)->toContain('title="Como o produto funciona"')
        ->and($form)->toContain('title="Unidades"');
});

test('parceiro usa secoes de detalhe nomeadas', function () {
    $form = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerForm.jsx'));

    expect($form)->toContain('tabsForShell')
        ->and($form)->toContain('FormDetailSection')
        ->and($form)->toContain('Endereço principal')
        ->and($form)->toContain('Adicionar endereço')
        ->and($form)->toContain('title="Documentos"')
        ->and($form)->toContain('title="Classificação"')
        ->and($form)->not->toContain("visibleTabs.filter((tab) => tab.id === 'dados')");
});

test('locacao segue filial cliente vendedor periodo', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($form)->toContain('FormContextBar')
        ->and($form)->toContain('FormDetailSection')
        ->and($form)->not->toContain('showEssentialCreate');

    $contextBar = strpos($form, '<FormContextBar');
    $partner = strpos($form, 'htmlFor="partner_id"');
    $salesperson = strpos($form, 'htmlFor="salesperson_id"');
    $start = strpos($form, 'htmlFor="start_date"');

    expect($contextBar)->toBeLessThan($partner)
        ->and($partner)->toBeLessThan($salesperson)
        ->and($salesperson)->toBeLessThan($start);

    // Situação inicial tem default: na seção de detalhe não aparece como obrigatória.
    preg_match('/title="Situação e emissão".*?<\/FormDetailSection>/s', $form, $statusBlock);

    expect($statusBlock[0] ?? '')->toContain('initial_status')
        ->and($statusBlock[0] ?? '')->not->toContain('required');
});

test('tabela de preco create expoe Tipo obrigatorio fora da secao de detalhe', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/PriceTables/Partials/PriceTableForm.jsx'));

    expect($form)->toContain('FormDetailSection')
        ->and($form)->toContain('label="Tipo" required');

    preg_match('/<FormDetailSection.*?<\/FormDetailSection>/s', $form, $detailBlock);

    expect($detailBlock[0] ?? '')
        ->not->toContain('required')
        ->and($detailBlock[0] ?? '')->toContain('Moeda');
});

test('faturamento desabilita kanban no modo calendario', function () {
    $source = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));

    expect($source)->toContain("kanbanEnabled={view === 'list'}");
});

test('faturamento abre show do ciclo pelo numero na listagem', function () {
    $source = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));

    expect($source)->toContain('ListRecordLink onClick={() => openCycleShow(row)}')
        ->and($source)->toContain('onRowClick={(row) => openCycleShow(row)}');
});

test('retorno locacao usa picker tabular e search-rentals', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm.jsx'));
    $picker = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Partials/RentalReturnSearchPicker.jsx'));
    $routes = file_get_contents(base_path('routes/web.php'));

    expect($form)->toContain('RentalReturnSearchPicker')
        ->and($form)->toContain('showPicker')
        ->and($form)->toContain('Trocar locação')
        ->and($picker)->toContain('ContextSearchPicker')
        ->and($picker)->toContain('operation.rental-returns.search-rentals')
        ->and($routes)->toContain("->name('rental-returns.search-rentals')");
});

test('devolucao venda reutiliza ContextSearchPicker', function () {
    $picker = file_get_contents(resource_path('js/Pages/Operation/Returns/Partials/SaleSearchPicker.jsx'));

    expect($picker)->toContain('ContextSearchPicker');
});

test('docs 17 documenta padrao picker summary e contexto essencial detalhe', function () {
    $doc = file_get_contents(base_path('docs/17-guia-implementacao-agentes.md'));

    expect($doc)->toContain('## 16. Padrão Picker → Summary')
        ->and($doc)->toContain('ContextSearchPicker')
        ->and($doc)->toContain('FormContextBar')
        ->and($doc)->toContain('FormDetailSection')
        ->and($doc)->toContain('ordem cronológica');
});

test('listagens operacionais expoem summary chips unicos', function () {
    $purchaseQuotes = file_get_contents(resource_path('js/Pages/Operation/PurchaseQuotes/Index.jsx'));
    $shipments = file_get_contents(resource_path('js/Pages/Operation/Shipments/Index.jsx'));
    $fiscal = file_get_contents(resource_path('js/Pages/Fiscal/Documents/Index.jsx'));

    expect($purchaseQuotes)->toContain('logisticsDashboardTop')
        ->and($shipments)->toContain('logisticsDashboardTop')
        ->and($fiscal)->toContain('logisticsDashboardTop')
        ->and($fiscal)->toContain('asideLayout="grid"')
        ->and($fiscal)->not->toContain('CommercialDocumentSummaryChips');
});

test('fiscal document create usa picker antes do formulario', function () {
    $form = file_get_contents(resource_path('js/Pages/Fiscal/Documents/Partials/FiscalDocumentCreateForm.jsx'));

    expect($form)->toContain('showPicker')
        ->and($form)->toContain('Trocar origem')
        ->and($form)->toContain('FormDetailSection')
        ->and($form)->toContain('formatMoney(document.total)')
        ->and($form)->not->toContain('toFixed(2)');
});

test('purchase quote create usa contexto e secoes de detalhe', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/PurchaseQuotes/Partials/PurchaseQuoteCreateForm.jsx'));

    expect($form)->toContain('FormContextBar')
        ->and($form)->toContain('FormDetailSection')
        ->and($form)->toContain('relationKey="supplierPartner"');
});

test('shipment create mostra filial e deposito como contexto', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/Shipments/Partials/ShipmentCreateForm.jsx'));

    expect($form)->toContain('FormContextBar')
        ->and($form)->toContain('hasChoice(branches)')
        ->and($form)->toContain('title="Transporte e observações"');
});

test('form detail section nunca vira balde generico', function () {
    $component = file_get_contents(resource_path('js/Components/Form/FormDetailSection.jsx'));
    $contextBar = file_get_contents(resource_path('js/Components/Form/FormContextBar.jsx'));

    expect($component)->toContain('defaultOpen = false')
        ->and($component)->toContain('hasErrorsIn(errors, fields)')
        ->and($component)->toContain('Nunca coloque campo `required` aqui')
        ->and($contextBar)->toContain('data-form-context-bar');
});

test('nenhuma tela usa modo avancado generico', function () {
    $offenders = collect(File::allFiles(resource_path('js')))
        ->filter(fn ($file) => in_array($file->getExtension(), ['js', 'jsx'], true))
        ->filter(function ($file) {
            $source = $file->getContents();

            return str_contains($source, 'FormAdvancedSection') || preg_match('/modo avançado/iu', $source);
        })
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([])
        ->and(file_exists(resource_path('js/Components/Form/FormAdvancedSection.jsx')))->toBeFalse();
});

test('venda e os usam copy correta no commercial document form', function () {
    $source = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($source)->toContain('Para quem e quem vendeu. Pagamento, entrega e canal vêm depois dos itens.')
        ->and($source)->toContain('a ordem de serviço');
});

test('parceiro por papel oculta chips de papel no formulario', function () {
    $source = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerForm.jsx'));

    expect($source)->toContain('{!partnerRole && (')
        ->and($source)->toContain('persistKey="partner:classification"');
});

test('cockpit geral prioriza acoes e colapsa graficos', function () {
    $panel = file_get_contents(resource_path('js/Components/Cockpit/CockpitTabPanel.jsx'));

    expect($panel)->toContain('CockpitPriorityStrip')
        ->and($panel)->toContain('Ver gráficos analíticos');
});

test('disponibilidade calendario oferece CTA locar no painel do dia', function () {
    $calendar = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityCalendarMonth.jsx'));
    $index = file_get_contents(resource_path('js/Pages/Commercial/Availability/Index.jsx'));

    expect($calendar)->toContain('Locar neste período')
        ->and($index)->toContain('onRentProduct={openRentalForPeriod}');
});

test('disponibilidade calendario alinha chips do painel ao dia selecionado', function () {
    $calendar = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityCalendarMonth.jsx'));

    expect($calendar)->toContain('displaySummary')
        ->and($calendar)->toContain("scope: 'day'")
        ->and($calendar)->toContain('Resumo do dia selecionado');
});

test('cockpit abre modal de drilldown no clique e a listagem fica no botão da modal', function () {
    $cockpit = file_get_contents(resource_path('js/Pages/Cockpit/Index.jsx'));
    $modal = file_get_contents(resource_path('js/Components/Cockpit/CockpitDrilldownModal.jsx'));

    expect($cockpit)->toContain('setDrilldownOpen(true)')
        ->and($cockpit)->not->toContain('router.visit')
        ->and($cockpit)->not->toContain('[pageDrilldown]')
        ->and($modal)->toContain('Abrir listagem completa');
});

test('workspace mantem cockpit fixo fora do scroll de abas', function () {
    $tabBar = file_get_contents(resource_path('js/Components/WorkspaceTabBar.jsx'));

    expect($tabBar)->toContain('pinnedTabs')
        ->and($tabBar)->toContain('scrollableTabs')
        ->and($tabBar)->toContain('border-r border-gray-200');
});

test('movimentacoes de estoque abrem painel ao clicar na linha', function () {
    $index = file_get_contents(resource_path('js/Pages/Stock/Movements/Index.jsx'));
    $panel = file_get_contents(resource_path('js/Pages/Stock/Movements/Partials/StockMovementShowPanel.jsx'));

    expect($index)->toContain('onRowClick={openDetail}')
        ->and($index)->toContain('StockMovementShowPanel')
        ->and($panel)->toContain('Ver origem');
});

test('backend expoe reference_link nas movimentacoes', function () {
    $controller = file_get_contents(app_path('Http/Controllers/StockController.php'));

    expect($controller)->toContain('StockMovementReferencePresenter')
        ->and($controller)->toContain('reference_link');
});
