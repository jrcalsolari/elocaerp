import EntityRelationField from '@/Components/Form/EntityRelationField';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import DropdownSelect from '@/Components/Form/DropdownSelect';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import MaskedInput from '@/Components/Form/MaskedInput';
import FormModalFooter from '@/Components/Form/FormModalFooter';
import PersonPicker from '@/Components/Form/PersonPicker';
import FormSection from '@/Components/FormSection';
import FormContextBar from '@/Components/Form/FormContextBar';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import { hasChoice, readRememberedContext, rememberContext, resolveContextDefault } from '@/hooks/useEssentialCreateMode';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { textareaClasses } from '@/config/formClasses';
import { useCepLookup } from '@/hooks/useCepLookup';
import { getFieldError, MASKS } from '@/utils/formErrors';
import { resolveInitialPartnerId } from '@/utils/commercialCreateDefaults';
import {
    defaultPriceTableId as resolveDefaultPriceTableId,
    isPriceTableValidOn,
    priceTableNotice,
    priceTableOptionsOn,
    resolveUnitPrice,
} from '@/utils/priceTable';
import {
    normalizeItemAssetIds,
    resolveAllocationModeFromItems,
} from '@/utils/rentalAssetSelection';
import { useStatusCatalog } from '@/Components/StatusBadge';
import RentalItemAssetFields from '@/Pages/Commercial/Documents/Partials/RentalItemAssetFields';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { addCalendarDays, formatDate, toCalendarDateInput } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { ACTIVE_PARTNERS_ONLY } from '@/config/entityRelations';

const OPERATION_OPTIONS = [
    { value: 'rental', label: 'Locação' },
    { value: 'comodato', label: 'Empréstimo' },
];

const INVOICE_DAYS_BEFORE_OPTIONS = [
    { value: 0, label: 'No dia do vencimento' },
    { value: 1, label: '1 dia antes do vencimento' },
    { value: 3, label: '3 dias antes do vencimento' },
    { value: 5, label: '5 dias antes do vencimento' },
    { value: 7, label: 'Uma semana antes do vencimento' },
    { value: 10, label: '10 dias antes do vencimento' },
    { value: 15, label: '15 dias antes do vencimento' },
];

const BILLING_FREQUENCY_OPTIONS = [
    { value: '1 day', label: 'A cada 1 dia' },
    { value: '7 days', label: 'A cada 7 dias' },
    { value: '15 days', label: 'A cada 15 dias' },
    { value: '20 days', label: 'A cada 20 dias' },
    { value: '1 month', label: 'A cada 30 dias' },
];

const REPEAT_MODE_OPTIONS = [
    { value: 'forever', label: 'Para sempre' },
    { value: 'until_date', label: 'Até a data' },
    { value: 'count', label: 'Algumas vezes' },
];

const EMAIL_MODE_OPTIONS = [
    { value: 'none', label: 'Não enviar e-mail' },
    { value: 'reminder_and_boleto', label: 'Enviar lembrete de pagamento e boleto' },
    { value: 'reminder_only', label: 'Enviar somente o lembrete de pagamento' },
];

const EMPTY_ADDRESS = {
    zip_code: '',
    street: '',
    number: '',
    complement: '',
    neighborhood: '',
    city: '',
    state: '',
};

const lineTotal = (item) => Number(item.quantity || 0) * Number(item.unit_price || 0);

function todayIso() {
    return toCalendarDateInput();
}

function addDaysIso(dateStr, days) {
    return addCalendarDays(dateStr, days);
}

// RN-REC-01 (decisão de 2026-12-14): ciclo de no máximo 30 dias; vence no dia seguinte ao fim do período.
const BILLING_CYCLE_DAYS = { '1 day': 1, '7 days': 7, '15 days': 15, '20 days': 20 };

function firstBillingDueIso(startDate, endDate, frequency) {
    if (!startDate) {
        return '';
    }

    const cycleDays = BILLING_CYCLE_DAYS[frequency] ?? 30;
    let periodEnd = addDaysIso(startDate, cycleDays - 1);

    if (endDate && endDate < periodEnd) {
        periodEnd = endDate < startDate ? startDate : endDate;
    }

    return addDaysIso(periodEnd, 1);
}

function createEmptyItem() {
    return {
        product_id: '',
        description: '',
        quantity: 1,
        unit_price: 0,
        asset_ids: [],
    };
}

function recalculateRentalItems(items, products, pricingContext) {
    return (items || []).map((item) => {
        if (!item.product_id) {
            return item;
        }

        const product = products.find((entry) => String(entry.id) === String(item.product_id));

        return {
            ...item,
            unit_price: resolveUnitPrice({
                productId: item.product_id,
                priceTableId: pricingContext.priceTableId,
                priceTableItems: pricingContext.priceTableItems ?? [],
                priceTables: pricingContext.priceTables ?? [],
                commercialIntent: 'rental',
                startDate: pricingContext.startDate,
                endDate: pricingContext.endDate,
                referenceDate: pricingContext.startDate,
                fallbackPrice: product?.sale_price ?? item.unit_price ?? 0,
            }),
        };
    });
}

function createDefaultFormData({
    partners,
    paymentMethods,
    representatives,
    branches,
    warehouses,
    priceTables = [],
    defaultRentalPriceTableId = '',
    initialStatus = 'draft',
    initialPartnerId = '',
}) {
    const today = todayIso();
    const remembered = readRememberedContext('commercial');
    const mainBranchId = resolveContextDefault(branches, remembered.branch_id);
    const mainBranch = branches.find((branch) => String(branch.id) === String(mainBranchId));
    const branchWarehouses = warehouses.filter((entry) => String(entry.branch_id) === String(mainBranch?.id));
    const rememberedWarehouseId = resolveContextDefault(branchWarehouses, remembered.warehouse_id, () => false);
    // Depósito padrão da filial (QA2-COM-014): nunca o primeiro depósito de outra filial.
    const warehouse = branchWarehouses.find((entry) => String(entry.id) === String(rememberedWarehouseId)) ?? branchWarehouses[0];
    const priceTableId = defaultRentalPriceTableId || resolveDefaultPriceTableId(priceTables);
    const endDate = addDaysIso(today, 30);

    return {
        operation_type: 'rental',
        partner_id: resolveInitialPartnerId({ partners, initialPartnerId }),
        issue_date: today,
        start_date: today,
        end_date: endDate,
        price_table_id: priceTableId,
        initial_status: initialStatus,
        salesperson_id: representatives[0]?.id ?? '',
        branch_id: mainBranch?.id ?? '',
        warehouse_id: warehouse?.id ?? '',
        billing_next_due_date: addDaysIso(today, 30),
        invoice_generate_days_before: 5,
        billing_frequency: '1 month',
        billing_repeat_mode: 'forever',
        billing_repeat_until: '',
        billing_repeat_count: 12,
        payment_method_id: paymentMethods[0]?.id ?? '',
        billing_email_mode: 'none',
        cost_center_id: '',
        chart_of_account_id: '',
        delivery_scheduled_date: '',
        delivery_scheduled_time: '',
        delivery_address_detail: { ...EMPTY_ADDRESS },
        pickup_scheduled_date: '',
        pickup_scheduled_time: '',
        pickup_address_detail: { ...EMPTY_ADDRESS },
        notes: '',
        discount: '',
        surcharge_amount: '',
        generate_first_invoice: false,
        allocation_mode: 'generic',
        create_separation: true,
        generate_contract: false,
        requires_approval: false,
        ...EMPTY_CONTRACT_TERMS,
        items: [],
    };
}

const EMPTY_CONTRACT_TERMS = {
    adjustment_index: '',
    adjustment_percent: '',
    adjustment_frequency_months: 12,
    adjustment_base_date: '',
    early_termination_penalty_percent: '',
    late_return_daily_fee: '',
};

const ADJUSTMENT_INDEX_OPTIONS = [
    { value: '', label: 'Sem reajuste' },
    { value: 'ipca', label: 'IPCA' },
    { value: 'igpm', label: 'IGP-M' },
    { value: 'inpc', label: 'INPC' },
    { value: 'fixed', label: 'Percentual fixo' },
];

function contractTermsSummary(data) {
    const index = ADJUSTMENT_INDEX_OPTIONS.find((entry) => entry.value === (data.adjustment_index ?? ''));
    const parts = [data.adjustment_index ? `Reajuste ${index?.label ?? data.adjustment_index}` : 'Sem reajuste'];

    if (data.early_termination_penalty_percent !== '' && data.early_termination_penalty_percent !== null) {
        parts.push(`multa rescisória ${data.early_termination_penalty_percent}%`);
    }

    if (data.late_return_daily_fee !== '' && data.late_return_daily_fee !== null) {
        parts.push('multa por atraso definida');
    }

    return parts.join(' · ');
}

function mapRecordToForm(record, products, pricingContext = {}) {
    const metadata = record.metadata ?? {};
    const customerParty = record.parties?.find((party) => party.role === 'customer' || party.role === 'client');
    const salespersonParty = record.parties?.find((party) => party.role === 'salesperson');

    const items = (record.items ?? []).map((item) => {
        const relatedCommitments = (record.commitments ?? []).filter(
            (entry) => String(entry.product_id) === String(item.product_id) && entry.asset_id,
        );

        return {
            product_id: item.product_id ?? '',
            description: item.description ?? '',
            quantity: Number(item.quantity ?? 1),
            unit_price: item.unit_price ?? 0,
            asset_ids: relatedCommitments.map((entry) => entry.asset_id),
        };
    });

    return {
        operation_type: metadata.operation_type ?? 'rental',
        partner_id: customerParty?.partner_id ?? '',
        issue_date: record.issue_date?.slice?.(0, 10) ?? record.start_date?.slice?.(0, 10) ?? todayIso(),
        start_date: record.start_date?.slice?.(0, 10) ?? todayIso(),
        end_date: record.end_date?.slice?.(0, 10) ?? '',
        initial_status: record.status === 'active' ? 'active' : 'draft',
        salesperson_id: salespersonParty?.partner_id ?? '',
        branch_id: record.branch_id ?? '',
        warehouse_id: record.warehouse_id ?? '',
        price_table_id: record.price_table_id ?? pricingContext.priceTableId ?? '',
        billing_next_due_date: metadata.billing_next_due_date ?? addDaysIso(todayIso(), 30),
        invoice_generate_days_before: metadata.invoice_generate_days_before ?? 5,
        billing_frequency: metadata.billing_frequency ?? '1 month',
        billing_repeat_mode: metadata.billing_repeat_mode ?? 'forever',
        billing_repeat_until: metadata.billing_repeat_until ?? '',
        billing_repeat_count: metadata.billing_repeat_count ?? 12,
        payment_method_id: metadata.payment_method_id ?? '',
        billing_email_mode: metadata.billing_email_mode ?? 'none',
        cost_center_id: metadata.cost_center_id ?? '',
        chart_of_account_id: metadata.chart_of_account_id ?? '',
        delivery_scheduled_date: metadata.delivery_scheduled_date ?? '',
        delivery_scheduled_time: metadata.delivery_scheduled_time ?? '',
        delivery_address_detail: { ...EMPTY_ADDRESS, ...(metadata.delivery_address_detail ?? {}) },
        pickup_scheduled_date: metadata.pickup_scheduled_date ?? '',
        pickup_scheduled_time: metadata.pickup_scheduled_time ?? '',
        pickup_address_detail: { ...EMPTY_ADDRESS, ...(metadata.pickup_address_detail ?? {}) },
        notes: record.notes ?? '',
        discount: record.discount ? String(record.discount) : '',
        surcharge_amount: metadata.surcharge_amount ? String(metadata.surcharge_amount) : '',
        generate_first_invoice: false,
        allocation_mode: metadata.allocation_mode ?? 'generic',
        create_separation: metadata.create_separation !== false,
        generate_contract: Boolean(metadata.generate_contract),
        requires_approval: Boolean(metadata.requires_approval),
        adjustment_index: record.adjustment_index ?? '',
        adjustment_percent: record.adjustment_percent ?? '',
        adjustment_frequency_months: record.adjustment_frequency_months ?? 12,
        adjustment_base_date: record.adjustment_base_date?.slice?.(0, 10) ?? '',
        early_termination_penalty_percent: record.early_termination_penalty_percent ?? '',
        late_return_daily_fee: record.late_return_daily_fee ?? '',
        items,
    };
}

function AddressFields({ prefix, detail, onChange, errors = {} }) {
    const { lookup, loading, lookupError } = useCepLookup();
    const numberInputRef = useRef(null);
    const patch = (field, value) => {
        onChange({
            ...detail,
            [field]: value,
        });
    };

    const handleCepBlur = async () => {
        const cep = detail.zip_code;
        if (!cep || cep.replace(/\D/g, '').length !== 8) {
            return;
        }

        const result = await lookup(cep);
        if (!result) {
            return;
        }

        onChange({
            ...detail,
            street: result.street || detail.street,
            neighborhood: result.neighborhood || detail.neighborhood,
            city: result.city || detail.city,
            state: result.state || detail.state,
            complement: result.complement || detail.complement,
        });

        requestAnimationFrame(() => {
            numberInputRef.current?.focus();
        });
    };

    return (
        <FormGrid>
            <FormField label="CEP" htmlFor={`${prefix}-zip`} span={3} error={getFieldError(errors, `${prefix}.zip_code`) || lookupError}>
                <MaskedInput
                    id={`${prefix}-zip`}
                    mask={MASKS.cep}
                    value={detail.zip_code ?? ''}
                    onChange={(e) => patch('zip_code', e.target.value)}
                    onBlur={handleCepBlur}
                    hasError={Boolean(getFieldError(errors, `${prefix}.zip_code`) || lookupError)}
                    aria-busy={loading}
                />
            </FormField>
            <FormField label="Logradouro" htmlFor={`${prefix}-street`} span={6} error={getFieldError(errors, `${prefix}.street`)}>
                <TextInput id={`${prefix}-street`} value={detail.street ?? ''} onChange={(e) => patch('street', e.target.value)} />
            </FormField>
            <FormField label="Nº" htmlFor={`${prefix}-number`} span={3} error={getFieldError(errors, `${prefix}.number`)}>
                <TextInput ref={numberInputRef} id={`${prefix}-number`} value={detail.number ?? ''} onChange={(e) => patch('number', e.target.value)} />
            </FormField>
            <FormField label="Complemento" htmlFor={`${prefix}-complement`} span={4} error={getFieldError(errors, `${prefix}.complement`)}>
                <TextInput id={`${prefix}-complement`} value={detail.complement ?? ''} onChange={(e) => patch('complement', e.target.value)} />
            </FormField>
            <FormField label="Bairro" htmlFor={`${prefix}-neighborhood`} span={4} error={getFieldError(errors, `${prefix}.neighborhood`)}>
                <TextInput id={`${prefix}-neighborhood`} value={detail.neighborhood ?? ''} onChange={(e) => patch('neighborhood', e.target.value)} />
            </FormField>
            <FormField label="Cidade" htmlFor={`${prefix}-city`} span={3} error={getFieldError(errors, `${prefix}.city`)}>
                <TextInput id={`${prefix}-city`} value={detail.city ?? ''} onChange={(e) => patch('city', e.target.value)} />
            </FormField>
            <FormField label="UF" htmlFor={`${prefix}-state`} span={1} error={getFieldError(errors, `${prefix}.state`)}>
                <TextInput id={`${prefix}-state`} maxLength={2} value={detail.state ?? ''} onChange={(e) => patch('state', e.target.value.toUpperCase())} />
            </FormField>
        </FormGrid>
    );
}

export function RentalQuickForm({
    partners = [],
    products = [],
    paymentMethods = [],
    representatives = [],
    branches = [],
    warehouses = [],
    costCenters = [],
    chartOfAccounts = [],
    priceTables = [],
    priceTableItems = [],
    rentalPriceTables = [],
    rentalPriceTableItems = [],
    defaultRentalPriceTableId = '',
    initialPartnerId = '',
    initialRentalPrefill = null,
    sequencePreview = '',
    rentalAssetSelection = { enabled: false, required: false },
    record = null,
    onCancel,
}) {
    const assetSelectionEnabled = Boolean(rentalAssetSelection?.enabled);
    const assetSelectionRequired = Boolean(rentalAssetSelection?.required);
    const [productAssetsMap, setProductAssetsMap] = useState({});
    const [loadingProductAssets, setLoadingProductAssets] = useState({});
    const [availabilityByProduct, setAvailabilityByProduct] = useState({});
    const isEditing = Boolean(record?.id);
    const formId = useId();
    const statusCatalog = useStatusCatalog('rental');
    const statusOptions = statusCatalog.formOptions?.length
        ? statusCatalog.formOptions
        : [
            { value: 'draft', label: 'Em aberto' },
            { value: 'active', label: 'Ativo' },
        ];
    const activePriceTables = rentalPriceTables.length ? rentalPriceTables : priceTables;
    const activePriceTableItems = rentalPriceTableItems.length ? rentalPriceTableItems : priceTableItems;

    const defaults = useMemo(
        () => {
            const priceTableId = defaultRentalPriceTableId || resolveDefaultPriceTableId(activePriceTables);
            const pricingContext = {
                priceTableId,
                priceTableItems: activePriceTableItems,
                priceTables: activePriceTables,
            };

            if (record) {
                return mapRecordToForm(record, products, pricingContext);
            }

            return createDefaultFormData({
                partners,
                paymentMethods,
                representatives,
                branches,
                warehouses,
                priceTables: activePriceTables,
                defaultRentalPriceTableId: priceTableId,
                initialStatus: statusCatalog.default ?? 'draft',
                initialPartnerId,
            });
        },
        [record, partners, paymentMethods, representatives, branches, warehouses, activePriceTables, defaultRentalPriceTableId, statusCatalog.default, initialPartnerId],
    );

    const form = useForm(defaults);
    const { data, setData, processing, errors, post, put, transform } = form;

    const pricingContext = useMemo(() => ({
        priceTableId: data.price_table_id,
        priceTableItems: activePriceTableItems,
        priceTables: activePriceTables,
        startDate: data.start_date,
        endDate: data.end_date,
    }), [data.price_table_id, data.start_date, data.end_date, activePriceTableItems, activePriceTables]);

    const repriceMounted = useRef(false);

    useEffect(() => {
        // Na edição, abrir a locação não reprecifica os itens já gravados (QA2-COM-012).
        if (!repriceMounted.current) {
            repriceMounted.current = true;

            if (isEditing) {
                return;
            }
        }

        if (!data.price_table_id && activePriceTables.length === 0) {
            return;
        }

        const nextItems = recalculateRentalItems(data.items, products, pricingContext);
        const changed = nextItems.some((item, index) => Number(item.unit_price) !== Number(data.items[index]?.unit_price));

        if (changed) {
            setData('items', nextItems);
        }
    }, [data.price_table_id, data.start_date, data.end_date, activePriceTableItems, activePriceTables]);

    useEffect(() => {
        if (!initialRentalPrefill || isEditing) {
            return;
        }

        const productId = initialRentalPrefill.product_id;
        const patches = {};

        if (initialRentalPrefill.start_date) {
            patches.start_date = initialRentalPrefill.start_date;
        }

        if (initialRentalPrefill.end_date) {
            patches.end_date = initialRentalPrefill.end_date;
        }

        if (initialRentalPrefill.warehouse_id) {
            patches.warehouse_id = initialRentalPrefill.warehouse_id;
        }

        if (productId) {
            const product = products.find((entry) => String(entry.id) === String(productId));
            patches.items = [{
                ...createEmptyItem(),
                product_id: productId,
                unit_price: resolveUnitPrice({
                    productId,
                    priceTableId: data.price_table_id,
                    priceTableItems: activePriceTableItems,
                    priceTables: activePriceTables,
                    commercialIntent: 'rental',
                    startDate: initialRentalPrefill.start_date ?? data.start_date,
                    endDate: initialRentalPrefill.end_date ?? data.end_date,
                    referenceDate: initialRentalPrefill.start_date ?? data.start_date,
                    fallbackPrice: product?.sale_price ?? 0,
                }),
            }];
        }

        if (Object.keys(patches).length > 0) {
            setData((current) => ({ ...current, ...patches }));
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [initialRentalPrefill, isEditing]);

    const handlePriceTableChange = (priceTableId) => {
        const nextItems = recalculateRentalItems(data.items, products, {
            ...pricingContext,
            priceTableId,
        });

        // setData(objeto) do useForm substitui o data inteiro; sempre mesclar com o estado atual.
        setData((current) => ({
            ...current,
            price_table_id: priceTableId || '',
            items: nextItems,
        }));
    };

    // QA2-COM-020: vigência da tabela pela data do documento na tela (o início, que vira a emissão no salvar).
    const priceReferenceDate = data.start_date || data.issue_date || '';
    const priceTableOptions = useMemo(
        () => priceTableOptionsOn(activePriceTables, priceReferenceDate, data.price_table_id),
        [activePriceTables, priceReferenceDate, data.price_table_id],
    );
    const currentPriceTableNotice = priceTableNotice(activePriceTables, data.price_table_id, priceReferenceDate);

    useEffect(() => {
        if (isEditing || !data.price_table_id) {
            return;
        }

        const selected = activePriceTables.find((table) => String(table.id) === String(data.price_table_id));

        if (!selected || isPriceTableValidOn(selected, priceReferenceDate)) {
            return;
        }

        handlePriceTableChange(resolveDefaultPriceTableId(activePriceTables, priceReferenceDate));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [priceReferenceDate]);

    const subtotal = (data.items || []).reduce((sum, item) => sum + lineTotal(item), 0);
    const total = Math.max(0, subtotal + Number(data.surcharge_amount || 0) - Number(data.discount || 0));
    const isRental = data.operation_type === 'rental';

    const filteredWarehouses = useMemo(
        () => (data.branch_id
            ? warehouses.filter((entry) => String(entry.branch_id) === String(data.branch_id))
            : warehouses),
        [data.branch_id, warehouses],
    );

    const handleBranchChange = (value) => {
        const nextBranchId = value || '';
        const nextWarehouses = nextBranchId
            ? warehouses.filter((entry) => String(entry.branch_id) === String(nextBranchId))
            : warehouses;
        const nextWarehouse = nextWarehouses.find((entry) => String(entry.id) === String(data.warehouse_id)) ?? nextWarehouses[0];
        const nextWarehouseId = nextWarehouse?.id ?? '';

        setData((current) => ({ ...current, branch_id: nextBranchId, warehouse_id: nextWarehouseId }));
        rememberContext('commercial', { branch_id: nextBranchId, warehouse_id: nextWarehouseId });
    };

    const handleWarehouseChange = (value) => {
        setData('warehouse_id', value || '');
        rememberContext('commercial', { warehouse_id: value || '' });
    };

    const updateItem = (index, patch) => {
        const items = [...(data.items || [])];
        items[index] = { ...items[index], ...patch };

        if (Object.prototype.hasOwnProperty.call(patch, 'product_id')) {
            items[index].asset_ids = [];
        }

        if (Object.prototype.hasOwnProperty.call(patch, 'quantity')) {
            items[index].asset_ids = normalizeItemAssetIds(items[index]);
        }

        setData('items', items);
    };

    const updateItemAsset = (index, slotIndex, assetId) => {
        const items = [...(data.items || [])];
        const assetIds = normalizeItemAssetIds(items[index]);
        assetIds[slotIndex] = assetId;
        items[index] = { ...items[index], asset_ids: assetIds };
        setData('items', items);
    };

    const mapPartnerAddress = (address) => ({
        zip_code: address?.zip_code ?? '',
        street: address?.street ?? '',
        number: address?.number ?? '',
        complement: address?.complement ?? '',
        neighborhood: address?.neighborhood ?? '',
        city: address?.city ?? '',
        state: address?.state ?? '',
    });

    useEffect(() => {
        if (!data.partner_id || isEditing) {
            return;
        }

        let cancelled = false;

        axios.get(route('api.lookup.partners.addresses', data.partner_id))
            .then(({ data: payload }) => {
                if (cancelled) {
                    return;
                }

                const addresses = payload.addresses ?? [];
                const primary = addresses.find((entry) => entry.is_primary) ?? addresses[0];

                if (!primary) {
                    return;
                }

                const mapped = mapPartnerAddress(primary);
                setData((current) => ({
                    ...current,
                    delivery_address_detail: mapped,
                    pickup_address_detail: mapped,
                }));
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [data.partner_id, isEditing, setData]);

    // O 1º vencimento sai do período (não é mais digitado): só acompanha início, fim e frequência.
    useEffect(() => {
        if (!isRental || !data.billing_next_due_date) {
            return;
        }

        const computed = firstBillingDueIso(data.start_date, data.end_date, data.billing_frequency);

        if (computed && computed !== data.billing_next_due_date) {
            setData('billing_next_due_date', computed);
        }
    }, [isRental, data.start_date, data.end_date, data.billing_frequency, data.billing_next_due_date, setData]);

    useEffect(() => {
        if (!data.start_date || !data.end_date) {
            return;
        }

        const productIds = [...new Set((data.items ?? []).map((item) => item.product_id).filter(Boolean))];

        if (productIds.length === 0) {
            setAvailabilityByProduct({});
            return;
        }

        let cancelled = false;
        const timer = setTimeout(async () => {
            const next = {};

            await Promise.all(productIds.map(async (productId) => {
                try {
                    const { data: result } = await axios.post(route('availability.check'), {
                        product_id: productId,
                        start_date: data.start_date,
                        end_date: data.end_date,
                        warehouse_id: data.warehouse_id || undefined,
                        except_document_id: record?.id || undefined,
                    });
                    next[productId] = result;
                } catch {
                    next[productId] = null;
                }
            }));

            if (!cancelled) {
                setAvailabilityByProduct(next);
            }
        }, 350);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [data.end_date, data.items, data.start_date, data.warehouse_id, record?.id]);

    // Quantidade já gravada do produto quando a edição mantém período e depósito (senão 0: tudo é validado de novo).
    const savedExcessAllowance = (productId) => {
        if (!isEditing) {
            return 0;
        }

        const sameDay = (left, right) => String(left ?? '').slice(0, 10) === String(right ?? '').slice(0, 10);
        const samePeriod = sameDay(record?.start_date, data.start_date)
            && sameDay(record?.end_date || record?.start_date, data.end_date || data.start_date);

        if (!samePeriod || String(record?.warehouse_id ?? '') !== String(data.warehouse_id ?? '')) {
            return 0;
        }

        return (record?.items ?? [])
            .filter((entry) => String(entry.product_id) === String(productId))
            .reduce((sum, entry) => sum + Number(entry.quantity || 0), 0);
    };

    // QA2-COM-017: compara a quantidade pedida (soma das linhas do produto) com o saldo livre do período,
    // o mesmo número que o backend usa para recusar a locação (política estrita, RN-DSP-09).
    const availabilityStatus = (productId) => {
        const check = availabilityByProduct[productId];

        if (!check) {
            return null;
        }

        if (check.tracks_stock) {
            const free = Number(check.available_qty ?? 0);
            const requested = (data.items || [])
                .filter((entry) => String(entry.product_id) === String(productId))
                .reduce((sum, entry) => sum + Number(entry.quantity || 0), 0);

            if (requested > free && requested <= savedExcessAllowance(productId)) {
                // QA2-COM-028: mesma regra do backend (RentalAvailabilityGuard) — na edição sem mudar período nem
                // depósito, só o aumento é recusado; o excesso já gravado não impede salvar os outros campos.
                return {
                    tone: 'warning',
                    text: `Saldo livre no período: ${free} — pedido ${requested}. Excesso já gravado: a locação pode ser salva assim, mas aumentar a quantidade não será permitido.`,
                };
            }

            if (requested > free) {
                return {
                    tone: 'danger',
                    text: free > 0
                        ? `Saldo livre no período: ${free} — pedido ${requested}. A locação não será salva acima do saldo.`
                        : 'Indisponível no período. A locação não será salva com este item.',
                };
            }

            return { tone: check.at_risk ? 'warning' : 'ok', text: `Saldo livre no período: ${free}` };
        }

        if (check.available) {
            return check.at_risk
                ? { tone: 'warning', text: 'Livre no período (em risco)' }
                : { tone: 'ok', text: 'Livre no período' };
        }

        return { tone: 'danger', text: 'Indisponível no período' };
    };

    const fetchProductAssets = useCallback(async (productId) => {
        const key = String(productId);

        if (!productId || !assetSelectionEnabled) {
            return;
        }

        setLoadingProductAssets((prev) => ({ ...prev, [key]: true }));

        try {
            const { data: payload } = await axios.get(route('api.lookup.products.assets', productId));
            setProductAssetsMap((prev) => ({ ...prev, [key]: payload.assets ?? [] }));
        } catch {
            setProductAssetsMap((prev) => ({ ...prev, [key]: [] }));
        } finally {
            setLoadingProductAssets((prev) => ({ ...prev, [key]: false }));
        }
    }, [assetSelectionEnabled]);

    useEffect(() => {
        if (!assetSelectionEnabled) {
            return;
        }

        const productIds = [...new Set(
            (data.items || [])
                .map((item) => item.product_id)
                .filter(Boolean),
        )];

        productIds.forEach((productId) => {
            if (!productAssetsMap[String(productId)] && !loadingProductAssets[String(productId)]) {
                fetchProductAssets(productId);
            }
        });
    }, [assetSelectionEnabled, data.items, fetchProductAssets, loadingProductAssets, productAssetsMap]);

    const addItem = () => {
        setData('items', [...(data.items || []), createEmptyItem()]);
    };

    const removeItem = (index) => {
        setData('items', (data.items || []).filter((_, itemIndex) => itemIndex !== index));
    };

    const patchAddress = (key, detail) => {
        setData(key, detail);
    };

    const submit = (event) => {
        event.preventDefault();

        transform((payload) => ({
            ...payload,
            issue_date: payload.start_date ?? payload.issue_date,
            allocation_mode: assetSelectionEnabled
                ? resolveAllocationModeFromItems(payload.items, products)
                : payload.allocation_mode,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => onCancel?.(),
        };

        if (isEditing) {
            put(route('commercial.rentals.update', record.id), options);
            return;
        }

        post(route('commercial.rentals.store'), options);
    };

    return (
        <form id={formId} onSubmit={submit} className="space-y-5">
            {isEditing && record?.number ? (
                <p className="text-xs text-gray-500">
                    Código: <strong className="text-gray-700 dark:text-gray-200">{record.number}</strong>
                </p>
            ) : sequencePreview ? (
                <p className="text-xs text-gray-500">
                    Próximo código: <strong className="text-gray-700 dark:text-gray-200">{sequencePreview}</strong>
                </p>
            ) : null}

            <FormContextBar
                items={[
                    {
                        key: 'branch_id',
                        id: 'branch_id',
                        label: 'Filial',
                        icon: 'building',
                        relationKey: 'branch',
                        value: data.branch_id ?? '',
                        options: branches,
                        onChange: handleBranchChange,
                        error: errors.branch_id,
                        hidden: !hasChoice(branches),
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
                        error: errors.warehouse_id,
                        hidden: !hasChoice(filteredWarehouses),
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
                        hint: 'Trocar a tabela recalcula o preço dos produtos.',
                        notice: currentPriceTableNotice,
                        error: errors.price_table_id,
                        hidden: !hasChoice(priceTableOptions) && !currentPriceTableNotice,
                    },
                ]}
            />

            <FormSection
                title={isRental ? 'Locação' : 'Empréstimo'}
                icon="file-contract"
                dataTourSection="dados"
                description="Para quem, quem atendeu e por quanto tempo. Faturamento, entrega e retirada vêm depois dos produtos."
                collapsible={false}
            >
                <FormGrid>
                    <FormField label="Tipo" htmlFor="operation_type" span={3} error={errors.operation_type}>
                        <DropdownSelect
                            id="operation_type"
                            value={data.operation_type}
                            onChange={(value) => setData('operation_type', value)}
                            options={OPERATION_OPTIONS}
                            hasError={Boolean(errors.operation_type)}
                        />
                    </FormField>
                    <FormField label="Cliente" htmlFor="partner_id" span={5} required error={errors.partner_id}>
                        <EntityRelationField
                            relationKey="partner"
                            id="partner_id"
                            value={data.partner_id}
                            onChange={(value) => setData('partner_id', value)}
                            options={partners}
                            searchParams={ACTIVE_PARTNERS_ONLY}
                            allowEmpty
                            placeholder="Buscar cliente…"
                            hasError={Boolean(errors.partner_id)}
                        />
                    </FormField>
                    <FormField label="Vendedor" htmlFor="salesperson_id" span={4} error={errors.salesperson_id}>
                        <PersonPicker
                            value={data.salesperson_id}
                            onChange={(value) => setData('salesperson_id', value || '')}
                            options={representatives}
                            allowEmpty
                            placeholder="Selecionar vendedor"
                        />
                    </FormField>
                    <FormField label="Início" htmlFor="start_date" span={3} required error={errors.start_date}>
                        <TextInput
                            id="start_date"
                            type="date"
                            value={data.start_date}
                            onChange={(e) => {
                                const value = e.target.value;
                                setData((current) => (isEditing
                                    ? { ...current, start_date: value }
                                    : { ...current, start_date: value, issue_date: value }));
                            }}
                        />
                    </FormField>
                    <FormField label="Fim" htmlFor="end_date" span={3} error={errors.end_date}>
                        <TextInput
                            id="end_date"
                            type="date"
                            value={data.end_date ?? ''}
                            onChange={(e) => setData('end_date', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
            </FormSection>

            <FormSection title="Produtos" icon="boxes-stacked" dataTourSection="itens" collapsible={false}>
                <div className="space-y-3">
                    {errors.items ? (
                        <p role="alert" className="text-sm text-red-600 dark:text-red-400">{errors.items}</p>
                    ) : null}
                    {(data.items || []).length === 0 ? (
                        <div className="rounded-lg border border-dashed border-gray-200 px-3 py-6 text-center dark:border-gray-700">
                            <p className="text-sm text-gray-500 dark:text-gray-400">
                                Adicione pelo menos um produto para concluir a locação.
                            </p>
                            <PrimaryButton type="button" className="mt-3" onClick={addItem}>
                                Adicionar produto
                            </PrimaryButton>
                        </div>
                    ) : null}
                    {(data.items || []).map((item, index) => (
                        <div key={index} className="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            <FormGrid>
                                <FormField label="Produto" span={5} error={getFieldError(errors, `items.${index}.product_id`)}>
                                    <EntityRelationField
                                        relationKey="product"
                                        value={item.product_id}
                                        onChange={(value) => {
                                            const product = products.find((entry) => String(entry.id) === String(value));
                                            updateItem(index, {
                                                product_id: value,
                                                unit_price: resolveUnitPrice({
                                                    productId: value,
                                                    priceTableId: data.price_table_id,
                                                    priceTableItems: activePriceTableItems,
                                                    priceTables: activePriceTables,
                                                    commercialIntent: 'rental',
                                                    startDate: data.start_date,
                                                    endDate: data.end_date,
                                                    referenceDate: data.start_date,
                                                    fallbackPrice: product?.sale_price ?? item.unit_price,
                                                }),
                                            });
                                        }}
                                        options={products}
                                        allowEmpty
                                        placeholder="Buscar produto…"
                                        hasError={Boolean(getFieldError(errors, `items.${index}.product_id`))}
                                    />
                                </FormField>
                                <FormField label="Detalhes" span={3} error={getFieldError(errors, `items.${index}.description`)}>
                                    <TextInput
                                        value={item.description ?? ''}
                                        onChange={(e) => updateItem(index, { description: e.target.value })}
                                    />
                                </FormField>
                                <FormField label="Qtd." span={1} error={getFieldError(errors, `items.${index}.quantity`)}>
                                    <TextInput
                                        type="number"
                                        min={0.0001}
                                        step="any"
                                        value={item.quantity}
                                        onChange={(e) => updateItem(index, { quantity: e.target.value })}
                                    />
                                </FormField>
                                <FormField label="Valor" span={2} error={getFieldError(errors, `items.${index}.unit_price`)}>
                                    <CurrencyInput
                                        value={item.unit_price}
                                        onChange={(value) => updateItem(index, { unit_price: value })}
                                    />
                                </FormField>
                                <FormField label="Subtotal" span={1}>
                                    <p className="pt-2 text-sm font-medium tabular-nums text-gray-900 dark:text-gray-100">
                                        {formatMoney(lineTotal(item))}
                                    </p>
                                </FormField>
                            </FormGrid>
                            {item.product_id && availabilityStatus(item.product_id) ? (
                                <p
                                    role={availabilityStatus(item.product_id).tone === 'danger' ? 'alert' : undefined}
                                    className={`mt-2 text-xs ${
                                        availabilityStatus(item.product_id).tone === 'danger'
                                            ? 'font-medium text-rose-600 dark:text-rose-400'
                                            : availabilityStatus(item.product_id).tone === 'warning'
                                                ? 'text-amber-600 dark:text-amber-400'
                                                : 'text-emerald-700 dark:text-emerald-300'
                                    }`}
                                >
                                    {availabilityStatus(item.product_id).text}
                                </p>
                            ) : null}
                            {assetSelectionEnabled ? (
                                <RentalItemAssetFields
                                    item={item}
                                    itemIndex={index}
                                    items={data.items}
                                    products={products}
                                    productAssetsMap={productAssetsMap}
                                    loadingProductAssets={loadingProductAssets}
                                    required={assetSelectionRequired}
                                    onChangeAsset={updateItemAsset}
                                    errors={errors}
                                />
                            ) : null}
                            <div className="mt-2 flex justify-end">
                                <SecondaryButton type="button" onClick={() => removeItem(index)}>
                                    Remover
                                </SecondaryButton>
                            </div>
                        </div>
                    ))}
                    <SecondaryButton type="button" onClick={addItem}>
                        Adicionar produto
                    </SecondaryButton>
                </div>
            </FormSection>


            {isRental ? (
                <FormDetailSection
                    title="Faturamento"
                    icon="file-invoice-dollar"
                    dataTourSection="financeiro"
                    persistKey="rental:billing"
                    errors={errors}
                    fields={['billing_next_due_date', 'invoice_generate_days_before', 'billing_frequency', 'billing_repeat_mode', 'billing_repeat_until', 'billing_repeat_count', 'payment_method_id', 'cost_center_id', 'chart_of_account_id']}
                    summary={(() => {
                        const method = paymentMethods.find((entry) => String(entry.id) === String(data.payment_method_id));
                        const freq = BILLING_FREQUENCY_OPTIONS.find((entry) => entry.value === data.billing_frequency);
                        const days = INVOICE_DAYS_BEFORE_OPTIONS.find(
                            (entry) => entry.value === data.invoice_generate_days_before,
                        );

                        return [
                            method?.name ?? 'Forma não definida',
                            freq?.label?.replace('A cada ', '') ?? data.billing_frequency,
                            data.billing_next_due_date ? `1º venc. ${new Date(`${data.billing_next_due_date}T12:00:00`).toLocaleDateString('pt-BR')}` : null,
                            days?.label?.toLowerCase() ?? null,
                        ].filter(Boolean).join(' · ');
                    })()}
                    >
                    <FormGrid>
                        <FormField
                            label="1º vencimento"
                            htmlFor="billing_next_due_date"
                            span={3}
                            hint="Calculado pelo período: ciclos de até 30 dias, cada um vence no dia seguinte ao fim; o último cobra só os dias usados."
                            error={errors.billing_next_due_date}
                        >
                            <TextInput
                                id="billing_next_due_date"
                                type="date"
                                value={data.billing_next_due_date}
                                readOnly
                                disabled
                            />
                        </FormField>
                        <FormField
                            label="Gerar fatura"
                            htmlFor="invoice_generate_days_before"
                            span={3}
                            required
                            hint="Quantos dias antes do vencimento a fatura deve ser gerada."
                            error={errors.invoice_generate_days_before}
                        >
                            <DropdownSelect
                                id="invoice_generate_days_before"
                                value={data.invoice_generate_days_before}
                                onChange={(value) => setData('invoice_generate_days_before', Number(value))}
                                options={INVOICE_DAYS_BEFORE_OPTIONS}
                                hasError={Boolean(errors.invoice_generate_days_before)}
                            />
                        </FormField>
                        <FormField label="Repetir fatura" htmlFor="billing_frequency" span={3} required error={errors.billing_frequency}>
                            <DropdownSelect
                                id="billing_frequency"
                                value={data.billing_frequency}
                                onChange={(value) => setData('billing_frequency', value)}
                                options={BILLING_FREQUENCY_OPTIONS}
                                hasError={Boolean(errors.billing_frequency)}
                            />
                        </FormField>
                        {!data.end_date ? (
                        <FormField label="Quantas vezes" htmlFor="billing_repeat_mode" span={3} required error={errors.billing_repeat_mode}>
                            <DropdownSelect
                                id="billing_repeat_mode"
                                value={data.billing_repeat_mode}
                                onChange={(value) => setData('billing_repeat_mode', value)}
                                options={REPEAT_MODE_OPTIONS}
                                hasError={Boolean(errors.billing_repeat_mode)}
                            />
                        </FormField>
                        ) : null}
                        {!data.end_date && data.billing_repeat_mode === 'until_date' ? (
                            <FormField label="Até" htmlFor="billing_repeat_until" span={3} required error={errors.billing_repeat_until}>
                                <TextInput
                                    id="billing_repeat_until"
                                    type="date"
                                    value={data.billing_repeat_until}
                                    onChange={(e) => setData('billing_repeat_until', e.target.value)}
                                />
                            </FormField>
                        ) : null}
                        {!data.end_date && data.billing_repeat_mode === 'count' ? (
                            <FormField label="Nº de vezes" htmlFor="billing_repeat_count" span={3} required error={errors.billing_repeat_count}>
                                <TextInput
                                    id="billing_repeat_count"
                                    type="number"
                                    min={1}
                                    value={data.billing_repeat_count}
                                    onChange={(e) => setData('billing_repeat_count', Number(e.target.value))}
                                />
                            </FormField>
                        ) : null}
                        <FormField label="Forma de pagamento" htmlFor="payment_method_id" span={3} required error={errors.payment_method_id}>
                            <EntityRelationField
                                relationKey="paymentMethod"
                                value={data.payment_method_id}
                                onChange={(value) => setData('payment_method_id', value)}
                                options={paymentMethods}
                                hasError={Boolean(errors.payment_method_id)}
                            />
                        </FormField>
                        <FormField
                            label="Enviar por e-mail"
                            htmlFor="billing_email_mode"
                            span={3}
                            hint="Envio automático para o e-mail do cliente, se estiver cadastrado."
                            error={errors.billing_email_mode}
                        >
                            <DropdownSelect
                                id="billing_email_mode"
                                value={data.billing_email_mode}
                                onChange={(value) => setData('billing_email_mode', value)}
                                options={EMAIL_MODE_OPTIONS}
                                hasError={Boolean(errors.billing_email_mode)}
                            />
                        </FormField>
                        <FormField label="Centro de custo" htmlFor="cost_center_id" span={3} error={errors.cost_center_id}>
                            <EntityRelationField
                                relationKey="costCenter"
                                value={data.cost_center_id}
                                onChange={(value) => setData('cost_center_id', value || '')}
                                options={costCenters}
                                allowEmpty
                                hasError={Boolean(errors.cost_center_id)}
                            />
                        </FormField>
                        <FormField label="Plano de contas" htmlFor="chart_of_account_id" span={3} error={errors.chart_of_account_id}>
                            <EntityRelationField
                                relationKey="chartOfAccount"
                                value={data.chart_of_account_id}
                                onChange={(value) => setData('chart_of_account_id', value || '')}
                                options={chartOfAccounts}
                                allowEmpty
                                hasError={Boolean(errors.chart_of_account_id)}
                            />
                        </FormField>
                    </FormGrid>
                </FormDetailSection>
            ) : null}

            {isRental ? (
                <FormDetailSection
                    title="Condições contratuais"
                    icon="scale-balanced"
                    persistKey="rental:terms"
                    errors={errors}
                    fields={['adjustment_index', 'adjustment_percent', 'adjustment_frequency_months', 'adjustment_base_date', 'late_return_daily_fee']}
                    summary={contractTermsSummary(data)}
                    >
                    <FormGrid>
                        <FormField label="Reajuste" htmlFor="adjustment_index" span={3} error={errors.adjustment_index}>
                            <DropdownSelect
                                id="adjustment_index"
                                value={data.adjustment_index ?? ''}
                                onChange={(value) => setData('adjustment_index', value)}
                                options={ADJUSTMENT_INDEX_OPTIONS}
                                hasError={Boolean(errors.adjustment_index)}
                            />
                        </FormField>
                        {data.adjustment_index === 'fixed' ? (
                            <FormField label="Percentual (%)" htmlFor="adjustment_percent" span={3} required error={errors.adjustment_percent}>
                                <TextInput
                                    id="adjustment_percent"
                                    type="number"
                                    min={0}
                                    max={100}
                                    step="0.01"
                                    value={data.adjustment_percent ?? ''}
                                    onChange={(e) => setData('adjustment_percent', e.target.value)}
                                />
                            </FormField>
                        ) : null}
                        {data.adjustment_index ? (
                            <>
                                <FormField label="A cada (meses)" htmlFor="adjustment_frequency_months" span={3} error={errors.adjustment_frequency_months}>
                                    <TextInput
                                        id="adjustment_frequency_months"
                                        type="number"
                                        min={1}
                                        max={120}
                                        value={data.adjustment_frequency_months ?? 12}
                                        onChange={(e) => setData('adjustment_frequency_months', Number(e.target.value))}
                                    />
                                </FormField>
                                <FormField
                                    label="Data-base"
                                    htmlFor="adjustment_base_date"
                                    span={3}
                                    hint="Em branco, conta a partir do início da locação."
                                    error={errors.adjustment_base_date}
                                >
                                    <TextInput
                                        id="adjustment_base_date"
                                        type="date"
                                        value={data.adjustment_base_date ?? ''}
                                        onChange={(e) => setData('adjustment_base_date', e.target.value)}
                                    />
                                </FormField>
                            </>
                        ) : null}
                        <FormField
                            label="Multa rescisória (%)"
                            htmlFor="early_termination_penalty_percent"
                            span={3}
                            hint="Sobre o valor restante, se o contrato for encerrado antes do término."
                            error={errors.early_termination_penalty_percent}
                        >
                            <TextInput
                                id="early_termination_penalty_percent"
                                type="number"
                                min={0}
                                max={100}
                                step="0.01"
                                value={data.early_termination_penalty_percent ?? ''}
                                onChange={(e) => setData('early_termination_penalty_percent', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            label="Multa por dia de atraso"
                            htmlFor="late_return_daily_fee"
                            span={3}
                            hint="Cobrada por dia de atraso na devolução, depois da data de término."
                            error={errors.late_return_daily_fee}
                        >
                            <TextInput
                                id="late_return_daily_fee"
                                type="number"
                                min={0}
                                step="0.01"
                                value={data.late_return_daily_fee ?? ''}
                                onChange={(e) => setData('late_return_daily_fee', e.target.value)}
                            />
                        </FormField>
                    </FormGrid>
                </FormDetailSection>
            ) : null}

            <FormDetailSection
                title="Entrega"
                icon="truck"
                dataTourSection="entrega"
                persistKey="rental:delivery"
                errors={errors}
                fields={['delivery_scheduled_date', 'delivery_scheduled_time', 'delivery_address_detail']}
                summary={[
                    data.delivery_scheduled_date ? formatDate(data.delivery_scheduled_date) + (data.delivery_scheduled_time ? ` ${data.delivery_scheduled_time}` : '') : null,
                    [data.delivery_address_detail?.street, data.delivery_address_detail?.city].filter(Boolean).join(', '),
                ]}
                emptySummary="Sem agendamento"
            >
                <FormGrid>
                    <FormField label="Data" htmlFor="delivery_scheduled_date" span={3} error={errors.delivery_scheduled_date}>
                        <TextInput
                            id="delivery_scheduled_date"
                            type="date"
                            value={data.delivery_scheduled_date}
                            onChange={(e) => setData('delivery_scheduled_date', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Hora" htmlFor="delivery_scheduled_time" span={3} error={errors.delivery_scheduled_time}>
                        <TextInput
                            id="delivery_scheduled_time"
                            type="time"
                            value={data.delivery_scheduled_time}
                            onChange={(e) => setData('delivery_scheduled_time', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
                <div className="mt-4">
                    <AddressFields
                        prefix="delivery_address_detail"
                        detail={data.delivery_address_detail}
                        onChange={(detail) => patchAddress('delivery_address_detail', detail)}
                        errors={errors}
                    />
                </div>
            </FormDetailSection>

            <FormDetailSection
                title="Retirada"
                icon="dolly"
                persistKey="rental:pickup"
                errors={errors}
                fields={['pickup_scheduled_date', 'pickup_scheduled_time', 'pickup_address_detail']}
                summary={[
                    data.pickup_scheduled_date ? formatDate(data.pickup_scheduled_date) + (data.pickup_scheduled_time ? ` ${data.pickup_scheduled_time}` : '') : null,
                    [data.pickup_address_detail?.street, data.pickup_address_detail?.city].filter(Boolean).join(', '),
                ]}
                emptySummary="Sem agendamento"
            >
                <FormGrid>
                    <FormField label="Data" htmlFor="pickup_scheduled_date" span={3} error={errors.pickup_scheduled_date}>
                        <TextInput
                            id="pickup_scheduled_date"
                            type="date"
                            value={data.pickup_scheduled_date}
                            onChange={(e) => setData('pickup_scheduled_date', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Hora" htmlFor="pickup_scheduled_time" span={3} error={errors.pickup_scheduled_time}>
                        <TextInput
                            id="pickup_scheduled_time"
                            type="time"
                            value={data.pickup_scheduled_time}
                            onChange={(e) => setData('pickup_scheduled_time', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
                <div className="mt-4">
                    <AddressFields
                        prefix="pickup_address_detail"
                        detail={data.pickup_address_detail}
                        onChange={(detail) => patchAddress('pickup_address_detail', detail)}
                        errors={errors}
                    />
                </div>
            </FormDetailSection>

            <FormDetailSection
                title="Situação e emissão"
                icon="flag"
                persistKey="rental:status"
                errors={errors}
                fields={['initial_status', 'issue_date']}
                summary={[
                    statusOptions.find((option) => String(option.value) === String(data.initial_status))?.label,
                    data.issue_date ? { label: 'Emissão', value: formatDate(data.issue_date) } : null,
                ]}
            >
                <FormGrid>
                    <FormField
                        label="Situação inicial"
                        htmlFor="initial_status"
                        span={4}
                        hint={isEditing ? 'A situação muda pelas ações do contrato.' : undefined}
                        error={errors.initial_status}
                    >
                        <DropdownSelect
                            id="initial_status"
                            value={data.initial_status}
                            onChange={(value) => setData('initial_status', value)}
                            options={statusOptions}
                            disabled={isEditing}
                            hasError={Boolean(errors.initial_status)}
                        />
                    </FormField>
                    <FormField label="Emissão" htmlFor="issue_date" span={4} error={errors.issue_date}>
                        <TextInput
                            id="issue_date"
                            type="date"
                            value={data.issue_date}
                            onChange={(e) => setData('issue_date', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
            </FormDetailSection>

            <FormDetailSection
                title="Observações"
                icon="comment"
                dataTourSection="observacoes"
                persistKey="rental:notes"
                errors={errors}
                fields={['notes']}
                summary={data.notes ? 'Para o cliente' : []}
            >
                <FormField label="Visíveis ao cliente" htmlFor="notes" span={12} error={errors.notes}>
                    <textarea
                        id="notes"
                        className={textareaClasses}
                        rows={3}
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </FormField>
            </FormDetailSection>

            <FormSection title="Total do contrato" icon="calculator" collapsible={false}>
                <FormGrid>
                    <FormField label="Total" span={3}>
                        <p className="pt-2 text-sm tabular-nums text-gray-700 dark:text-gray-200">{formatMoney(subtotal)}</p>
                    </FormField>
                    <FormField label="Acréscimo" span={3} error={errors.surcharge_amount}>
                        <CurrencyInput
                            value={data.surcharge_amount}
                            onChange={(value) => setData('surcharge_amount', value)}
                        />
                    </FormField>
                    <FormField label="Desconto" htmlFor="discount" span={3} error={errors.discount}>
                        <CurrencyInput
                            value={data.discount}
                            onChange={(value) => setData('discount', value)}
                        />
                    </FormField>
                    <FormField label="Total do contrato" span={3}>
                        <p className="pt-2 text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">{formatMoney(total)}</p>
                    </FormField>
                </FormGrid>
            </FormSection>

            {isRental && !isEditing ? (
                <label className="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input
                        type="checkbox"
                        className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                        checked={Boolean(data.generate_first_invoice)}
                        onChange={(e) => setData('generate_first_invoice', e.target.checked)}
                    />
                    Desejo gerar a próxima fatura agora mesmo!
                </label>
            ) : null}

            <FormModalFooter>
                <div className="flex w-full flex-wrap items-center justify-end gap-3">
                    <SecondaryButton type="button" onClick={onCancel}>
                        Cancelar
                    </SecondaryButton>
                    <PrimaryButton type="button" onClick={submit} disabled={processing}>
                        {isEditing ? 'Salvar locação' : 'Cadastrar locação'}
                    </PrimaryButton>
                </div>
            </FormModalFooter>
        </form>
    );
}

export default RentalQuickForm;
