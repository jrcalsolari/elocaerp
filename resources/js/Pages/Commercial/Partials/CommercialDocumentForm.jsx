import PublicPurchaseFields from '@/Components/Fiscal/PublicPurchaseFields';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import PersonPicker from '@/Components/Form/PersonPicker';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import FormField from '@/Components/Form/FormField';
import FormGrid, { fieldSpanClass } from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import FormSection from '@/Components/FormSection';
import FormContextBar from '@/Components/Form/FormContextBar';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import QuotationRentalFields from '@/Pages/Commercial/Documents/Partials/QuotationRentalFields';
import AttachmentManager from '@/Components/AttachmentManager';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import PurchaseInstallmentsEditor from '@/Pages/Operation/Purchases/Partials/PurchaseInstallmentsEditor';
import PurchaseFiscalSummary from '@/Pages/Operation/Purchases/Partials/PurchaseFiscalSummary';
import PurchaseItemsTable from '@/Pages/Operation/Purchases/Partials/PurchaseItemsTable';
import { PurchaseFiscalHeaderFields } from '@/Pages/Operation/Purchases/Partials/PurchaseItemFiscalDrawer';
import { buildHighlightTaxLines } from '@/config/fiscalTaxLabels';
import { defaultPurchaseFiscalItem, mergeFiscalOnProductChange } from '@/utils/purchaseFiscal';
import { useRelationModal } from '@/contexts/RelationModalContext';
import { textareaClasses } from '@/config/formClasses';
import {
    commercialItemIntentLabels,
    defaultCommercialIntent,
    hasRentalFleet,
    hasSaleQuantityStock,
    isHybridProduct,
    productCommercialIntents,
    resolveCommercialIntent,
    tracksStock,
} from '@/config/constants';
import {
    hasChoice,
    readRememberedContext,
    rememberContext,
    resolveContextDefault,
    useEssentialCreateMode,
} from '@/hooks/useEssentialCreateMode';
import { optionLabel } from '@/utils/formSummary';
import { getFieldError } from '@/utils/formErrors';
import {
    defaultPriceTableId as defaultPriceTableIdOn,
    isPriceTableValidOn,
    priceTableNotice,
    priceTableOptionsOn,
    resolveUnitPrice as resolvePriceFromTable,
} from '@/utils/priceTable';
import { useId, useMemo, useRef, useState, useEffect } from 'react';
import { addCalendarDays, formatDate, formatDateTime, toCalendarDateInput } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { ACTIVE_PARTNERS_ONLY } from '@/config/entityRelations';

const lineTotal = (item) => Number(item.quantity || 0) * Number(item.unit_price || 0);

const formatItemCount = (count) => (count === 1 ? '1 item' : `${count} itens`);

function attachmentSaveLabel(documentType, isPurchaseFlow) {
    if (isPurchaseFlow) {
        return 'a compra';
    }

    if (documentType === 'sale') {
        return 'o pedido';
    }

    if (documentType === 'service_order') {
        return 'a ordem de serviço';
    }

    return 'o orçamento';
}

const CONTEXT_SCOPE = 'commercial';

function generalSectionDescription(documentType, isPurchaseFlow) {
    if (documentType === 'service_order') {
        return 'Quem é o cliente e que tipo de atendimento. Técnicos, prazos e laudo vêm depois dos serviços.';
    }

    if (isPurchaseFlow) {
        return 'De quem você está comprando. Prazos, pagamento e transporte vêm depois dos itens.';
    }

    if (documentType === 'sale') {
        return 'Para quem e quem vendeu. Pagamento, entrega e canal vêm depois dos itens.';
    }

    return 'Para quem e quem atende. Pagamento, validade e canal vêm depois dos itens.';
}

const itemName = (item, catalog) =>
    catalog.find((entry) => String(entry.id) === String(item.product_id))?.name || 'Item';

function productTracksPhysicalStock(product) {
    if (!product || product.is_service || product.tracks_stock === false) {
        return false;
    }

    return hasRentalFleet(product) || hasSaleQuantityStock(product) || tracksStock(product.control_mode);
}

function formatStockValue(value) {
    return Number(value).toLocaleString('pt-BR', { maximumFractionDigits: 4 });
}

/**
 * QA2-X-017: depois de um 422 no overlay, a listagem recarrega as props do form sem `product_ids` e o
 * `stockPositions` volta vazio: a coluna Estoque caía para 0. Resposta vazia para o mesmo depósito mantém as
 * últimas posições; resposta com posições (ou troca de depósito) substitui.
 */
export function useStickyStockPositions(stockPositions, warehouseId) {
    const cacheRef = useRef({ warehouseId: null, positions: {} });
    const key = String(warehouseId ?? '');
    const incoming = stockPositions && typeof stockPositions === 'object' ? stockPositions : {};

    if (Object.keys(incoming).length > 0) {
        cacheRef.current = { warehouseId: key, positions: incoming };

        return incoming;
    }

    if (cacheRef.current.warehouseId === key) {
        return cacheRef.current.positions;
    }

    return incoming;
}

export default function CommercialDocumentForm({
    data,
    setData,
    errors = {},
    processing,
    onSubmit,
    submitLabel,
    onCancel,
    cancelHref,
    partners = [],
    products = [],
    serviceProducts = [],
    paymentMethods = [],
    salesChannels = [],
    carriers = [],
    representatives = [],
    branches = [],
    warehouses = [],
    costCenters = [],
    chartOfAccounts = [],
    priceTables = [],
    priceTableItems = [],
    rentalPriceTables = [],
    rentalPriceTableItems = [],
    stockPositions: incomingStockPositions = {},
    sequencePreview = '',
    onContextChange,
    onPartnerChange,
    documentType = 'quotation',
    documentId = null,
    attachments = [],
    prependSections = null,
    middleSections = null,
    afterItemsSections = null,
    essentialCompanion = null,
    detailSections = null,
    issueDetailSection = null,
    maintenanceTypeOptions = [],
    fiscalDocument = null,
    fiscalReadOnly = false,
    cfopCodes = [],
    taxSituationCodes = {},
    onPurchaseItemsChange,
    onPurchaseSummaryChange,
}) {
    const formId = useId();
    const [summaryOpen, setSummaryOpen] = useState(false);
    const [showXmlFiscalDetail, setShowXmlFiscalDetail] = useState(false);
    const showEssentialCreate = useEssentialCreateMode(documentId);
    const stockPositions = useStickyStockPositions(incomingStockPositions, data.warehouse_id);
    const isRentalDocument = documentType === 'rental';

    const productCatalog = products.filter((product) => !product.is_service);
    const serviceCatalog = serviceProducts.length ? serviceProducts : products.filter((product) => product.is_service);
    const filteredWarehouses = useMemo(() => {
        if (!data.branch_id) {
            return warehouses;
        }

        return warehouses.filter((warehouse) => String(warehouse.branch_id) === String(data.branch_id));
    }, [warehouses, data.branch_id]);

    // Data de referência da vigência da tabela: a mesma que o backend valida (emissão; na locação, o início).
    const priceReferenceDate = (isRentalDocument ? (data.start_date || data.issue_date) : data.issue_date) || '';
    const priceTableOptions = useMemo(
        () => priceTableOptionsOn(priceTables, priceReferenceDate, data.price_table_id),
        [priceTables, priceReferenceDate, data.price_table_id],
    );

    const isPurchase = documentType === 'purchase_order';
    const isPurchaseQuote = documentType === 'purchase_quote';
    const isPurchaseFlow = isPurchase || isPurchaseQuote;
    const customerRelationKey = isPurchaseFlow ? 'partner' : 'client';
    const [pickedPartner, setPickedPartner] = useState(null);

    const rememberedContextApplied = useRef(false);
    const defaultPriceTableApplied = useRef(false);

    useEffect(() => {
        if (!showEssentialCreate || rememberedContextApplied.current || branches.length < 2) {
            return;
        }

        rememberedContextApplied.current = true;
        const remembered = readRememberedContext(CONTEXT_SCOPE);
        const rememberedBranchId = resolveContextDefault(branches, remembered.branch_id);

        if (!remembered.branch_id || String(rememberedBranchId) === String(data.branch_id)) {
            return;
        }

        const branchWarehouses = warehouses.filter((warehouse) => String(warehouse.branch_id) === String(rememberedBranchId));
        const rememberedWarehouseId = resolveContextDefault(branchWarehouses, remembered.warehouse_id, () => false) ?? '';

        setData((current) => ({ ...current, branch_id: rememberedBranchId, warehouse_id: rememberedWarehouseId }));
        notifyContextChange({ branch_id: rememberedBranchId, warehouse_id: rememberedWarehouseId });
        // Só no primeiro paint do create: depois o usuário decide.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [showEssentialCreate, branches, warehouses]);

    useEffect(() => {
        if (!showEssentialCreate) {
            return;
        }

        const patches = {};
        const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];

        if (!data.branch_id && mainBranch?.id) {
            patches.branch_id = mainBranch.id;
        }

        const branchId = patches.branch_id ?? data.branch_id;
        const branchWarehouses = warehouses.filter(
            (warehouse) => !branchId || String(warehouse.branch_id) === String(branchId),
        );

        if (branchWarehouses.length === 1 && !data.warehouse_id) {
            patches.warehouse_id = branchWarehouses[0].id;
        }

        if (paymentMethods.length === 1 && !data.payment_method_id && !data.payment_method) {
            patches.payment_method_id = paymentMethods[0].id;
            patches.payment_method = paymentMethods[0].id;
        }

        // Só a padrão vigente entra sozinha (QA2-COM-013): outra tabela, mesmo sendo a única vigente, é escolha do usuário.
        const defaultTableInForce = defaultPriceTableIdOn(priceTables, priceReferenceDate);

        // Uma vez só: depois, "Preço do cadastro" (vazio) é escolha do usuário e não volta para a padrão.
        if (!defaultPriceTableApplied.current && defaultTableInForce && !data.price_table_id && !isPurchaseFlow) {
            patches.price_table_id = defaultTableInForce;
        }

        defaultPriceTableApplied.current = true;

        if (Object.keys(patches).length > 0) {
            setData((current) => ({ ...current, ...patches }));
        }
    }, [showEssentialCreate, branches, warehouses, priceTables, paymentMethods, isPurchaseFlow, data.branch_id, data.warehouse_id, data.price_table_id, data.payment_method_id, data.payment_method, setData]);

    const resolveUnitPrice = (productId, catalog, commercialIntent = 'sale', priceTableIdOverride = null) => {
        const product = catalog.find((entry) => String(entry.id) === String(productId));

        if (isPurchaseFlow) {
            const supplierLink = product?.suppliers?.find(
                (entry) => String(entry.partner_id) === String(data.partner_id),
            );

            return supplierLink?.cost_price ?? product?.cost_price ?? product?.sale_price ?? 0;
        }

        return resolvePriceFromTable({
            productId,
            priceTableId: priceTableIdOverride ?? data.price_table_id,
            priceTableItems,
            priceTables,
            rentalPriceTableItems,
            rentalPriceTables,
            commercialIntent,
            startDate: data.start_date,
            endDate: data.end_date,
            referenceDate: priceReferenceDate,
            fallbackPrice: product?.sale_price ?? 0,
        });
    };
    const productItems = (data.items || []).filter((item) => !item.is_service);
    const serviceItems = (data.items || []).filter((item) => item.is_service);
    const isQuotation = documentType === 'quotation';
    const quotationBreakdown = useMemo(() => {
        if (!isQuotation) {
            return null;
        }

        return (data.items || []).reduce((acc, item) => {
            const product = [...productCatalog, ...serviceCatalog].find(
                (entry) => String(entry.id) === String(item.product_id),
            );
            const intent = resolveCommercialIntent(item, product);

            if (intent === 'rental') {
                acc.rental += 1;
                acc.rentalTotal += lineTotal(item);
            } else if (intent === 'service') {
                acc.service += 1;
                acc.saleTotal += lineTotal(item);
            } else {
                acc.sale += 1;
                acc.saleTotal += lineTotal(item);
            }

            return acc;
        }, { sale: 0, rental: 0, service: 0, saleTotal: 0, rentalTotal: 0 });
    }, [data.items, isQuotation, productCatalog, serviceCatalog]);
    const hasRentalItems = Boolean(quotationBreakdown?.rental);

    const rentalRepriceMounted = useRef(false);

    useEffect(() => {
        // Na edição, abrir o documento não reprecifica o que já foi gravado (QA2-COM-012).
        if (!rentalRepriceMounted.current) {
            rentalRepriceMounted.current = true;

            if (documentId) {
                return;
            }
        }

        if (!isQuotation || !hasRentalItems) {
            return;
        }

        const nextItems = (data.items || []).map((item) => {
            const product = [...productCatalog, ...serviceCatalog].find(
                (entry) => String(entry.id) === String(item.product_id),
            );
            const intent = resolveCommercialIntent(item, product);

            if (intent !== 'rental' || !item.product_id) {
                return item;
            }

            const nextPrice = resolveUnitPrice(item.product_id, productCatalog, 'rental');

            if (Number(item.unit_price) === Number(nextPrice)) {
                return item;
            }

            return { ...item, unit_price: nextPrice };
        });

        const changed = nextItems.some((item, index) => item !== data.items[index]);

        if (changed) {
            setData('items', nextItems);
        }
    }, [data.start_date, data.end_date, rentalPriceTables, rentalPriceTableItems]);

    const subtotal = (data.items || []).reduce((sum, item) => sum + lineTotal(item), 0);
    const taxAmount = isPurchase ? Number(data.tax_amount || 0) : 0;
    const includeTaxesInTotal = isPurchase && Boolean(data.include_taxes_in_total);
    const total = Math.max(
        0,
        subtotal
            - Number(data.discount || 0)
            + Number(data.freight_amount || 0)
            + (includeTaxesInTotal ? taxAmount : 0)
            + (documentType === 'service_order' ? Number(data.other_amount || 0) : 0),
    );
    const listedPartnerName = partners.find((partner) => String(partner.id) === String(data.partner_id))?.name;
    const pickedPartnerName = pickedPartner && String(pickedPartner.id) === String(data.partner_id)
        ? (pickedPartner.name || pickedPartner.label || '')
        : '';
    const partnerName = listedPartnerName || pickedPartnerName;
    const salespersonName = representatives.find((person) => String(person.id) === String(data.salesperson_id))?.name ?? '';
    const salesChannelName = salesChannels.find((channel) => String(channel.id) === String(data.sales_channel_id))?.name ?? '';

    const summaryLines = [
        ...productItems.map((item) => ({ name: itemName(item, productCatalog), amount: lineTotal(item) })),
        ...serviceItems.map((item) => ({ name: itemName(item, serviceCatalog), amount: lineTotal(item) })),
    ];

    const updateItems = (items) => {
        setData('items', items);
        if (isPurchase && onPurchaseItemsChange) {
            onPurchaseItemsChange(items);
        }
    };
    const mergeItems = (productList, serviceList) => [...productList, ...serviceList];

    const patchItemList = (list, index, patch) => {
        const items = [...list];
        items[index] = { ...items[index], ...patch };
        return items;
    };

    const applyCatalogChange = (list, index, productId, catalog) => {
        const selected = catalog.find((entry) => String(entry.id) === String(productId));

        const allowed = productCommercialIntents(selected);
        const currentIntent = list[index].commercial_intent;

        return patchItemList(list, index, {
            product_id: productId,
            unit_price: resolveUnitPrice(
                productId,
                catalog,
                allowed.includes(currentIntent) ? currentIntent : defaultCommercialIntent(selected),
            ),
            description: selected?.name || list[index].description || '',
            commercial_intent: allowed.includes(currentIntent)
                ? currentIntent
                : defaultCommercialIntent(selected),
        });
    };

    const notifyContextChange = (patch = {}) => {
        if (!onContextChange) {
            return;
        }

        onContextChange({
            branch_id: patch.branch_id ?? data.branch_id,
            warehouse_id: patch.warehouse_id ?? data.warehouse_id,
            items: patch.items ?? data.items,
        });
    };

    const handleBranchChange = (branchId) => {
        const nextWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === String(branchId));
        const nextBranchId = branchId || '';
        const nextWarehouseId = nextWarehouse?.id ?? '';

        setData((current) => ({
            ...current,
            branch_id: nextBranchId,
            warehouse_id: nextWarehouseId,
        }));
        rememberContext(CONTEXT_SCOPE, { branch_id: nextBranchId, warehouse_id: nextWarehouseId });
        notifyContextChange({ branch_id: nextBranchId, warehouse_id: nextWarehouseId });
    };

    const handleWarehouseChange = (warehouseId) => {
        setData('warehouse_id', warehouseId || '');
        rememberContext(CONTEXT_SCOPE, { warehouse_id: warehouseId || '' });
        notifyContextChange({ warehouse_id: warehouseId || '' });
    };

    const handlePaymentMethodChange = (methodId) => {
        setData((current) => ({
            ...current,
            payment_method_id: methodId || '',
            payment_method: methodId || '',
        }));
    };

    const handlePriceTableChange = (priceTableId) => {
        const nextItems = (data.items || []).map((item) => {
            if (!item.product_id || item.is_service) {
                return item;
            }

            const product = productCatalog.find((entry) => String(entry.id) === String(item.product_id));
            const intent = resolveCommercialIntent(item, product);

            if (intent === 'rental') {
                return item;
            }

            return {
                ...item,
                unit_price: resolveUnitPrice(item.product_id, productCatalog, 'sale', priceTableId),
            };
        });

        setData((current) => ({
            ...current,
            price_table_id: priceTableId || '',
            items: nextItems,
        }));
    };

    // QA2-COM-020: no documento novo, mudar a data para fora da vigência da tabela escolhida troca pela padrão
    // vigente nessa data (ou preço do cadastro), com o aviso do chip, em vez de deixar o salvar recusar.
    useEffect(() => {
        if (documentId || isPurchaseFlow || !data.price_table_id) {
            return;
        }

        const selected = priceTables.find((table) => String(table.id) === String(data.price_table_id));

        if (!selected || isPriceTableValidOn(selected, priceReferenceDate)) {
            return;
        }

        handlePriceTableChange(defaultPriceTableIdOn(priceTables, priceReferenceDate));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [priceReferenceDate]);

    const addProductItem = () => {
        const nextItem = isPurchase
            ? {
                product_id: '',
                description: '',
                quantity: 1,
                unit_price: 0,
                is_service: false,
                fiscal: defaultPurchaseFiscalItem(null),
            }
            : emptyItem(productCatalog, false, isPurchaseFlow);

        updateItems(mergeItems([...productItems, nextItem], serviceItems));
    };
    const addServiceItem = () => updateItems(mergeItems(productItems, [...serviceItems, emptyItem(serviceCatalog, true, isPurchaseFlow)]));
    const removeProductItem = (index) => updateItems(mergeItems(productItems.filter((_, i) => i !== index), serviceItems));
    const removeServiceItem = (index) => updateItems(mergeItems(productItems, serviceItems.filter((_, i) => i !== index)));

    const purchaseTaxSummary = isPurchase
        ? (data.tax_summary ?? fiscalDocument?.tax_snapshot?.icms_tot ?? {})
        : {};

    const purchaseTaxHighlights = isPurchase
        ? buildHighlightTaxLines(purchaseTaxSummary).filter((line) => line.key !== 'vNF')
        : [];

    const handleSummaryFieldChange = (patch) => {
        if (isPurchase && onPurchaseSummaryChange) {
            onPurchaseSummaryChange(patch);
            return;
        }

        Object.entries(patch).forEach(([key, value]) => setData(key, value));
    };

    const branchOptionsChoice = hasChoice(branches);
    const warehouseOptionsChoice = hasChoice(filteredWarehouses);
    // QA2-COM-052: a venda baixa o estoque de um depósito da filial; filial sem depósito ganha a orientação no topo.
    const branchWithoutWarehouse = documentType === 'sale' && Boolean(data.branch_id) && filteredWarehouses.length === 0;
    const contextItems = [
        {
            key: 'branch_id',
            id: 'branch_id',
            label: 'Filial',
            icon: 'building',
            relationKey: 'branch',
            value: data.branch_id ?? '',
            options: branches,
            onChange: handleBranchChange,
            error: getFieldError(errors, 'branch_id'),
            hidden: !branchOptionsChoice,
        },
        {
            key: 'warehouse_id',
            id: 'warehouse_id',
            label: 'Depósito',
            icon: 'warehouse',
            relationKey: 'warehouse',
            value: data.warehouse_id ?? '',
            options: filteredWarehouses,
            onChange: handleWarehouseChange,
            allowEmpty: true,
            error: getFieldError(errors, 'warehouse_id'),
            hint: isQuotation ? 'Usado na conversão do orçamento em venda ou locação.' : undefined,
            emptyLabel: branchWithoutWarehouse ? 'Filial sem depósito' : undefined,
            notice: branchWithoutWarehouse
                ? 'Esta filial não tem depósito: a venda de produto com estoque não pode ser registrada. Cadastre um depósito para a filial em Cadastros > Filiais > Depósitos ou escolha outra filial.'
                : null,
            hidden: !warehouseOptionsChoice && !branchWithoutWarehouse,
        },
        {
            key: 'price_table_id',
            id: 'price_table_id',
            label: 'Tabela',
            icon: 'tags',
            relationKey: 'priceTable',
            value: data.price_table_id ?? '',
            options: priceTableOptions,
            onChange: handlePriceTableChange,
            allowEmpty: true,
            emptyLabel: 'Preço do cadastro',
            hint: 'Trocar a tabela recalcula o preço dos itens de venda.',
            notice: isPurchaseFlow ? null : priceTableNotice(priceTables, data.price_table_id, priceReferenceDate),
            error: getFieldError(errors, 'price_table_id'),
            hidden: isPurchaseFlow || (!hasChoice(priceTableOptions) && !priceTableNotice(priceTables, data.price_table_id, priceReferenceDate)),
        },
    ];
    const isServiceOrder = documentType === 'service_order';
    const showSalespersonInMain = !isPurchaseFlow && !isServiceOrder;
    const partnerSpan = isPurchaseFlow ? 12 : (isServiceOrder || isRentalDocument ? 6 : 7);
    const showValidUntil = !isServiceOrder && documentType !== 'sale' && !isPurchase;
    const showCommercialDetails = !isPurchaseFlow || showValidUntil;
    const showPaymentSection = !isQuotation
        || (data.items ?? []).length === 0
        || (quotationBreakdown?.sale + quotationBreakdown?.service) > 0;

    const summary = (
        <OrderSummary
            partnerName={partnerName}
            salespersonName={salespersonName}
            salesChannelName={salesChannelName}
            lines={summaryLines}
            subtotal={subtotal}
            discount={data.discount ?? ''}
            discountError={getFieldError(errors, 'discount')}
            freight={data.freight_amount ?? ''}
            taxAmount={isPurchase ? (data.tax_amount ?? '') : null}
            includeTaxesInTotal={includeTaxesInTotal}
            purchaseTaxHighlights={isPurchase ? purchaseTaxHighlights : null}
            onTaxAmountChange={isPurchase ? (value) => handleSummaryFieldChange({ tax_amount: value }) : undefined}
            onIncludeTaxesChange={isPurchase ? (value) => handleSummaryFieldChange({ include_taxes_in_total: value }) : undefined}
            total={total}
            onDiscountChange={(value) => handleSummaryFieldChange({ discount: value })}
            onFreightChange={(value) => handleSummaryFieldChange({ freight_amount: value })}
        />
    );

    return (
        <form id={formId} onSubmit={onSubmit}>
            <div className="sticky top-0 z-10 mb-4 lg:hidden">
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <button
                        type="button"
                        className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left"
                        aria-expanded={summaryOpen}
                        onClick={() => setSummaryOpen((open) => !open)}
                    >
                        <span className="text-sm text-gray-600 dark:text-gray-300">
                            {summaryLines.length === 1 ? '1 item' : `${summaryLines.length} itens`}
                        </span>
                        <span className="flex items-center gap-2">
                            <span className="text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">{formatMoney(total)}</span>
                            <i className={`fa-solid fa-chevron-${summaryOpen ? 'up' : 'down'} text-xs text-gray-400`} aria-hidden />
                        </span>
                    </button>
                    {summaryOpen && <div className="border-t border-gray-100 dark:border-gray-800">{summary}</div>}
                </div>
            </div>

            <div className="lg:grid lg:grid-cols-[minmax(0,1fr)_19rem] lg:items-start lg:gap-8">
                <div className="space-y-5">
                    {prependSections}
                    <FormContextBar items={contextItems} />

                    <FormSection
                        title={documentType === 'service_order' ? 'Atendimento' : 'Dados gerais'}
                        icon={documentType === 'service_order' ? 'clipboard-list' : 'file-signature'}
                        dataTourSection="dados"
                        description={generalSectionDescription(documentType, isPurchaseFlow)}
                        collapsible={false}
                    >
                        <div className="space-y-4">
                            {sequencePreview ? (
                                <p className="text-xs text-gray-500">
                                    Próximo código: <strong className="text-gray-700 dark:text-gray-200">{sequencePreview}</strong>
                                </p>
                            ) : null}
                            <FormGrid>
                                <FormField label={isPurchaseFlow ? 'Fornecedor' : 'Cliente'} htmlFor="partner_id" required span={partnerSpan} error={getFieldError(errors, 'partner_id')}>
                                    <EntityRelationField
                                        relationKey={customerRelationKey}
                                        id="partner_id"
                                        value={data.partner_id ?? ''}
                                        onChange={(val) => {
                                            setData('partner_id', val);
                                            onPartnerChange?.(val);
                                        }}
                                        onSelectOption={setPickedPartner}
                                        options={partners}
                                        searchParams={isPurchaseFlow ? null : ACTIVE_PARTNERS_ONLY}
                                        allowEmpty
                                        placeholder={isPurchaseFlow ? 'Buscar fornecedor…' : 'Buscar cliente…'}
                                        numericValue
                                        hasError={Boolean(getFieldError(errors, 'partner_id'))}
                                    />
                                </FormField>
                                {showSalespersonInMain && (
                                    <FormField label="Vendedor" htmlFor="salesperson_id" span={5} error={getFieldError(errors, 'salesperson_id')}>
                                        <SalespersonField
                                            value={data.salesperson_id ?? ''}
                                            onChange={(val) => setData('salesperson_id', val)}
                                            options={representatives}
                                            hasError={Boolean(getFieldError(errors, 'salesperson_id'))}
                                        />
                                    </FormField>
                                )}
                                {essentialCompanion}
                                {isRentalDocument && (
                                    <>
                                        <FormField label="Início" htmlFor="start_date" span={3} error={getFieldError(errors, 'start_date')}>
                                            <TextInput type="date" id="start_date" className="block w-full" value={data.start_date ?? ''} onChange={(e) => setData('start_date', e.target.value)} />
                                        </FormField>
                                        <FormField label="Fim" htmlFor="end_date" span={3} error={getFieldError(errors, 'end_date')}>
                                            <TextInput type="date" id="end_date" className="block w-full" value={data.end_date ?? ''} onChange={(e) => setData('end_date', e.target.value)} />
                                        </FormField>
                                    </>
                                )}
                            </FormGrid>
                        </div>
                    </FormSection>

                    {middleSections}

                    {isPurchase && !fiscalReadOnly && (
                        <FormSection
                            title="NF-e"
                            icon="file-invoice"
                            defaultOpen={false}
                            description="Opcional para compras digitadas manualmente."
                        >
                            <PurchaseFiscalHeaderFields data={data} setData={setData} errors={errors} />
                        </FormSection>
                    )}

                    {isPurchase && fiscalReadOnly && fiscalDocument && (
                        <FormSection
                            title="Documento fiscal"
                            icon="file-invoice"
                            defaultOpen={false}
                            description="Dados vindos do XML — somente leitura."
                        >
                            <dl className="grid gap-3 sm:grid-cols-2 text-sm">
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500">Número / Série</dt>
                                    <dd className="mt-0.5 font-medium">
                                        {fiscalDocument.number ?? '—'} / {fiscalDocument.series ?? '—'}
                                    </dd>
                                </div>
                                <div className="sm:col-span-2">
                                    <dt className="text-xs uppercase tracking-wide text-gray-500">Chave de acesso</dt>
                                    <dd className="mt-0.5 break-all font-mono text-xs text-gray-700 dark:text-gray-300">
                                        {fiscalDocument.access_key ?? '—'}
                                    </dd>
                                </div>
                            </dl>
                            <button
                                type="button"
                                className="mt-4 text-sm font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                                onClick={() => setShowXmlFiscalDetail((open) => !open)}
                            >
                                {showXmlFiscalDetail ? 'Ocultar detalhamento NF-e' : 'Ver detalhamento NF-e'}
                            </button>
                            {showXmlFiscalDetail && (
                                <div className="mt-4 border-t border-gray-100 pt-4 dark:border-gray-800">
                                    <PurchaseFiscalSummary
                                        purchase={{
                                            issue_date: data.issue_date,
                                            metadata: {
                                                nfe_access_key: fiscalDocument.access_key,
                                                nfe_number: fiscalDocument.number,
                                                nfe_series: fiscalDocument.series,
                                                tax_summary: purchaseTaxSummary,
                                                purchase_order_ref: fiscalDocument.metadata?.purchase_order_ref,
                                                carrier_name: fiscalDocument.metadata?.carrier_name,
                                                tax_amount: data.tax_amount,
                                            },
                                        }}
                                        fiscalDocument={fiscalDocument}
                                        embedded
                                        hidePayments
                                    />
                                </div>
                            )}
                        </FormSection>
                    )}

                    <FormSection
                        title={documentType === 'service_order' ? 'Serviços e peças' : 'Itens'}
                        icon="box"
                        dataTourSection="itens"
                        description={isPurchase
                            ? (fiscalReadOnly
                                ? 'Produtos importados do XML.'
                                : 'Informe produto, quantidade e preço. Use o ícone de recibo para impostos.')
                            : isQuotation
                                ? 'Escolha o destino de cada item conforme o cadastro do produto. A conversão gera pedido de venda e/ou locação automaticamente.'
                                : documentType === 'service_order'
                                    ? 'O serviço executado e, se precisar, as peças. Dá para abrir a O.S. sem item.'
                                    : 'Quantidade × preço. O total à direita atualiza na hora.'}
                        collapsible={false}
                    >
                        <div className={documentType === 'service_order' && !isPurchase ? 'flex flex-col' : 'contents'}>
                        {isPurchase ? (
                            <PurchaseItemsTable
                                items={productItems}
                                catalog={productCatalog}
                                fiscalItems={fiscalReadOnly ? (fiscalDocument?.items ?? []) : []}
                                cfopCodes={cfopCodes}
                                taxSituationCodes={taxSituationCodes}
                                errors={errors}
                                readOnly={fiscalReadOnly}
                                showStock={!fiscalReadOnly}
                                warehouseId={data.warehouse_id}
                                stockPositions={stockPositions}
                                onAdd={fiscalReadOnly ? undefined : addProductItem}
                                onRemove={fiscalReadOnly ? undefined : removeProductItem}
                                onChange={(nextProductItems) => updateItems(mergeItems(nextProductItems, serviceItems))}
                                onProductChange={(index, val) => {
                                    const selected = productCatalog.find((entry) => String(entry.id) === String(val));
                                    const nextProductItems = patchItemList(productItems, index, {
                                        product_id: val,
                                        unit_price: resolveUnitPrice(val, productCatalog),
                                        description: selected?.name || productItems[index].description || '',
                                        fiscal: mergeFiscalOnProductChange(productItems[index].fiscal, selected),
                                    });
                                    updateItems(mergeItems(nextProductItems, serviceItems));
                                }}
                            />
                        ) : (
                            <div className={documentType === 'service_order' ? 'order-2 mt-6' : ''}>
                            <ItemTable
                                title={documentType === 'service_order' ? 'Peças' : 'Produtos'}
                                items={productItems}
                                catalog={productCatalog}
                                relationKey="product"
                                entityLabel={documentType === 'service_order' ? 'Peça' : 'Produto'}
                                errors={errors}
                                indexOffset={0}
                                addLabel={documentType === 'service_order' ? 'Adicionar peça' : 'Adicionar produto'}
                                emptyLabel={documentType === 'service_order' ? 'Nenhuma peça' : 'Nenhum produto'}
                                showStock
                                showIntent={isQuotation}
                                warehouseId={data.warehouse_id}
                                stockPositions={stockPositions}
                                documentType={documentType}
                                onAdd={addProductItem}
                                onRemove={removeProductItem}
                                onProductChange={(index, val) => {
                                    const nextProductItems = applyCatalogChange(productItems, index, val, productCatalog);
                                    const merged = mergeItems(nextProductItems, serviceItems);
                                    updateItems(merged);
                                    notifyContextChange({ items: merged });
                                }}
                                onChange={(index, field, value) => {
                                    if (field === 'commercial_intent') {
                                        const nextProductItems = patchItemList(productItems, index, {
                                            commercial_intent: value,
                                            unit_price: resolveUnitPrice(
                                                productItems[index].product_id,
                                                productCatalog,
                                                value,
                                            ),
                                        });
                                        updateItems(mergeItems(nextProductItems, serviceItems));
                                        return;
                                    }

                                    if (field === 'asset_id') {
                                        // QA2-COM-044: o bem da frota é uma unidade; sem bem, a linha volta ao estoque de venda.
                                        updateItems(mergeItems(patchItemList(productItems, index, {
                                            asset_id: value || '',
                                            ...(value ? { quantity: 1 } : {}),
                                        }), serviceItems));
                                        return;
                                    }

                                    updateItems(mergeItems(patchItemList(productItems, index, { [field]: value }), serviceItems));
                                }}
                            />
                            </div>
                        )}
                        <div className={documentType === 'service_order' ? 'order-1' : 'mt-6'}>
                            <ItemTable
                                title="Serviços"
                                items={serviceItems}
                                catalog={serviceCatalog}
                                relationKey="serviceProduct"
                                entityLabel="Serviço"
                                errors={errors}
                                indexOffset={productItems.length}
                                addLabel="Adicionar serviço"
                                emptyLabel="Nenhum serviço"
                                onAdd={addServiceItem}
                                onRemove={removeServiceItem}
                                onProductChange={(index, val) => updateItems(mergeItems(productItems, applyCatalogChange(serviceItems, index, val, serviceCatalog)))}
                                onChange={(index, field, value) => updateItems(mergeItems(productItems, patchItemList(serviceItems, index, { [field]: value })))}
                            />
                        </div>
                        </div>
                        {isQuotation && quotationBreakdown && (quotationBreakdown.sale + quotationBreakdown.rental + quotationBreakdown.service) > 0 && (
                            <div className="mt-6 grid gap-3 sm:grid-cols-2">
                                <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm dark:border-sky-900 dark:bg-sky-950/40">
                                    <p className="font-medium text-sky-900 dark:text-sky-100">Pedido de venda</p>
                                    <p className="mt-1 text-sky-800 dark:text-sky-200">
                                        {formatItemCount(quotationBreakdown.sale + quotationBreakdown.service)} · {formatMoney(quotationBreakdown.saleTotal)}
                                    </p>
                                </div>
                                <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                                    <p className="font-medium text-amber-900 dark:text-amber-100">Locação</p>
                                    <p className="mt-1 text-amber-800 dark:text-amber-200">
                                        {formatItemCount(quotationBreakdown.rental)} · {formatMoney(quotationBreakdown.rentalTotal)}
                                    </p>
                                </div>
                            </div>
                        )}
                    </FormSection>

                    {afterItemsSections}

                    {detailSections}

                    {showPaymentSection && (
                        <FormDetailSection
                            title={isQuotation ? 'Pagamento da venda' : 'Pagamento'}
                            icon="credit-card"
                            dataTourSection="financeiro"
                            persistKey={`commercial:${documentType}:payment`}
                            errors={errors}
                            fields={['payment_method_id', 'payment_method', 'payment_terms', 'installments_count', 'payments']}
                            description={isQuotation ? 'Opcional no orçamento. Na conversão a forma de pagamento da venda passa a ser obrigatória.' : undefined}
                            summary={[
                                optionLabel(paymentMethods, data.payment_method_id || data.payment_method),
                                data.payment_terms === 'installments'
                                    ? `Parcelado em ${data.installments_count || 2}x`
                                    : 'À vista',
                            ]}
                        >
                            <FormGrid>
                                <FormField label="Forma de pagamento" htmlFor="payment_method_id" span={6} error={getFieldError(errors, 'payment_method_id') ?? getFieldError(errors, 'payment_method')}>
                                    <EntityRelationField
                                        relationKey="paymentMethod"
                                        id="payment_method_id"
                                        value={data.payment_method_id || data.payment_method || ''}
                                        onChange={handlePaymentMethodChange}
                                        options={paymentMethods}
                                        allowEmpty
                                        hasError={Boolean(getFieldError(errors, 'payment_method_id') ?? getFieldError(errors, 'payment_method'))}
                                    />
                                </FormField>
                                <FormField label="Condição" htmlFor="payment_terms" span={3} error={getFieldError(errors, 'payment_terms')}>
                                    <Select id="payment_terms" value={data.payment_terms ?? 'cash'} onChange={(e) => setData('payment_terms', e.target.value)}>
                                        <option value="cash">À vista</option>
                                        <option value="installments">Parcelado</option>
                                    </Select>
                                </FormField>
                                {data.payment_terms === 'installments' && (
                                    <FormField label="Parcelas" htmlFor="installments_count" span={3} error={getFieldError(errors, 'installments_count')}>
                                        <TextInput type="number" id="installments_count" min="2" className="block w-full" value={data.installments_count ?? 2} onChange={(e) => setData('installments_count', e.target.value)} />
                                    </FormField>
                                )}
                            </FormGrid>
                            {isPurchase && data.payment_terms === 'installments' && (
                                <div className="mt-4">
                                    <PurchaseInstallmentsEditor
                                        payments={data.payments ?? []}
                                        paymentMethods={paymentMethods}
                                        errors={errors}
                                        onChange={(payments) => setData('payments', payments)}
                                    />
                                </div>
                            )}
                        </FormDetailSection>
                    )}

                    {isQuotation && hasRentalItems && (
                        <QuotationRentalFields
                            data={data}
                            setData={setData}
                            errors={errors}
                            paymentMethods={paymentMethods}
                            costCenters={costCenters}
                            chartOfAccounts={chartOfAccounts}
                        />
                    )}

                    <FormDetailSection
                        title={isPurchaseFlow ? 'Transporte e recebimento' : 'Transporte e entrega'}
                        icon="truck"
                        dataTourSection="entrega"
                        persistKey={`commercial:${documentType}:delivery`}
                        errors={errors}
                        fields={['due_at', 'carrier_id', 'delivery_address', 'inform_delivery_address']}
                        description="Transportadora e endereço. O frete é informado no resumo."
                        summary={[
                            documentType === 'sale' && data.due_at ? { label: 'Prazo', value: formatDateTime(data.due_at) } : null,
                            { label: 'Transportadora', value: optionLabel(carriers, data.carrier_id) },
                            data.inform_delivery_address && data.delivery_address ? 'Endereço informado' : null,
                        ]}
                    >
                        <FormGrid>
                            {documentType === 'sale' && (
                                <FormField label="Prazo de entrega" htmlFor="due_at" span={4} error={getFieldError(errors, 'due_at')}>
                                    <TextInput type="datetime-local" id="due_at" className="block w-full" value={data.due_at ?? ''} onChange={(e) => setData('due_at', e.target.value)} hasError={Boolean(getFieldError(errors, 'due_at'))} />
                                </FormField>
                            )}
                            <FormField label="Transportadora" htmlFor="carrier_id" span={12} error={getFieldError(errors, 'carrier_id')}>
                                <EntityRelationField
                                    relationKey="carrier"
                                    id="carrier_id"
                                    value={data.carrier_id ?? ''}
                                    onChange={(val) => setData('carrier_id', val)}
                                    options={carriers}
                                    allowEmpty
                                    numericValue
                                />
                            </FormField>
                            <div className={fieldSpanClass(12)}>
                                <ToggleSwitch
                                    label="Informar endereço de entrega"
                                    checked={Boolean(data.inform_delivery_address)}
                                    onChange={(checked) => setData('inform_delivery_address', checked)}
                                />
                            </div>
                            {Boolean(data.inform_delivery_address) && (
                                <FormField label="Endereço de entrega" span={12} error={getFieldError(errors, 'delivery_address')}>
                                    <textarea rows={3} value={data.delivery_address ?? ''} onChange={(e) => setData('delivery_address', e.target.value)} className={textareaClasses} />
                                </FormField>
                            )}
                        </FormGrid>
                    </FormDetailSection>

                    {showCommercialDetails && (
                        <FormDetailSection
                            title={isPurchaseFlow ? 'Prazos' : 'Comercial'}
                            icon={isPurchaseFlow ? 'calendar-days' : 'handshake'}
                            dataTourSection="comercial"
                            persistKey={`commercial:${documentType}:commercial`}
                            errors={errors}
                            fields={['sales_channel_id', 'cost_center_id', 'valid_until', 'salesperson_id']}
                            summary={[
                                !showSalespersonInMain && !isPurchaseFlow ? { label: 'Vendedor', value: salespersonName } : null,
                                !isPurchaseFlow ? { label: 'Canal', value: salesChannelName } : null,
                                documentType === 'sale' ? { label: 'Centro de custo', value: optionLabel(costCenters, data.cost_center_id) } : null,
                                showValidUntil ? { label: isPurchaseQuote ? 'Recebimento até' : 'Validade', value: data.valid_until ? formatDate(data.valid_until) : null } : null,
                            ]}
                        >
                            <FormGrid>
                                {!showSalespersonInMain && !isPurchaseFlow && (
                                    <FormField label="Vendedor" htmlFor="salesperson_id" span={6} error={getFieldError(errors, 'salesperson_id')}>
                                        <SalespersonField
                                            value={data.salesperson_id ?? ''}
                                            onChange={(val) => setData('salesperson_id', val)}
                                            options={representatives}
                                            hasError={Boolean(getFieldError(errors, 'salesperson_id'))}
                                        />
                                    </FormField>
                                )}
                                {!isPurchaseFlow && (
                                    <FormField label="Canal de venda" htmlFor="sales_channel_id" span={6} error={getFieldError(errors, 'sales_channel_id')}>
                                        <EntityRelationField
                                            relationKey="salesChannel"
                                            id="sales_channel_id"
                                            value={data.sales_channel_id ?? ''}
                                            onChange={(val) => setData('sales_channel_id', val || '')}
                                            options={salesChannels}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(errors, 'sales_channel_id'))}
                                        />
                                    </FormField>
                                )}
                                {documentType === 'sale' && (
                                    <FormField label="Centro de custo" htmlFor="cost_center_id" span={6} error={getFieldError(errors, 'cost_center_id')}>
                                        <EntityRelationField
                                            relationKey="costCenter"
                                            id="cost_center_id"
                                            value={data.cost_center_id ?? ''}
                                            onChange={(val) => setData('cost_center_id', val || '')}
                                            options={costCenters}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(errors, 'cost_center_id'))}
                                        />
                                    </FormField>
                                )}
                                {showValidUntil && (
                                    <FormField label={isPurchaseQuote ? 'Prazo de recebimento' : 'Validade'} htmlFor="valid_until" span={6} error={getFieldError(errors, 'valid_until')}>
                                        <TextInput type="date" id="valid_until" className="block w-full" value={data.valid_until ?? ''} onChange={(e) => setData('valid_until', e.target.value)} />
                                    </FormField>
                                )}
                            </FormGrid>
                        </FormDetailSection>
                    )}

                    {documentType !== 'service_order' && !isPurchaseFlow && (
                        <FormDetailSection
                            title="Compra pública"
                            icon="landmark"
                            persistKey={`commercial:${documentType}:public`}
                            errors={errors}
                            fields={['commitment_number', 'public_contract_number', 'public_process_number', 'purchase_order_number']}
                            description="Empenho e dados da administração pública (RN-FAT-44)."
                            emptySummary="Só para vendas a órgãos públicos"
                            summary={[
                                { label: 'Empenho', value: data.commitment_number },
                                { label: 'Contrato', value: data.public_contract_number },
                            ]}
                        >
                            <PublicPurchaseFields data={data} setData={setData} errors={errors} />
                        </FormDetailSection>
                    )}

                    {issueDetailSection}

                    <FormDetailSection
                        title="Observações"
                        icon="comment"
                        dataTourSection="observacoes"
                        persistKey={`commercial:${documentType}:notes`}
                        errors={errors}
                        fields={['intro_text', 'notes', 'internal_notes']}
                        summary={[
                            data.intro_text ? 'Condições comerciais' : null,
                            data.notes ? 'Para o cliente' : null,
                            data.internal_notes ? 'Internas' : null,
                        ]}
                    >
                        <div className="space-y-4">
                            <FormField label="Introdução / condições comerciais" span={12} error={getFieldError(errors, 'intro_text')}>
                                <textarea rows={3} value={data.intro_text ?? ''} onChange={(e) => setData('intro_text', e.target.value)} className={textareaClasses} />
                            </FormField>
                            <FormField label="Visíveis ao cliente" htmlFor="notes" span={12} error={getFieldError(errors, 'notes')}>
                                <textarea id="notes" rows={3} value={data.notes ?? ''} onChange={(e) => setData('notes', e.target.value)} className={textareaClasses} />
                            </FormField>
                            <FormField label="Internas" htmlFor="internal_notes" hint="Não aparecem no documento enviado ao cliente." span={12} error={getFieldError(errors, 'internal_notes')}>
                                <textarea id="internal_notes" rows={3} value={data.internal_notes ?? ''} onChange={(e) => setData('internal_notes', e.target.value)} className={textareaClasses} />
                            </FormField>
                        </div>
                    </FormDetailSection>

                    <FormDetailSection
                        title="Anexos"
                        icon="paperclip"
                        persistKey={`commercial:${documentType}:attachments`}
                        summary={attachments.length > 0 ? `${attachments.length} ${attachments.length === 1 ? 'anexo' : 'anexos'}` : []}
                        emptySummary={documentId ? 'Nenhum anexo' : 'Disponível depois de salvar'}
                    >
                        <AttachmentManager
                            attachments={attachments}
                            storeRoute="commercial.documents.attachments.store"
                            storeParams={documentId}
                            collection="documents"
                            accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip,image/*"
                            disabled={!documentId}
                            disabledMessage={`Salve ${attachmentSaveLabel(documentType, isPurchaseFlow)} para enviar anexos.`}
                            emptyMessage="Nenhum anexo enviado."
                        />
                    </FormDetailSection>
                </div>

                <aside className="hidden lg:sticky lg:top-0 lg:block">{summary}</aside>
            </div>

            <FormActions
                formId={formId}
                processing={processing}
                submitLabel={submitLabel}
                onCancel={onCancel}
                cancelHref={cancelHref}
            />
        </form>
    );
}

function SalespersonField({ value, onChange, options, hasError }) {
    const { openCreate, openEdit } = useRelationModal();
    const [created, setCreated] = useState([]);

    const remember = (record) => {
        if (!record?.id) {
            return;
        }

        setCreated((current) => {
            const without = current.filter((person) => String(person.id) !== String(record.id));

            return [...without, record];
        });
    };

    return (
        <PersonPicker
            value={value}
            onChange={onChange}
            options={options}
            extraPeople={created}
            allowEmpty
            hasError={hasError}
            placeholder="Selecionar vendedor"
            emptyLabel="Sem vendedor"
            searchPlaceholder="Buscar por nome ou documento"
            createLabel="Cadastrar vendedor"
            onCreate={() => openCreate('representative', {
                optionsProp: 'representatives',
                onSaved: (id, record) => {
                    remember(record);
                    onChange(id);
                },
            })}
            onEdit={value
                ? () => openEdit('representative', value, {
                    optionsProp: 'representatives',
                    onSaved: (id, record) => {
                        remember(record);
                        onChange(id);
                    },
                })
                : undefined}
        />
    );
}

function OrderSummary({
    partnerName,
    salespersonName,
    salesChannelName,
    lines,
    subtotal,
    discount,
    discountError = null,
    freight,
    taxAmount = null,
    includeTaxesInTotal = false,
    purchaseTaxHighlights = null,
    onTaxAmountChange,
    onIncludeTaxesChange,
    total,
    onDiscountChange,
    onFreightChange,
}) {
    return (
        <div className="lg:rounded-xl lg:border lg:border-gray-200 lg:bg-white lg:shadow-sm dark:lg:border-gray-700 dark:lg:bg-gray-900">
            <div className="hidden border-b border-gray-100 px-4 py-3 lg:block dark:border-gray-800">
                <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Resumo</p>
                <p className="mt-0.5 truncate text-sm font-medium text-gray-800 dark:text-gray-100">
                    {partnerName || 'Selecione o parceiro'}
                </p>
                {salespersonName ? (
                    <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">Vendedor: {salespersonName}</p>
                ) : null}
                {salesChannelName ? (
                    <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">Canal: {salesChannelName}</p>
                ) : null}
            </div>

            <ul className="max-h-48 space-y-2 overflow-y-auto px-4 py-3">
                {lines.length === 0 ? (
                    <li className="text-sm text-gray-400">Nenhum item ainda</li>
                ) : (
                    lines.map((line, index) => (
                        <li key={`${line.name}-${index}`} className="flex items-start justify-between gap-3 text-sm">
                            <span className="min-w-0 truncate text-gray-600 dark:text-gray-300">{line.name}</span>
                            <span className="shrink-0 tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(line.amount)}</span>
                        </li>
                    ))
                )}
            </ul>

            <div className="space-y-2.5 border-t border-gray-100 px-4 py-3 text-sm dark:border-gray-800">
                <div className="flex justify-between text-gray-500 dark:text-gray-400">
                    <span>Subtotal</span>
                    <span className="tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(subtotal)}</span>
                </div>
                <div className="flex items-center justify-between gap-3">
                    <span className="text-gray-500 dark:text-gray-400">Desconto</span>
                    <div className="w-32">
                        <CurrencyInput
                            className="block w-full"
                            value={discount}
                            onChange={(e) => onDiscountChange(e.target.value)}
                            aria-label="Desconto"
                            aria-invalid={discountError ? true : undefined}
                            hasError={Boolean(discountError)}
                        />
                    </div>
                </div>
                {discountError ? (
                    <p className="text-xs text-red-600 dark:text-red-400" role="alert" data-testid="summary-discount-error">{discountError}</p>
                ) : null}
                <div className="flex items-center justify-between gap-3">
                    <span className="text-gray-500 dark:text-gray-400">Frete</span>
                    <div className="w-32">
                        <CurrencyInput className="block w-full" value={freight} onChange={(e) => onFreightChange(e.target.value)} aria-label="Frete" />
                    </div>
                </div>
                {taxAmount != null && purchaseTaxHighlights == null && (
                    <>
                        <div className="flex items-center justify-between gap-3">
                            <span className="text-gray-500 dark:text-gray-400">Impostos</span>
                            <div className="w-32">
                                <CurrencyInput
                                    className="block w-full"
                                    value={taxAmount}
                                    onChange={(e) => onTaxAmountChange?.(e.target.value)}
                                    aria-label="Impostos"
                                />
                            </div>
                        </div>
                        <label className="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                            <input
                                type="checkbox"
                                checked={includeTaxesInTotal}
                                onChange={(e) => onIncludeTaxesChange?.(e.target.checked)}
                            />
                            Somar impostos ao total
                        </label>
                    </>
                )}
                {purchaseTaxHighlights != null && purchaseTaxHighlights.length > 0 && (
                    <div className="space-y-1.5 border-t border-gray-100 pt-2 dark:border-gray-800">
                        {purchaseTaxHighlights.map((line) => (
                            <div key={line.key} className="flex justify-between gap-3 text-xs">
                                <span className="text-gray-500 dark:text-gray-400">{line.label}</span>
                                <span className="shrink-0 tabular-nums text-gray-700 dark:text-gray-200">
                                    {formatMoney(line.value)}
                                </span>
                            </div>
                        ))}
                        <label className="mt-2 flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                            <input
                                type="checkbox"
                                checked={includeTaxesInTotal}
                                onChange={(e) => onIncludeTaxesChange?.(e.target.checked)}
                            />
                            Somar impostos ao total
                        </label>
                    </div>
                )}
            </div>

            <div className="flex items-baseline justify-between border-t border-gray-200 px-4 py-3 dark:border-gray-700">
                <span className="text-sm font-medium text-gray-700 dark:text-gray-200">Total</span>
                <span className="text-xl font-semibold tabular-nums text-gray-900 dark:text-white">{formatMoney(total)}</span>
            </div>
        </div>
    );
}

function ItemTable({
    title,
    items,
    catalog,
    relationKey,
    entityLabel,
    errors,
    indexOffset,
    addLabel,
    emptyLabel,
    showStock = false,
    showIntent = false,
    warehouseId = '',
    stockPositions = {},
    documentType = 'quotation',
    onAdd,
    onRemove,
    onProductChange,
    onChange,
}) {
    const renderStockCell = (item) => {
        const product = catalog.find((entry) => String(entry.id) === String(item.product_id));

        if (!productTracksPhysicalStock(product)) {
            return <span className="text-xs text-gray-400">—</span>;
        }

        if (!warehouseId) {
            return <span className="text-xs text-gray-400">Selecione depósito</span>;
        }

        const position = stockPositions[item.product_id];

        if (!position) {
            return <span className="text-xs tabular-nums text-gray-600 dark:text-gray-300">0</span>;
        }

        if (position.kind === 'hybrid' || isHybridProduct(product)) {
            const saleAvailable = position.sale?.available ?? 0;
            const rentalAvailable = position.rental?.available ?? 0;

            if (documentType === 'rental') {
                return (
                    <span className={`text-xs tabular-nums ${position.below_min ? 'font-medium text-amber-600 dark:text-amber-400' : 'text-gray-600 dark:text-gray-300'}`}>
                        Loc: {formatStockValue(rentalAvailable)}
                    </span>
                );
            }

            if (documentType === 'sale' || item.commercial_intent === 'sale') {
                return (
                    <span className={`text-xs tabular-nums ${position.below_min ? 'font-medium text-amber-600 dark:text-amber-400' : 'text-gray-600 dark:text-gray-300'}`}>
                        Vnd: {formatStockValue(saleAvailable)}
                    </span>
                );
            }

            if (item.commercial_intent === 'rental') {
                return (
                    <span className={`text-xs tabular-nums ${position.below_min ? 'font-medium text-amber-600 dark:text-amber-400' : 'text-gray-600 dark:text-gray-300'}`}>
                        Loc: {formatStockValue(rentalAvailable)}
                    </span>
                );
            }

            return (
                <span className={`text-xs tabular-nums ${position.below_min ? 'font-medium text-amber-600 dark:text-amber-400' : 'text-gray-600 dark:text-gray-300'}`}>
                    Vnd: {formatStockValue(saleAvailable)} · Loc: {formatStockValue(rentalAvailable)}
                </span>
            );
        }

        return (
            <span className={`text-xs tabular-nums ${position.below_min ? 'font-medium text-amber-600 dark:text-amber-400' : 'text-gray-600 dark:text-gray-300'}`}>
                {formatStockValue(position.available)}
                {position.below_min ? ' ↓' : ''}
            </span>
        );
    };

    return (
        <div>
            <div className="mb-3 flex items-center justify-between">
                <h3 className="text-sm font-medium text-gray-700 dark:text-gray-200">{title}</h3>
                <SecondaryButton type="button" icon="plus" onClick={onAdd}>{addLabel}</SecondaryButton>
            </div>

            {/* QA2-X-024: o erro geral dos itens aparece uma vez só (na primeira tabela), não sob "Serviços". */}
            {indexOffset === 0 && getFieldError(errors, 'items') ? (
                <p role="alert" data-field-error="true" className="mb-2 text-sm text-red-600 dark:text-red-400">{getFieldError(errors, 'items')}</p>
            ) : null}

            {items.length === 0 ? (
                <p className="rounded-lg border border-dashed border-gray-200 px-3 py-6 text-center text-sm text-gray-400 dark:border-gray-700">
                    {emptyLabel}
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-200 text-left text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700">
                                <th className="min-w-[16rem] py-2 pr-3">{entityLabel}</th>
                                {showIntent ? <th className="w-32 py-2 pr-3">Destino</th> : null}
                                {showStock ? <th className="w-28 py-2 pr-3">Estoque</th> : null}
                                <th className="w-24 py-2 pr-3 text-right">Qtd</th>
                                <th className="w-32 py-2 pr-3 text-right">Preço</th>
                                <th className="w-28 py-2 pr-3 text-right">Total</th>
                                <th className="w-10 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((item, index) => (
                                <tr
                                    key={`${relationKey}-${index}`}
                                    className="border-b border-gray-100 last:border-0 dark:border-gray-800"
                                >
                                    <td className="py-2.5 pr-3 align-middle">
                                        <EntityRelationField
                                            relationKey={relationKey}
                                            value={item.product_id}
                                            onChange={(val) => onProductChange(index, val)}
                                            options={catalog}
                                            allowEmpty
                                            placeholder={relationKey === 'serviceProduct' ? 'Buscar serviço…' : 'Buscar produto…'}
                                            numericValue
                                            hasError={Boolean(getFieldError(errors, `items.${indexOffset + index}.product_id`))}
                                        />
                                        {getFieldError(errors, `items.${indexOffset + index}.product_id`) ? (
                                            <p role="alert" className="mt-1 text-sm text-red-600 dark:text-red-400">
                                                {getFieldError(errors, `items.${indexOffset + index}.product_id`)}
                                            </p>
                                        ) : null}
                                        {documentType === 'sale' ? (
                                            <FleetAssetSelect
                                                item={item}
                                                assets={stockPositions[item.product_id]?.fleet_assets ?? []}
                                                error={getFieldError(errors, `items.${indexOffset + index}.asset_id`)}
                                                onChange={(value) => onChange(index, 'asset_id', value)}
                                            />
                                        ) : null}
                                    </td>
                                    {showIntent ? (
                                        <td className="py-2.5 pr-3 align-middle">
                                            <IntentSelect
                                                item={item}
                                                product={catalog.find((entry) => String(entry.id) === String(item.product_id))}
                                                onChange={(value) => onChange(index, 'commercial_intent', value)}
                                            />
                                        </td>
                                    ) : null}
                                    {showStock ? (
                                        <td className="whitespace-nowrap py-2.5 pr-3 align-middle">
                                            {renderStockCell(item)}
                                        </td>
                                    ) : null}
                                    <td className="py-2.5 pr-3 align-middle text-right">
                                        <TextInput
                                            type="number"
                                            min="0.0001"
                                            step="0.0001"
                                            className="ml-auto block w-20 text-right"
                                            value={item.quantity}
                                            aria-label="Quantidade"
                                            disabled={Boolean(item.asset_id)}
                                            hasError={Boolean(getFieldError(errors, `items.${indexOffset + index}.quantity`))}
                                            onChange={(e) => onChange(index, 'quantity', e.target.value)}
                                        />
                                        {/* QA2-X-012: unidade inteira recusa quantidade fracionada; a mensagem fica na linha. */}
                                        {getFieldError(errors, `items.${indexOffset + index}.quantity`) ? (
                                            <p role="alert" data-item-quantity-error="true" className="mt-1 max-w-[12rem] text-left text-xs text-red-600 dark:text-red-400">
                                                {getFieldError(errors, `items.${indexOffset + index}.quantity`)}
                                            </p>
                                        ) : null}
                                    </td>
                                    <td className="py-2.5 pr-3 align-middle text-right">
                                        <CurrencyInput
                                            className="ml-auto block w-28 text-right"
                                            value={item.unit_price}
                                            aria-label="Preço unitário"
                                            onChange={(e) => onChange(index, 'unit_price', e.target.value)}
                                        />
                                    </td>
                                    <td className="py-2.5 pr-3 align-middle text-right text-sm font-medium tabular-nums text-gray-800 dark:text-gray-100">
                                        {formatMoney(lineTotal(item))}
                                    </td>
                                    <td className="py-2.5 align-middle text-right">
                                        <button
                                            type="button"
                                            onClick={() => onRemove(index)}
                                            className="inline-flex h-9 w-8 items-center justify-center rounded-md text-gray-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                            aria-label="Remover item"
                                        >
                                            <i className="fa-solid fa-xmark" aria-hidden />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}

/**
 * QA2-COM-044: venda de produto com frota escolhe o bem que sai (quantidade 1). Sem bem, a linha sai do estoque de venda.
 */
function FleetAssetSelect({ item, assets = [], error = null, onChange }) {
    const selected = item.asset_id ? String(item.asset_id) : '';
    const options = selected && !assets.some((asset) => String(asset.id) === selected)
        ? [{ id: selected, label: 'Bem selecionado' }, ...assets]
        : assets;
    const selectedAsset = assets.find((asset) => String(asset.id) === selected) ?? null;

    if (options.length === 0) {
        return null;
    }

    return (
        <div className="mt-1.5" data-fleet-asset-select="true">
            <Select
                aria-label="Bem da frota"
                value={selected}
                onChange={(e) => onChange(e.target.value)}
                className="text-xs"
            >
                <option value="">Do estoque de venda (sem bem da frota)</option>
                {options.map((asset) => (
                    <option
                        key={asset.id}
                        value={asset.id}
                        disabled={asset.committed && String(asset.id) !== selected}
                        title={asset.commitment_message ?? undefined}
                    >
                        Bem da frota: {asset.label}{asset.committed ? ' — comprometido com locação' : ''}
                    </option>
                ))}
            </Select>
            {/* QA2-X-024: a recusa da venda do bem aparece na linha (e o formulário rola até ela). */}
            {error ? <p role="alert" data-field-error="true" className="mt-1 text-xs text-red-600 dark:text-red-400">{error}</p> : null}
            {!error && selectedAsset?.committed ? (
                <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">{selectedAsset.commitment_message}</p>
            ) : null}
        </div>
    );
}

function IntentSelect({ item, product, onChange }) {
    const allowed = productCommercialIntents(product);
    const value = resolveCommercialIntent(item, product);

    if (allowed.length <= 1) {
        return (
            <span className="inline-flex rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                {commercialItemIntentLabels[value] ?? 'Venda'}
            </span>
        );
    }

    return (
        <Select
            value={value}
            onChange={(e) => onChange(e.target.value)}
            aria-label="Destino comercial"
            className="min-w-[7.5rem]"
        >
            {allowed.map((intent) => (
                <option key={intent} value={intent}>
                    {commercialItemIntentLabels[intent]}
                </option>
            ))}
        </Select>
    );
}

const emptyItem = (_catalog, isService = false) => ({
    product_id: '',
    description: '',
    quantity: 1,
    unit_price: 0,
    is_service: isService,
    commercial_intent: isService ? 'service' : 'sale',
});

export function defaultCommercialDocumentFormData(type = 'quotation') {
    return {
        partner_id: '',
        branch_id: '',
        warehouse_id: '',
        price_table_id: '',
        valid_until: addCalendarDays(new Date(), 15),
        start_date: toCalendarDateInput(),
        end_date: addCalendarDays(new Date(), 30),
        salesperson_id: '',
        sales_channel_id: '',
        intro_text: '',
        carrier_id: '',
        freight_amount: '',
        inform_delivery_address: false,
        delivery_address: '',
        discount: '',
        payment_method: '',
        payment_method_id: '',
        payment_terms: 'cash',
        installments_count: 2,
        billing_next_due_date: addCalendarDays(new Date(), 30),
        invoice_generate_days_before: 5,
        billing_frequency: '1 month',
        billing_repeat_mode: 'forever',
        billing_repeat_until: '',
        billing_repeat_count: 12,
        billing_email_mode: 'none',
        generate_first_invoice: true,
        cost_center_id: '',
        due_at: '',
        chart_of_account_id: '',
        payments: [],
        tax_amount: '',
        include_taxes_in_total: false,
        notes: '',
        internal_notes: '',
        commitment_number: '',
        public_process_number: '',
        public_contract_number: '',
        purchase_order_number: '',
        coproperty_cib: '',
        labor_assignment: false,
        presencial_dispensa_licitacao: false,
        items: [],
        document_type: type,
    };
}
