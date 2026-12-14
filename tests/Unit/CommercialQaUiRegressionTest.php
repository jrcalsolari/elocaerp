<?php

use App\Enums\PaymentMethodType;

test('QA2-COM-005: RentalQuickForm nunca substitui o data inteiro do useForm ao trocar tabela, filial ou início', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($form)->not->toContain('setData({')
        ->and($form)->toContain("setData((current) => ({\n            ...current,\n            price_table_id: priceTableId || '',");
});

test('QA2-COM-005: preço da locação usa a tabela de locação escolhida no form', function () {
    $helper = file_get_contents(resource_path('js/utils/priceTable.js'));

    expect($helper)->toContain("chosenTable?.purpose === 'rental'")
        ->and($helper)->toContain('const items = [...priceTableItems, ...rentalPriceTableItems];');
});

test('QA2-X-001: faixa de período aceita só número inteiro de dias', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/PriceTables/Partials/PriceTableForm.jsx'));

    expect($form)->toContain('Number.isInteger(days)')
        ->and($form)->toContain('Informe um número inteiro de dias');
});

test('QA2-X-002: detalhe de orçamento e locação formatam a quantidade', function () {
    foreach (['QuotationShowPanel', 'RentalShowPanel'] as $panel) {
        $source = file_get_contents(resource_path("js/Pages/Commercial/Documents/Partials/{$panel}.jsx"));

        expect($source)->toContain('render: (item) => formatQty(item.quantity) }')
            ->and($source)->not->toContain("render: (item) => item.quantity ?? '—' }");
    }
});

test('QA2-COM-010: célula da disponibilidade não soma as camadas num "Comprometido"', function () {
    $cell = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityDayCell.jsx'));

    expect($cell)->not->toContain('Comprometido')
        ->and($cell)->toContain('available_projected')
        ->and($cell)->toContain('available_worst');
});

test('QA2-COM-008: período invertido é barrado na tela e o corte do período é avisado', function () {
    $bar = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityPeriodBar.jsx'));
    $index = file_get_contents(resource_path('js/Pages/Commercial/Availability/Index.jsx'));

    expect($bar)->toContain('disabled={draftInvalid}')
        ->and($bar)->toContain('O fim da locação deve ser igual ou posterior ao início.')
        ->and($index)->toContain('matrix?.truncated')
        ->and($index)->toContain('endDate < startDate');
});

test('QA2-COM-012/013/020: seletor de tabela filtra pela data do documento e não precifica por tabela fora da vigência', function () {
    $helper = file_get_contents(resource_path('js/utils/priceTable.js'));
    $documentForm = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));
    $rentalForm = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($helper)->toContain('export function priceTableOptionsOn(')
        ->and($helper)->toContain("inactive: 'inativa'")
        ->and($helper)->toContain('const chosenInForce = chosenTable ? isPriceTableValidOn(chosenTable, referenceDate) : false;')
        ->and($helper)->toContain('return priceTables.find((table) => table.is_default && isPriceTableValidOn(table, referenceDate))?.id ?? \'\';')
        ->and($documentForm)->toContain('priceTableOptionsOn(priceTables, priceReferenceDate, data.price_table_id)')
        ->and($documentForm)->toContain('defaultPriceTableIdOn(priceTables, priceReferenceDate)')
        ->and($documentForm)->not->toContain('tablesInForce[0]')
        ->and($rentalForm)->toContain('priceTableOptionsOn(activePriceTables, priceReferenceDate, data.price_table_id)')
        ->and($rentalForm)->toContain('issue_date: payload.start_date ?? payload.issue_date');
});

test('QA2-COM-014: orçamento novo usa o depósito da filial escolhida', function () {
    foreach (['Pages/Commercial/Documents/Partials/QuotationCreateForm.jsx', 'Pages/Commercial/Quotations/Create.jsx'] as $path) {
        $source = file_get_contents(resource_path("js/{$path}"));

        expect($source)->toContain('warehouses.find((warehouse) => String(warehouse.branch_id) === String(mainBranch?.id))')
            ->and($source)->not->toContain('const defaultWarehouse = warehouses[0];');
    }
});

test('QA2-COM-017: form da locação compara a quantidade pedida com o saldo livre', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($form)->toContain('if (requested > free) {')
        ->and($form)->toContain('except_document_id: record?.id || undefined');
});

test('QA2-COM-019: listagem e painel sinalizam locação vencida sem envio', function () {
    $index = file_get_contents(resource_path('js/Pages/Commercial/Rentals/Index.jsx'));
    $panel = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalShowPanel.jsx'));

    expect($index)->toContain('row.expired_without_shipment')
        ->and($index)->toContain('Vencida sem envio')
        ->and($panel)->toContain('expiredWithoutShipment ? (')
        ->and($panel)->toContain('Reprograme o período ou cancele a locação')
        ->and($panel)->toContain("label: expiredWithoutShipment ? 'Enviar mesmo assim' : 'Enviar'");
});

test('QA2-X-003: overlay de edição mantém as props depois de um 422', function () {
    $hook = file_get_contents(resource_path('js/hooks/useWorkspaceModal.js'));
    $overlay = file_get_contents(resource_path('js/Components/ListModalOverlay.jsx'));

    expect($hook)->toContain('export function useStickyModalProps(')
        ->and($hook)->toContain('if (cacheRef.current?.key === modalKey) {')
        ->and($overlay)->toContain('const modalProps = useStickyModalProps(isThisModal ? modal : null, incomingModalProps, recordKey);');

    foreach (['Partners/Partials/PartnerListModals', 'Products/Partials/ProductListModals', 'Services/Partials/ServiceListModals'] as $path) {
        expect(file_get_contents(resource_path("js/Pages/{$path}.jsx")))->toContain('useStickyModalProps(modal, incomingModalProps');
    }
});

test('QA2-X-004: busca nunca monta milhares de opções de uma vez', function () {
    $select = file_get_contents(resource_path('js/Components/Form/SearchSelect.jsx'));

    expect($select)->toContain('export const MAX_VISIBLE_OPTIONS = 50;')
        ->and($select)->toContain('if (matches.length < MAX_VISIBLE_OPTIONS) {')
        ->and($select)->toContain('asyncOptions.slice(0, MAX_VISIBLE_OPTIONS)');
});

test('QA2-COM-028: edição sem aumento avisa o excesso já gravado sem dizer que não será salva', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($form)->toContain('if (requested > free && requested <= savedExcessAllowance(productId)) {')
        ->and($form)->toContain('Excesso já gravado: a locação pode ser salva assim, mas aumentar a quantidade não será permitido.');
});

test('QA2-COM-025: cancelar locação pede o motivo e o envia no POST', function () {
    $confirm = file_get_contents(resource_path('js/utils/rentalCancelConfirm.js'));
    $listActions = file_get_contents(resource_path('js/utils/listActions.jsx'));
    $panel = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalShowPanel.jsx'));

    expect($confirm)->toContain('prompt: rentalCancelReasonPrompt')
        ->and($listActions)->toContain("typeof accepted === 'string' ? { reason: accepted } : {}")
        ->and($listActions)->toContain("typeof accepted === 'string' ? { ids, reason: accepted } : { ids }")
        ->and($panel)->toContain('reason,')
        ->and($panel)->toContain('Cancelada. Motivo:');
});

test('QA2-COM-022: modal de conversão mostra a recusa da locação', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/QuotationConvertForm.jsx'));

    expect($form)->toContain("getFieldError(errors, 'convert')");
});

test('QA2-X-005: erro de item da tabela de preço aparece dentro do editor e o aviso fica acima do overlay', function () {
    $editor = file_get_contents(resource_path('js/Pages/Commercial/PriceTables/Partials/PriceTableItemsEditor.jsx'));
    $toast = file_get_contents(resource_path('js/Components/FlashToast.jsx'));

    expect($editor)->toContain('data-price-table-item-errors="true"')
        ->and($toast)->toContain('top-16 z-[250]')
        ->and($toast)->not->toContain('z-[90]');
});

test('QA2-X-007: copiloto sobre um overlay sobe acima do rodapé do modal', function () {
    $launcher = file_get_contents(resource_path('js/Components/Ai/CopilotLauncher.jsx'));

    expect($launcher)->toContain("elevated ? 'bottom-24 z-[210]' : 'bottom-6 z-40'");
});

test('QA2-X-008: opções de tipo da forma de pagamento espelham o enum', function () {
    $constants = file_get_contents(resource_path('js/config/constants.js'));
    $form = file_get_contents(resource_path('js/Pages/Settings/PaymentMethods/Partials/PaymentMethodForm.jsx'));

    foreach (PaymentMethodType::cases() as $type) {
        expect($constants)->toContain("{ value: '{$type->value}', label: '{$type->label()}' }");
    }

    expect($form)->toContain('const typeOptions = paymentMethodTypeOptions;');
});

test('QA2-X-009: opção sem tabela tem um rótulo só e a padrão fica marcada', function () {
    $bar = file_get_contents(resource_path('js/Components/Form/FormContextBar.jsx'));
    $helper = file_get_contents(resource_path('js/utils/priceTable.js'));

    expect($bar)->toContain('emptyLabel={item.emptyLabel ?? null}')
        ->and($helper)->toContain("table.is_default ? 'padrão' : null");
});

test('QA2-COM-030: modal de conversão fecha depois do sucesso', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/QuotationConvertForm.jsx'));

    expect($form)->toContain('onSuccess: () => onCancel?.()');
});

test('QA2-COM-037: modal de conversão avisa orçamento vencido', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/QuotationConvertForm.jsx'));

    expect($form)->toContain('conversion?.expiry_warning')
        ->and($form)->toContain('data-convert-expired="true"');
});

test('QA2-COM-034: preço trocado por fora atualiza o rascunho do campo em edição', function () {
    $input = file_get_contents(resource_path('js/Components/Form/CurrencyInput.jsx'));

    expect($input)->toContain('setDraft(formatCurrencyDisplay(value));')
        ->and($input)->toContain('lastEmitted.current');
});

test('QA2-X-010: rodapé de totais usa o singular correto', function () {
    $table = file_get_contents(resource_path('js/Components/DataTable.jsx'));
    $helper = file_get_contents(resource_path('js/utils/pluralizePt.js'));

    expect($table)->toContain('pluralizePt(count, singularizePt(pluralLabel), String(pluralLabel))')
        ->and($table)->not->toContain("replace(/s$/, '')")
        ->and($helper)->toContain("[/ões$/, 'ão']");
});

test('QA2-COM-038: negociação e proposta usam o painel próprio, sem as ações de locação', function () {
    $index = file_get_contents(resource_path('js/Pages/Commercial/Rentals/Index.jsx'));

    expect($index)->toContain('<PipelineDocumentShowPanel {...props} onClose={onClose} />')
        ->and(file_exists(resource_path('js/Pages/Commercial/Documents/Partials/PipelineDocumentShowPanel.jsx')))->toBeTrue();
});

test('QA2-COM-041/042/044: Editar da venda carrega frete, observações internas, pagamento e bem da frota', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/Sales/Partials/SaleCreateForm.jsx'));

    expect($form)->toContain('freight_amount: Number(record.freight_amount ?? 0) > 0')
        ->and($form)->toContain('internal_notes: metadata.internal_notes')
        ->and($form)->toContain('payment_method_id: paymentMethodId')
        ->and($form)->toContain('payment_terms: metadata.payment_terms')
        ->and($form)->toContain("asset_id: item.asset_id ?? ''");
});

test('QA2-COM-044 / QA2-X-012: item da venda escolhe o bem da frota e mostra o erro de quantidade na linha', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($form)->toContain('function FleetAssetSelect(')
        ->and($form)->toContain('fleet_assets')
        ->and($form)->toContain('data-item-quantity-error="true"');
});

test('QA2-COM-046: pré-visualização indisponível desliga imprimir, PDF e link', function () {
    $modal = file_get_contents(resource_path('js/Components/PrintPreviewModal.jsx'));
    $view = file_get_contents(resource_path('views/fiscal/preview-unavailable.blade.php'));

    expect($modal)->toContain('body?.dataset?.printUnavailable')
        ->and($modal)->toContain('onClick={handlePrint} disabled={unavailable}')
        ->and($view)->toContain('data-print-unavailable="1"');
});

test('QA2-COM-029: seletor de retorno da vistoria mostra o rótulo, nunca o uuid', function () {
    $relations = file_get_contents(resource_path('js/config/entityRelations.js'));

    expect($relations)->not->toContain('`Retorno #${item.id}`')
        ->and($relations)->toContain('item.label ??');
});

test('QA2-COM-031: autocomplete de cliente de documento novo pede só parceiros ativos ao lookup', function () {
    $field = file_get_contents(resource_path('js/Components/Form/EntityRelationField.jsx'));

    expect($field)->toContain('params: { ...(searchParams ?? {}), q: query }');

    foreach ([
        'js/Pages/Commercial/Partials/CommercialDocumentForm.jsx' => 'searchParams={isPurchaseFlow ? null : ACTIVE_PARTNERS_ONLY}',
        'js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx' => 'searchParams={ACTIVE_PARTNERS_ONLY}',
        'js/Pages/Commercial/Documents/Partials/RentalWizardForm.jsx' => 'searchParams={ACTIVE_PARTNERS_ONLY}',
    ] as $path => $needle) {
        expect(file_get_contents(resource_path($path)))->toContain($needle);
    }
});

test('QA2-COM-032: o resumo do orçamento e da venda mostra o erro do desconto', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($form)->toContain("discountError={getFieldError(errors, 'discount')}")
        ->and($form)->toContain('data-testid="summary-discount-error"');
});

test('QA2-COM-050: Converter usa o depósito padrão da filial do orçamento', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/QuotationConvertForm.jsx'));

    expect($form)->toContain('warehouse_id: quotation?.warehouse_id || defaultWarehouseId ||')
        ->and($form)->not->toContain('warehouse_id: quotation?.warehouse_id ?? warehouses[0]?.id');
});

test('QA2-COM-052: venda em filial sem depósito mostra a orientação no campo Depósito', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($form)->toContain("const branchWithoutWarehouse = documentType === 'sale' && Boolean(data.branch_id) && filteredWarehouses.length === 0;")
        ->and($form)->toContain('hidden: !warehouseOptionsChoice && !branchWithoutWarehouse,');
});

test('QA2-X-017: coluna Estoque mantém as posições depois de um 422 no overlay', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($form)->toContain('export function useStickyStockPositions(stockPositions, warehouseId)')
        ->and($form)->toContain('const stockPositions = useStickyStockPositions(incomingStockPositions, data.warehouse_id);');
});

test('QA2-FIN-005: painel da venda tira o título cancelado do total lançado e mostra a situação', function () {
    $panel = file_get_contents(resource_path('js/Pages/Operation/Sales/Partials/SaleShowPanel.jsx'));

    expect($panel)->toContain("const activeTitles = titles.filter((title) => title.status !== 'cancelled');")
        ->and($panel)->toContain('const titlesTotal = activeTitles.reduce(')
        ->and($panel)->toContain('<StatusBadge entityType="financial_title" value={title.status} />');
});

test('QA2-FIN-006: Baixas e o painel do título mostram a recusa do estorno', function () {
    $inspector = file_get_contents(resource_path('js/Pages/Financial/Settlements/Partials/SettlementInspector.jsx'));
    $titlePanel = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleShowPanel.jsx'));

    expect($inspector)->toContain('onError: (errors) => setReasonError(errors.reason ?? errors.reverse')
        ->and($titlePanel)->toContain('onError: (errors) => setReverseError(errors.reason ?? errors.reverse')
        ->and($titlePanel)->toContain("const canReverse = can('financial.settlements.delete');");
});

test('QA2-COM-054: cancelamento em lote de vendas e compras pede o motivo', function () {
    foreach (['js/Pages/Operation/Sales/Index.jsx', 'js/Pages/Operation/Purchases/Index.jsx'] as $path) {
        expect(file_get_contents(resource_path($path)))->toContain('bulkCancelPrompt: documentCancelReasonPrompt,');
    }
});

test('QA2-COM-053: o bem vendido tem a ação "Desfazer venda" com motivo', function () {
    $panel = file_get_contents(resource_path('js/Pages/Assets/Partials/AssetShowPanel.jsx'));

    expect($panel)->toContain("route('products.assets.reverse-sale', [product.id, asset.id])")
        ->and($panel)->toContain("label: 'Desfazer venda',");
});

test('QA2-COM-055: cancelar venda, compra e O.S. (linha, painel e lote de O.S.) pede o motivo', function () {
    foreach (['js/Pages/Operation/Sales/Index.jsx', 'js/Pages/Operation/Purchases/Index.jsx', 'js/Pages/Operation/ServiceOrders/Index.jsx'] as $path) {
        expect(file_get_contents(resource_path($path)))->toContain('cancelPrompt: documentCancelReasonPrompt,');
    }

    expect(file_get_contents(resource_path('js/Pages/Operation/ServiceOrders/Index.jsx')))->toContain('bulkCancelPrompt: documentCancelReasonPrompt,')
        ->and(file_get_contents(resource_path('js/utils/listActions.jsx')))->toContain('prompt: customOptions?.prompt ?? cancelPrompt ?? null,');

    $panels = [
        'js/Pages/Operation/Sales/Partials/SaleShowPanel.jsx' => "route('commercial.documents.cancel', sale.id), { reason }",
        'js/Pages/Operation/Purchases/Partials/PurchaseShowPanel.jsx' => "route('commercial.documents.cancel', purchase.id), { reason }",
        'js/Pages/Operation/ServiceOrders/Partials/ServiceOrderShowPanel.jsx' => "{ status: 'cancelled', reason }",
    ];

    foreach ($panels as $path => $post) {
        expect(file_get_contents(resource_path($path)))->toContain('prompt: documentCancelReasonPrompt,')
            ->and(file_get_contents(resource_path($path)))->toContain($post);
    }
});

test('QA2-COM-056: venda, O.S. e monitor fiscal avisam e travam pela filial do documento', function () {
    $sale = file_get_contents(resource_path('js/Pages/Operation/Sales/Partials/SaleShowPanel.jsx'));
    $alert = file_get_contents(resource_path('js/Components/Fiscal/FiscalEmissionSetupAlert.jsx'));

    expect($sale)->toContain("'fiscal_readiness' in billing ? billing.fiscal_readiness : pageFiscalReadiness")
        ->and($sale)->toContain('<FiscalEmissionSetupAlert documentType="nfe" readiness={fiscalReadiness} />')
        ->and($alert)->toContain('documentReadiness !== undefined ? documentReadiness : pageReadiness')
        ->and(file_get_contents(resource_path('js/Pages/Fiscal/Documents/Partials/FiscalDocumentShowPanel.jsx')))->toContain('readiness={fiscalReadiness}')
        ->and(file_get_contents(resource_path('js/Pages/Operation/ServiceOrders/Partials/ServiceOrderShowPanel.jsx')))->toContain('readiness={fiscalReadiness}');
});

test('QA2-X-020: bloco da NF-e da venda mostra o código e o motivo da rejeição', function () {
    $section = file_get_contents(resource_path('js/Components/Fiscal/FiscalDocumentOriginSection.jsx'));

    expect($section)->toContain('label="Motivo da rejeição"')
        ->and($section)->toContain('[fiscalDocument.status_code, fiscalDocument.status_message].filter(Boolean).join');
});

test('QA2-X-021: aba Baixas do título de documento não manda estornar pelo documento de origem', function () {
    $panel = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleShowPanel.jsx'));
    $origin = file_get_contents(resource_path('js/utils/financialTitleOrigin.js'));

    expect($panel)->toContain('{FINANCIAL_TITLE_SETTLEMENT_ORIGIN_HINT}')
        ->and($panel)->not->toContain('{FINANCIAL_TITLE_ORIGIN_HINT}')
        ->and($origin)->toContain('estorne a baixa aqui, com o motivo');
});

test('QA2-X-023: "Nova O.S." fecha o overlay depois de abrir a O.S. e não reenvia durante o envio', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/ServiceOrders/Partials/ServiceOrderForm.jsx'));
    $index = file_get_contents(resource_path('js/Pages/Operation/ServiceOrders/Index.jsx'));

    expect($form)->toContain("post(route('operation.service-orders.store'), {\n            preserveScroll: true,\n            onSuccess: onSuccess ?? onCancel,")
        ->and($form)->toContain("if (processing) {\n            return;\n        }")
        ->and($index)->toContain('<ServiceOrderCreateForm {...props} onCancel={onClose} onSuccess={onClose} />');
});

test('QA2-X-024: erro do bem da frota fica na linha, uma vez só, e o formulário de venda rola até ele', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));
    $sale = file_get_contents(resource_path('js/Pages/Operation/Sales/Partials/SaleCreateForm.jsx'));

    expect($form)->toContain("indexOffset === 0 && getFieldError(errors, 'items')")
        ->and($form)->toContain("asset.committed ? ' — comprometido com locação' : ''")
        ->and($form)->toContain('<p role="alert" data-field-error="true" className="mt-1 text-xs text-red-600 dark:text-red-400">{error}</p>')
        ->and($sale)->toContain('onError: () => window.requestAnimationFrame(() => scrollToFirstError())');
});

test('QA2-X-025: resumo das operações de caixa lê os totais por seção (vendas em dinheiro e sangrias)', function () {
    $panel = file_get_contents(resource_path('js/Pages/Platform/Pdv/Partials/CashOperationsPanel.jsx'));

    expect($panel)->not->toContain('?.Dinheiro')
        ->and($panel)->toContain('sections.sales?.received')
        ->and($panel)->toContain('sections.withdrawal?.total');
});

test('QA2-COM-063: devoluções trocam "Excluir" por "Cancelar devolução" com motivo (rascunho segue excluível)', function () {
    $index = file_get_contents(resource_path('js/Pages/Operation/Returns/Index.jsx'));
    $panel = file_get_contents(resource_path('js/Pages/Operation/Returns/Partials/SaleReturnShowPanel.jsx'));

    expect($index)->toContain("cancelRoute: (id) => route('commercial.documents.cancel', id)")
        ->and($index)->toContain('cancelPrompt: documentCancelReasonPrompt')
        ->and($index)->toContain("canDeleteRow: (row) => row.status === 'draft'")
        ->and($index)->not->toContain("bulkDestroyRoute: route('operation.returns.bulk-destroy')")
        ->and($panel)->toContain("label: 'Cancelar devolução'")
        ->and($panel)->toContain('prompt: documentCancelReasonPrompt');
});

test('QA2-FIN-008 e QA2-COM-062: tela da devolução mostra o abatimento no a receber e o aviso da NF-e de devolução', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/Returns/Partials/SaleReturnCreateForm.jsx'));
    $panel = file_get_contents(resource_path('js/Pages/Operation/Returns/Partials/SaleReturnShowPanel.jsx'));

    expect($form)->toContain('title="Abatimento no a receber"')
        ->and($form)->toContain('loadedSale?.authorized_nfe')
        ->and($form)->toContain("setData('refund_amount', refundable > 0 ? refundable : 0)")
        ->and($panel)->toContain('title="Abatimento no a receber da venda"')
        ->and($panel)->toContain('saleNfe && record.status !== \'cancelled\'');
});

test('QA2-COM-065: modal de pagamento do PDV não mostra troco sem dinheiro e manda o valor da forma única', function () {
    $modal = file_get_contents(resource_path('js/Pages/Platform/Pdv/Partials/PdvPaymentModal.jsx'));

    expect($modal)->toContain('const changeWithoutCash = change > round2(cashPaid) + 0.009;')
        ->and($modal)->toContain('disabled={remaining > 0.009 || changeWithoutCash}')
        ->and($modal)->toContain('payments: [ctx.payments[0]],')
        ->and($modal)->toContain('o troco só pode sair do dinheiro');
});

test('QA2-X-026: resumo das operações de caixa mostra reforços e reembolsos', function () {
    $panel = file_get_contents(resource_path('js/Pages/Platform/Pdv/Partials/CashOperationsPanel.jsx'));

    expect($panel)->toContain('label="Reforços" value={formatMoney(Number(sections.supply?.total ?? 0))}')
        ->and($panel)->toContain('sections.returns?.paid');
});

test('QA2-X-028, X-029 e X-030: painel da locação trava a transição, sugere o passo do contrato e só mostra o bloqueio do cancelamento ao pedir', function () {
    $panel = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalShowPanel.jsx'));

    expect($panel)->toContain('if (transitioningRef.current) {')
        ->and($panel)->toContain('disabled: transitioning, onClick: () => handleTransition(heroPrimaryTransition.value)')
        ->and($panel)->toContain('suggestedTransition = null,')
        ->and($panel)->toContain(': contractStep;')
        ->and($panel)->not->toContain('<FormAlert tone="warning">{assessmentBlockReason}</FormAlert>')
        ->and($panel)->toContain("key: 'cancel-blocked',")
        ->and($panel)->toContain('onClick: () => setCancelBlockMessage(assessmentBlockReason),');
});

test('QA2-COM-071 e QA2-COM-073: painel da locação usa o snapshot do cliente e o retorno mostra o erro da data', function () {
    $panel = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalShowPanel.jsx'));
    $form = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm.jsx'));

    expect($panel)->toContain('customerSnapshot?.name ?? customerParty?.partner?.name')
        ->and($form)->toContain('{errors.returned_at && (');
});
