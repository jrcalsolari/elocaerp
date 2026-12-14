import { useConfirm } from '@/Components/ConfirmDialog';
import { toCalendarDateInput } from '@/utils/datetime';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import { textareaClasses } from '@/config/formClasses';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import PagedOperationalItems from '@/Components/Operation/PagedOperationalItems';
import RentalReturnSearchPicker from '@/Pages/Operation/RentalReturns/Partials/RentalReturnSearchPicker';
import RentalReturnSummaryPanel from '@/Pages/Operation/RentalReturns/Partials/RentalReturnSummaryPanel';
import { hideWhenSingleOption, useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { formatAssetOptionLabel } from '@/utils/rentalAssetSelection';
import { formatQty } from '@/utils/quantity';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useId, useMemo, useState } from 'react';

export function RentalReturnCreateForm({
    warehouses = [],
    rentalSearchTqlSchema = [],
    rentalSearchFieldLabels = {},
    rentalSearchFilters = {},
    relationKey = null,
    initialDocumentId = '',
    onCancel,
    cancelHref,
    onSuccess,
}) {
    const formId = useId();
    const confirm = useConfirm();
    const showEssentialCreate = useEssentialCreateMode(null);
    const [loadedRental, setLoadedRental] = useState(null);
    const [lookupError, setLookupError] = useState('');
    const [lookupLoading, setLookupLoading] = useState(false);
    const [showPicker, setShowPicker] = useState(!initialDocumentId);
    const [summaryOpen, setSummaryOpen] = useState(false);

    const form = useForm({
        commercial_document_id: initialDocumentId || '',
        shipment_id: '',
        warehouse_id: '',
        returned_at: toCalendarDateInput(),
        notes: '',
        items: [],
    });
    const { data, setData, processing, errors } = form;

    const shipmentOptions = useMemo(() => {
        if (!loadedRental?.shipments?.length) {
            return [];
        }

        return loadedRental.shipments.map((entry) => ({
            id: entry.id,
            name: entry.label,
        }));
    }, [loadedRental]);

    const showShipmentField = shipmentOptions.length > 1;

    useEffect(() => {
        if (warehouses.length === 1 && !data.warehouse_id) {
            setData('warehouse_id', warehouses[0].id);
        }
    }, [data.warehouse_id, setData, warehouses]);

    const applyLoadedRental = useCallback((rental) => {
        const returnableItems = (rental.items ?? []).filter((item) => item.available_quantity > 0);

        if (returnableItems.length === 0) {
            setLookupError('Não há itens em posse do cliente para esta locação.');
            setLoadedRental(null);
            setData((current) => ({
                ...current,
                commercial_document_id: '',
                shipment_id: '',
                items: [],
            }));
            setShowPicker(true);

            return;
        }

        setLoadedRental(rental);
        setLookupError('');
        setShowPicker(false);
        setData((current) => ({
            ...current,
            commercial_document_id: rental.id,
            shipment_id: returnableItems[0]?.shipment_id ?? rental.shipments?.[0]?.id ?? '',
            warehouse_id: returnableItems[0]?.warehouse_id
                ?? rental.warehouse_id
                ?? (warehouses.length === 1 ? warehouses[0].id : current.warehouse_id),
            items: returnableItems.map((item) => ({
                product_id: item.product_id,
                asset_id: item.asset_id ?? '',
                quantity: item.available_quantity,
                available_quantity: item.available_quantity,
                product_name: item.product_name,
                asset_label: item.asset_label,
                condition: 'good',
            })),
        }));
    }, [setData, warehouses]);

    const loadRentalById = useCallback(async (rentalId) => {
        if (!rentalId) {
            return;
        }

        setLookupLoading(true);
        setLookupError('');

        try {
            const { data: payload } = await axios.get(route('operation.rental-returns.lookup-rental'), {
                params: { id: rentalId },
            });

            if (!payload?.found) {
                setLookupError('Locação não encontrada.');
                return;
            }

            if (!payload?.rental) {
                setLookupError(payload.message ?? 'Não há itens em posse do cliente.');
                setLoadedRental(null);
                setData((current) => ({ ...current, commercial_document_id: rentalId, items: [] }));
                setShowPicker(true);
                return;
            }

            applyLoadedRental(payload.rental);
        } catch {
            setLookupError('Não foi possível carregar a locação.');
        } finally {
            setLookupLoading(false);
        }
    }, [applyLoadedRental, setData]);

    useEffect(() => {
        if (initialDocumentId) {
            loadRentalById(initialDocumentId);
        }
    }, [initialDocumentId, loadRentalById]);

    const handleSelectRental = (row) => {
        loadRentalById(row.id);
    };

    const handleChangeRental = () => {
        setShowPicker(true);
        setLoadedRental(null);
        setLookupError('');
        setData((current) => ({
            ...current,
            commercial_document_id: '',
            shipment_id: '',
            items: [],
        }));
    };

    const updateItem = (index, field, value) => {
        const items = [...data.items];
        items[index] = { ...items[index], [field]: value };
        setData('items', items);
    };

    const removeItem = (index) => {
        const items = [...data.items];
        items.splice(index, 1);
        setData('items', items.length ? items : []);
    };

    const submit = async (e) => {
        e.preventDefault();

        if ((data.items || []).length === 0) {
            return;
        }

        const rentalLabel = loadedRental?.number ?? 'esta locação';
        const confirmed = await confirm({
            title: `Receber ${data.items.length} item(ns)?`,
            message: `A locação ${rentalLabel} terá a devolução registrada no depósito de destino.`,
            confirmLabel: 'Registrar retorno',
            cancelLabel: 'Voltar',
        });

        if (!confirmed) {
            return;
        }

        applyRelationTransform(form, relationKey);
        form.transform((payload) => ({
            ...payload,
            items: (payload.items || []).map((item) => ({
                product_id: item.product_id,
                asset_id: item.asset_id || null,
                quantity: item.quantity,
                condition: item.condition,
            })),
        }));
        form.post(route('operation.rental-returns.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const summary = (
        <RentalReturnSummaryPanel rental={loadedRental} items={data.items} />
    );

    if (showPicker) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <RentalReturnSearchPicker
                    fullscreen
                    tqlSchema={rentalSearchTqlSchema}
                    fieldLabels={rentalSearchFieldLabels}
                    initialFilters={rentalSearchFilters}
                    selectedRentalId={loadedRental?.id ?? null}
                    onSelect={handleSelectRental}
                />
                {lookupLoading && <p className="mt-3 text-sm text-gray-500">Carregando locação…</p>}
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
                            {loadedRental?.number ?? 'Retorno'}
                        </span>
                        <span className="flex items-center gap-2">
                            <span className="text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                {data.items.length} item(s)
                            </span>
                            <i className={`fa-solid fa-chevron-${summaryOpen ? 'up' : 'down'} text-xs text-gray-400`} aria-hidden />
                        </span>
                    </button>
                    {summaryOpen && <div className="border-t border-gray-100 dark:border-gray-800">{summary}</div>}
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="space-y-4">
                    <FormSection
                        title="O que volta hoje"
                        icon="rotate-left"
                        description="Confira os itens em posse do cliente. Reduza a quantidade ou tire a linha para uma devolução parcial."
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
                                    <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{loadedRental?.customer?.name ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Data do retorno</dt>
                                    <dd className="mt-0.5">
                                        <TextInput
                                            id="returned_at"
                                            type="date"
                                            className="block w-full"
                                            value={data.returned_at}
                                            onChange={(e) => setData('returned_at', e.target.value)}
                                        />
                                        {/* QA2-COM-073: data anterior ao envio é recusada no campo. */}
                                        {errors.returned_at && (
                                            <p className="mt-1 text-sm text-red-600">{errors.returned_at}</p>
                                        )}
                                    </dd>
                                </div>
                            </dl>
                            <SecondaryButton type="button" onClick={handleChangeRental}>
                                Trocar locação
                            </SecondaryButton>
                        </div>

                        {lookupError ? (
                            <p className="mb-3 text-sm text-red-600 dark:text-red-400">{lookupError}</p>
                        ) : null}
                        {errors.commercial_document_id && (
                            <p className="mb-3 text-sm text-red-600">{errors.commercial_document_id}</p>
                        )}

                        {(showShipmentField || !hideWhenSingleOption(warehouses, showEssentialCreate)) && (
                            <FormGrid>
                                {showShipmentField ? (
                                    <FormField label="Envio vinculado" htmlFor="shipment_id" span={6} error={errors.shipment_id}>
                                        <EntityRelationField
                                            relationKey="shipment"
                                            value={data.shipment_id ?? ''}
                                            onChange={(val) => setData('shipment_id', val || null)}
                                            options={shipmentOptions}
                                            allowEmpty
                                        />
                                    </FormField>
                                ) : null}
                                {!hideWhenSingleOption(warehouses, showEssentialCreate) && (
                                    <FormField
                                        label="Depósito destino"
                                        htmlFor="warehouse_id"
                                        span={showShipmentField ? 6 : 6}
                                        required
                                        error={errors.warehouse_id}
                                    >
                                        <EntityRelationField
                                            relationKey="warehouse"
                                            value={data.warehouse_id ?? ''}
                                            onChange={(val) => setData('warehouse_id', val || null)}
                                            options={warehouses}
                                        />
                                    </FormField>
                                )}
                            </FormGrid>
                        )}
                    </FormSection>

                    <div data-tour-section="itens" className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                        <div className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                            <h2 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Itens devolvidos</h2>
                        </div>
                        {errors.items && (
                            <p className="px-4 pt-3 text-sm text-red-600">{errors.items}</p>
                        )}
                        {(data.items || []).length === 0 && (
                            <p className="px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                                Inclua ao menos um item em posse do cliente para registrar o retorno.
                            </p>
                        )}
                        <PagedOperationalItems items={data.items || []} resetKey={loadedRental?.id ?? ''} scopeLabel="retorno">
                            {(item, index) => {
                                const isSerialized = Boolean(item.asset_id);

                                return (
                                    <li key={`${item.product_id}-${item.asset_id ?? index}`} className="grid gap-3 px-4 py-3 lg:grid-cols-[minmax(0,1fr)_8rem_9rem_auto] lg:items-center">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                                {item.product_name || 'Item'}
                                            </p>
                                            <p className="text-xs text-gray-500">
                                                {isSerialized ? `${formatAssetOptionLabel({ serial_number: item.asset_label, asset_tag: item.asset_label })} · ` : ''}
                                                Em posse {formatQty(item.available_quantity)}
                                            </p>
                                            {errors[`items.${index}.asset_id`] && (
                                                <p className="mt-1 text-xs text-red-600">{errors[`items.${index}.asset_id`]}</p>
                                            )}
                                        </div>
                                        <div>
                                            <label className="mb-1 block text-xs text-gray-500" htmlFor={`return-qty-${index}`}>
                                                Quantidade
                                            </label>
                                            <TextInput
                                                id={`return-qty-${index}`}
                                                type="number"
                                                step="0.0001"
                                                min="0.0001"
                                                max={item.available_quantity || undefined}
                                                className="block w-full"
                                                value={item.quantity}
                                                onChange={(e) => updateItem(index, 'quantity', e.target.value)}
                                                required
                                                readOnly={isSerialized}
                                            />
                                            {errors[`items.${index}.quantity`] && (
                                                <p className="mt-1 text-xs text-red-600">{errors[`items.${index}.quantity`]}</p>
                                            )}
                                        </div>
                                        <div>
                                            <label className="mb-1 block text-xs text-gray-500" htmlFor={`return-condition-${index}`}>
                                                Condição
                                            </label>
                                            <Select
                                                id={`return-condition-${index}`}
                                                value={item.condition || 'good'}
                                                onChange={(e) => updateItem(index, 'condition', e.target.value)}
                                                required
                                            >
                                                <option value="good">Bom</option>
                                                <option value="damaged">Danificado</option>
                                                <option value="missing">Ausente</option>
                                            </Select>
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
                        title="Observações"
                        icon="comment"
                        persistKey="rental-return:notes"
                        errors={errors}
                        fields={['notes']}
                        summary={data.notes ? 'Com observações' : []}
                    >
                        <FormField label="Observações" htmlFor="notes" span={12} error={errors.notes}>
                            <textarea
                                id="notes"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                rows={2}
                                className={textareaClasses}
                            />
                        </FormField>
                    </FormDetailSection>
                </div>

                <div className="hidden lg:block">
                    <div className="sticky top-0">{summary}</div>
                </div>
            </div>

            <FormActions
                formId={formId}
                processing={processing || lookupLoading || data.items.length === 0}
                submitLabel="Registrar retorno"
                onCancel={onCancel}
                cancelHref={cancelHref}
            />
        </form>
    );
}
