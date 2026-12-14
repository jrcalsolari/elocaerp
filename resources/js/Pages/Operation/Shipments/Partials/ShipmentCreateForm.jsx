import { useConfirm } from '@/Components/ConfirmDialog';
import { toCalendarDateInput } from '@/utils/datetime';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import { textareaClasses } from '@/config/formClasses';
import FormContextBar from '@/Components/Form/FormContextBar';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import { optionLabel } from '@/utils/formSummary';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import PagedOperationalItems from '@/Components/Operation/PagedOperationalItems';
import ShipmentAssetField from '@/Pages/Operation/Shipments/Partials/ShipmentAssetField';
import ShipmentRentalSearchPicker from '@/Pages/Operation/Shipments/Partials/ShipmentRentalSearchPicker';
import ShipmentSummaryPanel from '@/Pages/Operation/Shipments/Partials/ShipmentSummaryPanel';
import { hasChoice, useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { formatQty } from '@/utils/quantity';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useId, useMemo, useState } from 'react';

function isSerializedLine(item) {
    return item?.control_mode === 'serialized' && item?.rental_enabled !== false;
}

function tracksShipmentStock(item) {
    return item?.control_mode === 'quantity_tracked' && item?.tracks_stock !== false;
}

function stockBalanceKey(productId, warehouseId) {
    return `${productId}:${warehouseId}`;
}

function warehouseCanFulfill(warehouseId, items, stockByProductWarehouse) {
    return (items || []).filter(tracksShipmentStock).every((item) => {
        const balance = Number(stockByProductWarehouse[stockBalanceKey(item.product_id, warehouseId)] ?? 0);

        return balance + 0.0001 >= Number(item.quantity || 0);
    });
}

function resolveWarehouseId(preferredId, items, warehouses, stockByProductWarehouse) {
    if (preferredId && warehouseCanFulfill(preferredId, items, stockByProductWarehouse)) {
        return preferredId;
    }

    const available = (warehouses || []).find((warehouse) => warehouseCanFulfill(warehouse.id, items, stockByProductWarehouse));

    return available?.id || preferredId || (warehouses?.length === 1 ? warehouses[0].id : '');
}

function linesFromRental(rental) {
    return (rental?.items ?? []).map((item) => ({
        product_id: item.product_id ?? '',
        product_name: item.name ?? '',
        sku: item.sku ?? '',
        quantity: Number(item.quantity) || 1,
        max_quantity: Number(item.quantity) || 1,
        control_mode: item.control_mode ?? '',
        tracks_stock: item.tracks_stock !== false,
        rental_enabled: item.rental_enabled !== false,
        asset_id: '',
    }));
}

export function ShipmentCreateForm({
    warehouses = [],
    branches = [],
    carriers = [],
    stockByProductWarehouse = {},
    relationKey = null,
    initialDocumentId = '',
    onCancel,
    cancelHref,
    onSuccess,
}) {
    const formId = useId();
    const confirm = useConfirm();
    const form = useForm({
        commercial_document_id: initialDocumentId || '',
        branch_id: '',
        warehouse_id: '',
        carrier_id: '',
        scheduled_date: toCalendarDateInput(),
        notes: '',
        items: [],
    });
    const { data, setData, processing, errors } = form;
    const showEssentialCreate = useEssentialCreateMode(null);
    const [showPicker, setShowPicker] = useState(!initialDocumentId);
    const [loadedRental, setLoadedRental] = useState(null);
    const [lookupLoading, setLookupLoading] = useState(false);
    const [lookupError, setLookupError] = useState('');
    const [summaryOpen, setSummaryOpen] = useState(false);

    const requiresWarehouse = (data.items || []).some((item) => tracksShipmentStock(item));
    const missingSerializedAsset = (data.items || []).some((item) => isSerializedLine(item) && !item.asset_id);
    const takenAssetIds = useMemo(
        () => (data.items || []).map((item) => item.asset_id).filter(Boolean),
        [data.items],
    );

    const applyRental = useCallback((rental) => {
        const items = linesFromRental(rental);

        setLoadedRental(rental);
        setShowPicker(false);
        setLookupError('');
        setData((current) => ({
            ...current,
            commercial_document_id: rental.id,
            branch_id: rental.branch_id || current.branch_id || '',
            warehouse_id: resolveWarehouseId(
                rental.warehouse_id || current.warehouse_id || '',
                items,
                warehouses,
                stockByProductWarehouse,
            ),
            items,
        }));
    }, [setData, stockByProductWarehouse, warehouses]);

    const loadRental = useCallback(async (rentalId) => {
        if (!rentalId) {
            return;
        }

        setLookupLoading(true);
        setLookupError('');

        try {
            const { data: payload } = await axios.get(route('operation.shipments.lookup-rental'), {
                params: { id: rentalId },
            });

            if (!payload?.found || !payload.rental) {
                setLookupError(payload?.message || 'Esta locação não tem saldo para envio.');
                setShowPicker(true);

                return;
            }

            applyRental(payload.rental);
        } catch {
            setLookupError('Não foi possível carregar a locação.');
            setShowPicker(true);
        } finally {
            setLookupLoading(false);
        }
    }, [applyRental]);

    useEffect(() => {
        if (initialDocumentId) {
            loadRental(initialDocumentId);
        }
    }, [initialDocumentId, loadRental]);

    useEffect(() => {
        if (!showEssentialCreate) {
            return;
        }

        const patches = {};
        const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];

        if (!data.branch_id && mainBranch?.id) {
            patches.branch_id = mainBranch.id;
        }

        if (warehouses.length === 1 && !data.warehouse_id) {
            patches.warehouse_id = warehouses[0].id;
        }

        if (carriers.length === 1 && !data.carrier_id) {
            patches.carrier_id = carriers[0].id;
        }

        if (Object.keys(patches).length > 0) {
            setData((current) => ({ ...current, ...patches }));
        }
    }, [showEssentialCreate, branches, warehouses, carriers, data.branch_id, data.warehouse_id, data.carrier_id, setData]);

    const updateItem = (index, field, value) => {
        const items = [...data.items];
        items[index] = { ...items[index], [field]: value };
        setData('items', items);
    };

    const removeItem = (index) => {
        setData('items', data.items.filter((_, itemIndex) => itemIndex !== index));
    };

    const stockHint = (item) => {
        if (!tracksShipmentStock(item) || !data.warehouse_id) {
            return null;
        }

        const balance = stockByProductWarehouse[stockBalanceKey(item.product_id, data.warehouse_id)];

        if (balance === undefined || balance === null) {
            return 'Saldo no depósito: 0';
        }

        return `Saldo no depósito: ${Number(balance).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 4 })}`;
    };

    const clientStockError = (item) => {
        if (!tracksShipmentStock(item) || !data.warehouse_id) {
            return null;
        }

        const balance = Number(stockByProductWarehouse[stockBalanceKey(item.product_id, data.warehouse_id)] ?? 0);
        const quantity = Number(item.quantity ?? 0);

        if (Number.isFinite(quantity) && quantity > balance) {
            return 'Quantidade maior que o saldo disponível.';
        }

        return null;
    };

    const postShipment = () => {
        form.transform((payload) => ({
            ...payload,
            items: (payload.items || []).map((item) => ({
                product_id: item.product_id,
                quantity: item.quantity,
                asset_id: item.asset_id || null,
            })),
        }));

        applyRelationTransform(form, relationKey);

        form.post(route('operation.shipments.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const submit = async (e) => {
        e.preventDefault();

        if ((data.items || []).length === 0 || missingSerializedAsset || (data.items || []).some((item) => clientStockError(item))) {
            return;
        }

        const rentalLabel = loadedRental?.number ?? 'esta locação';
        const count = data.items.length;
        const confirmed = await confirm({
            title: `Enviar ${count} item(ns)?`,
            message: `A locação ${rentalLabel} terá a saída registrada no depósito de origem.`,
            confirmLabel: 'Registrar envio',
            cancelLabel: 'Voltar',
        });

        if (!confirmed) {
            return;
        }

        postShipment();
    };

    const hasClientStockError = (data.items || []).some((item) => clientStockError(item));
    const summary = <ShipmentSummaryPanel rental={loadedRental} items={data.items} />;

    if (showPicker) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <ShipmentRentalSearchPicker
                    fullscreen
                    selectedRentalId={loadedRental?.id ?? null}
                    onSelect={(row) => loadRental(row.id)}
                />
                {lookupLoading && <p className="mt-3 text-sm text-gray-500">Carregando itens da locação…</p>}
                {lookupError && <p className="mt-3 text-sm text-red-600">{lookupError}</p>}
            </div>
        );
    }

    return (
        <form id={formId} onSubmit={submit}>
            <div className="sticky top-0 z-10 mb-4 lg:hidden">
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <button
                        type="button"
                        className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left"
                        aria-expanded={summaryOpen}
                        onClick={() => setSummaryOpen((open) => !open)}
                    >
                        <span className="text-sm text-gray-600 dark:text-gray-300">
                            {loadedRental?.number ?? 'Envio'}
                        </span>
                        <span className="text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                            {data.items.length} item(s)
                        </span>
                    </button>
                    {summaryOpen && <div className="border-t border-gray-100 dark:border-gray-800">{summary}</div>}
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="space-y-4">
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
                                onChange: (val) => setData('branch_id', val || null),
                                error: errors.branch_id,
                                hidden: !hasChoice(branches),
                            },
                            {
                                key: 'warehouse_id',
                                id: 'warehouse_id',
                                label: 'Sai do depósito',
                                icon: 'warehouse',
                                relationKey: 'warehouse',
                                value: data.warehouse_id ?? '',
                                options: warehouses,
                                onChange: (val) => setData('warehouse_id', val || null),
                                allowEmpty: !requiresWarehouse,
                                error: errors.warehouse_id,
                                hidden: !hasChoice(warehouses) && !errors.warehouse_id,
                            },
                        ]}
                    />

                    <FormSection
                        title="O que sai hoje"
                        icon="truck"
                        dataTourSection="dados"
                        description="Confira os itens pendentes. Reduza a quantidade ou tire a linha para um envio parcial."
                        collapsible={false}
                    >
                        <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                            <dl className="grid gap-3 text-sm sm:grid-cols-3">
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Locação</dt>
                                    <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{loadedRental?.number ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Cliente</dt>
                                    <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{loadedRental?.customer_name ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Data prevista</dt>
                                    <dd className="mt-0.5">
                                        <TextInput
                                            id="scheduled_date"
                                            type="date"
                                            className="block w-full"
                                            value={data.scheduled_date}
                                            onChange={(e) => setData('scheduled_date', e.target.value)}
                                        />
                                    </dd>
                                </div>
                            </dl>
                            <SecondaryButton type="button" onClick={() => setShowPicker(true)}>
                                Trocar locação
                            </SecondaryButton>
                        </div>
                        {errors.commercial_document_id && (
                            <p className="mb-3 text-sm text-red-600">{errors.commercial_document_id}</p>
                        )}

                    </FormSection>

                    <div data-tour-section="itens" className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                        <div className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                            <h2 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Itens do envio</h2>
                        </div>
                        {errors.items && (
                            <p className="px-4 pt-3 text-sm text-red-600 dark:text-red-400">{errors.items}</p>
                        )}
                        {(data.items || []).length === 0 && (
                            <p className="px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                                Inclua ao menos um item da locação para registrar o envio.
                            </p>
                        )}
                        {missingSerializedAsset && (
                            <p className="px-4 pt-3 text-sm text-amber-700 dark:text-amber-300">
                                Escolha o equipamento de cada item seriado antes de registrar.
                            </p>
                        )}
                        <PagedOperationalItems items={data.items || []} resetKey={loadedRental?.id ?? ''} scopeLabel="envio">
                            {(item, index) => {
                                const serialized = isSerializedLine(item);
                                const stockMessage = stockHint(item);
                                const stockError = clientStockError(item);

                                return (
                                    <li key={`${item.product_id}-${index}`} className="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:items-center">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                                {item.product_name || 'Item'}
                                            </p>
                                            <p className="text-xs text-gray-500">
                                                {item.sku ? `${item.sku} · ` : ''}
                                                Pendente {formatQty(item.max_quantity)}
                                                {stockMessage ? ` · ${stockMessage}` : ''}
                                            </p>
                                            {serialized ? (
                                                <div className="mt-2">
                                                    <ShipmentAssetField
                                                        productId={item.product_id}
                                                        value={item.asset_id ?? ''}
                                                        label={item.asset_label ?? ''}
                                                        excludedIds={takenAssetIds}
                                                        onChange={(assetId, assetLabel) => {
                                                            const items = [...data.items];
                                                            items[index] = {
                                                                ...items[index],
                                                                asset_id: assetId,
                                                                asset_label: assetLabel,
                                                            };
                                                            setData('items', items);
                                                        }}
                                                    />
                                                    {errors[`items.${index}.asset_id`] && (
                                                        <p className="mt-1 text-xs text-red-600">{errors[`items.${index}.asset_id`]}</p>
                                                    )}
                                                </div>
                                            ) : null}
                                        </div>
                                        <div>
                                            <label className="mb-1 block text-xs text-gray-500" htmlFor={`shipment-qty-${index}`}>
                                                Quantidade
                                            </label>
                                            <TextInput
                                                id={`shipment-qty-${index}`}
                                                type="number"
                                                step="0.0001"
                                                min="0.0001"
                                                max={serialized ? 1 : item.max_quantity}
                                                className="block w-full"
                                                value={item.quantity}
                                                onChange={(e) => updateItem(index, 'quantity', e.target.value)}
                                                required
                                                readOnly={serialized}
                                            />
                                            {stockError ? (
                                                <p className="mt-1 text-xs text-red-600">{stockError}</p>
                                            ) : null}
                                        </div>
                                        <SecondaryButton type="button" onClick={() => removeItem(index)}>
                                            Tirar
                                        </SecondaryButton>
                                    </li>
                                );
                            }}
                        </PagedOperationalItems>
                    </div>

                    <FormDetailSection
                        title="Transporte e observações"
                        icon="truck-fast"
                        persistKey="shipment:transport"
                        errors={errors}
                        fields={['carrier_id', 'notes']}
                        summary={[
                            { label: 'Transportadora', value: optionLabel(carriers, data.carrier_id) },
                            data.notes ? 'Com observações' : null,
                        ]}
                    >
                        <FormGrid>
                            {carriers.length > 0 && (
                                <FormField label="Transportadora" htmlFor="carrier_id" span={6} error={errors.carrier_id}>
                                    <EntityRelationField
                                        relationKey="carrier"
                                        id="carrier_id"
                                        value={data.carrier_id ?? ''}
                                        onChange={(val) => setData('carrier_id', val || null)}
                                        options={carriers}
                                        allowEmpty
                                    />
                                </FormField>
                            )}
                            <FormField label="Observações" htmlFor="notes" span={12} error={errors.notes}>
                                <textarea
                                    id="notes"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                    rows={2}
                                    className={textareaClasses}
                                />
                            </FormField>
                        </FormGrid>
                    </FormDetailSection>
                </div>

                <div className="hidden lg:block">
                    <div className="sticky top-0">{summary}</div>
                </div>
            </div>

            <FormActions
                formId={formId}
                processing={processing || hasClientStockError || missingSerializedAsset || (data.items || []).length === 0}
                submitLabel="Registrar envio"
                onCancel={onCancel}
                cancelHref={cancelHref}
            />
        </form>
    );
}
