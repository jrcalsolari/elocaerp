import CommercialDocumentForm, { defaultCommercialDocumentFormData } from '@/Pages/Commercial/Partials/CommercialDocumentForm';
import { formatDate, toCalendarDateInput } from '@/utils/datetime';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import {
    computeIcmsTotFromItems,
    defaultPurchaseFiscalItem,
    mapFiscalItemFromDocument,
    sumTaxAmounts,
} from '@/utils/purchaseFiscal';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

function mapPurchasePayments(metadata = {}) {
    return (metadata.payments ?? []).map((payment) => ({
        installment_number: payment.installment_number ?? '',
        due_date: payment.due_date?.slice?.(0, 10) ?? payment.due_date ?? '',
        amount: payment.amount ?? '',
        payment_method: payment.payment_method ?? '',
    }));
}

export function mapPurchaseItems(purchase, fiscalDocument, products) {
    if (!purchase?.items?.length) {
        return [];
    }

    const fiscalItems = fiscalDocument?.items ?? [];

    return purchase.items.map((item, index) => {
        const product = products.find((entry) => String(entry.id) === String(item.product_id));
        const fiscalItem = fiscalItems.find((entry) => String(entry.product_id) === String(item.product_id))
            ?? fiscalItems[index];

        return {
            product_id: item.product_id,
            quantity: item.quantity,
            unit_price: item.unit_price,
            description: item.description ?? product?.name ?? '',
            is_service: item.product?.is_service ?? false,
            fiscal: fiscalItem
                ? mapFiscalItemFromDocument(fiscalItem)
                : defaultPurchaseFiscalItem(product),
        };
    });
}

function buildPurchaseFormState({
    purchase,
    fiscalDocument,
    products,
    suppliers,
    branches,
    warehouses,
    statusOptions,
}) {
    const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];
    const defaultWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === String(mainBranch?.id))
        ?? warehouses[0];
    const defaultStatus = statusOptions.find((option) => option.is_default)?.value
        ?? 'draft';
    const supplierParty = purchase?.parties?.find((party) => party.role === 'supplier');

    return {
        ...defaultCommercialDocumentFormData('purchase_order'),
        branch_id: purchase?.branch_id ?? mainBranch?.id ?? branches[0]?.id ?? '',
        warehouse_id: purchase?.warehouse_id ?? defaultWarehouse?.id ?? '',
        issue_date: purchase?.issue_date?.slice?.(0, 10) ?? toCalendarDateInput(),
        partner_id: supplierParty?.partner_id ?? suppliers[0]?.id ?? '',
        status: purchase?.status ?? defaultStatus,
        discount: purchase?.discount ?? '',
        freight_amount: purchase?.freight_amount ?? '',
        carrier_id: purchase?.metadata?.carrier_id ?? '',
        payment_method: purchase?.metadata?.payment_method ?? '',
        payment_terms: purchase?.metadata?.payment_terms ?? 'cash',
        installments_count: purchase?.metadata?.installments_count ?? 2,
        payments: mapPurchasePayments(purchase?.metadata),
        tax_amount: purchase?.metadata?.tax_amount ?? '',
        include_taxes_in_total: purchase?.metadata?.include_taxes_in_total ?? false,
        tax_summary: purchase?.metadata?.tax_summary ?? fiscalDocument?.tax_snapshot?.icms_tot ?? {},
        nfe_number: purchase?.metadata?.nfe_number ?? fiscalDocument?.number ?? '',
        nfe_series: purchase?.metadata?.nfe_series ?? fiscalDocument?.series ?? '',
        nfe_access_key: purchase?.metadata?.nfe_access_key ?? fiscalDocument?.access_key ?? '',
        notes: purchase?.notes ?? '',
        internal_notes: purchase?.internal_notes ?? '',
        items: mapPurchaseItems(purchase, fiscalDocument, products),
    };
}

export function PurchaseCreateForm({
    suppliers,
    products,
    serviceProducts,
    paymentMethods,
    carriers,
    branches,
    warehouses = [],
    statusOptions = [],
    cfopCodes = [],
    taxSituationCodes = {},
    sequencePreview = '',
    purchase = null,
    fiscalDocument = null,
    onCancel,
    cancelHref,
}) {
    const fiscalReadOnly = purchase?.metadata?.import_source === 'xml';

    const initialState = useMemo(
        () => buildPurchaseFormState({
            purchase,
            fiscalDocument,
            products,
            suppliers,
            branches,
            warehouses,
            statusOptions,
        }),
        [purchase, fiscalDocument, products, suppliers, branches, warehouses, statusOptions],
    );

    const { data, setData, post, put, processing, errors } = useForm(initialState);

    useEffect(() => {
        if (!purchase?.id) {
            return;
        }

        setData(buildPurchaseFormState({
            purchase,
            fiscalDocument,
            products,
            suppliers,
            branches,
            warehouses,
            statusOptions,
        }));
    }, [purchase?.id, fiscalDocument?.id, products, suppliers, branches, warehouses, statusOptions]);

    const filteredProducts = useMemo(() => {
        if (!data.partner_id) {
            return products;
        }

        return products.filter((product) =>
            !product.suppliers?.length
            || product.suppliers.some((entry) => String(entry.partner_id) === String(data.partner_id)),
        );
    }, [products, data.partner_id]);

    const syncDerivedTaxes = (nextItems, patch = {}) => {
        const merged = { ...data, items: nextItems, ...patch };
        const productItems = nextItems.filter((item) => !item.is_service);
        const taxSummary = computeIcmsTotFromItems(productItems, {
            freight: merged.freight_amount,
            discount: merged.discount,
        });

        setData({
            ...merged,
            tax_summary: taxSummary,
            tax_amount: sumTaxAmounts(productItems),
            include_taxes_in_total: merged.include_taxes_in_total ?? true,
        });
    };

    const submit = (e) => {
        e.preventDefault();

        if (purchase?.id) {
            put(route('operation.purchases.update', purchase.id), {
                preserveScroll: true,
                onSuccess: () => onCancel?.(),
            });
            return;
        }

        post(route('operation.purchases.store'), {
            preserveScroll: true,
            onSuccess: () => onCancel?.(),
        });
    };

    const handlePartnerChange = (partnerId) => {
        const nextItems = (data.items || []).map((item) => {
            if (item.is_service || !item.product_id) {
                return item;
            }

            const product = products.find((entry) => String(entry.id) === String(item.product_id));
            const supplierLink = product?.suppliers?.find(
                (entry) => String(entry.partner_id) === String(partnerId),
            );

            return {
                ...item,
                unit_price: supplierLink?.cost_price ?? product?.cost_price ?? product?.sale_price ?? item.unit_price,
            };
        });

        syncDerivedTaxes(nextItems, { partner_id: partnerId });
    };

    const handleItemsChange = (nextItems) => {
        syncDerivedTaxes(nextItems);
    };

    const handleSummaryChange = (patch) => {
        syncDerivedTaxes(data.items, patch);
    };

    return (
        <>
            <CommercialDocumentForm
                key={purchase?.id ?? 'create'}
                data={data}
                setData={setData}
                errors={errors}
                processing={processing}
                onSubmit={submit}
                submitLabel={purchase?.id ? 'Salvar compra' : 'Registrar compra'}
                cancelHref={cancelHref}
                onCancel={onCancel}
                partners={suppliers}
                products={filteredProducts.length ? filteredProducts : products}
                serviceProducts={serviceProducts}
                paymentMethods={paymentMethods}
                carriers={carriers}
                branches={branches}
                warehouses={warehouses}
                sequencePreview={purchase?.id ? '' : sequencePreview}
                onPartnerChange={handlePartnerChange}
                documentType="purchase_order"
                documentId={purchase?.id ?? null}
                fiscalDocument={fiscalDocument}
                fiscalReadOnly={fiscalReadOnly}
                cfopCodes={cfopCodes}
                taxSituationCodes={taxSituationCodes}
                onPurchaseItemsChange={handleItemsChange}
                onPurchaseSummaryChange={handleSummaryChange}
                issueDetailSection={(
                    <FormDetailSection
                        title="Emissão e situação"
                        icon="calendar"
                        persistKey="purchase:issue"
                        errors={errors}
                        fields={['issue_date', 'status']}
                        summary={[
                            { label: 'Data', value: data.issue_date ? formatDate(data.issue_date) : null },
                            !purchase?.id ? { label: 'Situação', value: statusOptions.find((option) => option.value === data.status)?.label } : null,
                        ]}
                    >
                        <FormGrid>
                            <FormField label="Data emissão" span={4} error={errors.issue_date}>
                                <TextInput type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                            </FormField>
                            {!purchase?.id && statusOptions.length > 0 && (
                                <FormField label="Situação" span={4} error={errors.status}>
                                    <Select value={data.status} onChange={(e) => setData('status', e.target.value)}>
                                        {statusOptions.map((option) => (
                                            <option key={option.value} value={option.value}>{option.label}</option>
                                        ))}
                                    </Select>
                                </FormField>
                            )}
                        </FormGrid>
                    </FormDetailSection>
                )}
            />
        </>
    );
}
