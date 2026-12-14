import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { priceTablePurposeOptions } from '@/config/constants';
import { inputClasses } from '@/config/formClasses';
import { useFormModal } from '@/Layouts/FormModalLayout';
import PriceTableItemsEditor, { alignItemPeriods } from '@/Pages/Commercial/PriceTables/Partials/PriceTableItemsEditor';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { normalizePeriodBrackets } from '@/utils/priceTable';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo, useState } from 'react';

const toDateInput = (value) => (value ? String(value).slice(0, 10) : '');

function mapRecordItems(items = [], periodBrackets = [], purpose = 'sale') {
    return items.map((item) => {
        const mapped = {
            id: item.id,
            product_id: item.product_id,
            product_label: item.product
                ? `${item.product.name}${item.product.sku ? ` [${item.product.sku}]` : ''}`
                : '',
            product: item.product ?? null,
            unit_price: item.unit_price,
            periods: item.periods?.map((period) => ({
                up_to_days: period.up_to_days,
                unit_price: period.unit_price,
            })) ?? [],
        };

        if (purpose === 'rental') {
            return alignItemPeriods(mapped, periodBrackets);
        }

        return mapped;
    });
}

function PeriodBracketsEditor({ brackets, onChange, error }) {
    const [draftDays, setDraftDays] = useState('');
    const [draftError, setDraftError] = useState('');

    const addBracket = () => {
        const days = Number(draftDays);
        if (!Number.isInteger(days) || days <= 0) {
            setDraftError('Informe um número inteiro de dias (ex.: 7, 15, 30).');
            return;
        }

        onChange(normalizePeriodBrackets([...brackets, days]));
        setDraftDays('');
        setDraftError('');
    };

    const removeBracket = (days) => {
        onChange(brackets.filter((entry) => entry !== days));
    };

    return (
        <div className="rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 dark:border-indigo-900/50 dark:bg-indigo-950/20">
            <div className="mb-3">
                <p className="text-sm font-semibold text-indigo-900 dark:text-indigo-100">Faixas de período</p>
                <p className="text-xs text-gray-500 dark:text-gray-400">
                    Defina até quantos dias cada coluna de preço vale (ex.: 7, 15, 30).
                </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {brackets.map((days) => (
                    <span
                        key={days}
                        className="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-sm font-medium text-indigo-900 shadow-sm ring-1 ring-indigo-100 dark:bg-gray-900 dark:text-indigo-100 dark:ring-indigo-900/60"
                    >
                        Até {days} dias
                        <button
                            type="button"
                            className="text-indigo-400 hover:text-rose-500"
                            aria-label={`Remover faixa de ${days} dias`}
                            onClick={() => removeBracket(days)}
                        >
                            <i className="fa-solid fa-xmark" aria-hidden />
                        </button>
                    </span>
                ))}
                <div className="flex items-center gap-2">
                    <TextInput
                        type="number"
                        min={1}
                        step={1}
                        inputMode="numeric"
                        className="w-28"
                        placeholder="Dias"
                        value={draftDays}
                        onChange={(e) => {
                            setDraftDays(e.target.value);
                            setDraftError('');
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                addBracket();
                            }
                        }}
                    />
                    <SecondaryButton type="button" icon="fa-plus" onClick={addBracket}>
                        Adicionar faixa
                    </SecondaryButton>
                </div>
            </div>
            {draftError || error ? <p className="mt-2 text-sm text-rose-600">{draftError || error}</p> : null}
        </div>
    );
}

export function PriceTableForm({
    record = null,
    relationKey = null,
    onCancel,
    cancelHref,
    onSuccess,
}) {
    const formId = useId();
    const inModal = Boolean(useFormModal());
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        purpose: 'sale',
        currency: 'BRL',
        active: true,
        is_default: false,
        valid_from: '',
        valid_until: '',
        period_brackets: [],
        items: [],
    });

    const isRental = form.data.purpose === 'rental';
    const periodBrackets = useMemo(
        () => normalizePeriodBrackets(form.data.period_brackets),
        [form.data.period_brackets],
    );

    useEffect(() => {
        const purpose = record?.purpose ?? 'sale';
        const brackets = normalizePeriodBrackets(record?.period_brackets ?? []);

        form.setData({
            name: record?.name ?? '',
            purpose,
            currency: record?.currency ?? 'BRL',
            active: record?.active ?? true,
            is_default: record?.is_default ?? false,
            valid_from: toDateInput(record?.valid_from),
            valid_until: toDateInput(record?.valid_until),
            period_brackets: brackets,
            items: record?.items?.length ? mapRecordItems(record.items, brackets, purpose) : [],
        });
        form.clearErrors();
    }, [record?.id]);

    useEffect(() => {
        if (!isRental || !periodBrackets.length) {
            return;
        }

        form.setData('items', form.data.items.map((item) => alignItemPeriods(item, periodBrackets)));
    }, [periodBrackets.join(',')]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        const payload = {
            ...form.data,
            period_brackets: isRental ? periodBrackets : [],
            items: form.data.items
                .filter((item) => item.product_id)
                .map((item) => {
                    if (!isRental) {
                        return {
                            id: item.id,
                            product_id: item.product_id,
                            unit_price: item.unit_price,
                        };
                    }

                    const aligned = alignItemPeriods(item, periodBrackets);
                    const lastFilled = [...aligned.periods].reverse().find(
                        (period) => period.unit_price !== '' && period.unit_price !== null,
                    );

                    return {
                        id: item.id,
                        product_id: item.product_id,
                        unit_price: lastFilled?.unit_price ?? 0,
                        periods: aligned.periods,
                    };
                }),
        };

        form.transform(() => payload);

        if (isEdit) {
            form.put(route('commercial.price-tables.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
                onFinish: () => form.transform((data) => data),
            });
            return;
        }

        form.post(route('commercial.price-tables.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
            onFinish: () => form.transform((data) => data),
        });
    };

    const editWorkspace = isEdit && inModal;
    const fieldSpan = (span) => (editWorkspace ? 12 : span);

    return (
        <form
            id={formId}
            onSubmit={submit}
            className={editWorkspace
                ? 'flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto lg:grid lg:grid-cols-[19rem_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)] lg:overflow-hidden'
                : 'space-y-4'}
        >
            <div className={editWorkspace ? 'shrink-0 space-y-3 lg:min-h-0 lg:overflow-y-auto lg:pr-1' : 'shrink-0 space-y-4'}>
                {isEdit ? (
                <FormGrid>
                    <FormField label="Nome" required span={fieldSpan(6)} error={getFieldError(form.errors, 'name')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                        />
                    </FormField>
                    <FormField label="Tipo" required span={fieldSpan(3)} error={getFieldError(form.errors, 'purpose')}>
                        <select
                            className={`block w-full ${inputClasses}`}
                            value={form.data.purpose}
                            onChange={(e) => form.setData('purpose', e.target.value)}
                            disabled={isEdit}
                        >
                            {priceTablePurposeOptions.map((option) => (
                                <option key={option.value} value={option.value}>{option.label}</option>
                            ))}
                        </select>
                    </FormField>
                    <FormField label="Moeda" span={fieldSpan(3)} error={getFieldError(form.errors, 'currency')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.currency}
                            maxLength={3}
                            onChange={(e) => form.setData('currency', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'currency'))}
                        />
                    </FormField>
                    <FormField label="Válida de" span={fieldSpan(6)} error={getFieldError(form.errors, 'valid_from')}>
                        <TextInput
                            type="date"
                            className="block w-full"
                            value={form.data.valid_from}
                            onChange={(e) => form.setData('valid_from', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Válida até" span={fieldSpan(6)} error={getFieldError(form.errors, 'valid_until')}>
                        <TextInput
                            type="date"
                            className="block w-full"
                            value={form.data.valid_until}
                            onChange={(e) => form.setData('valid_until', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
                ) : (
                    <>
                        <FormGrid>
                            <FormField label="Tipo" required span={3} error={getFieldError(form.errors, 'purpose')}>
                                <select
                                    className={`block w-full ${inputClasses}`}
                                    value={form.data.purpose}
                                    onChange={(e) => form.setData('purpose', e.target.value)}
                                >
                                    {priceTablePurposeOptions.map((option) => (
                                        <option key={option.value} value={option.value}>{option.label}</option>
                                    ))}
                                </select>
                            </FormField>
                            <FormField label="Nome" required span={5} error={getFieldError(form.errors, 'name')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                                />
                            </FormField>
                            <FormField label="Válida de" span={2} error={getFieldError(form.errors, 'valid_from')}>
                                <TextInput type="date" className="block w-full" value={form.data.valid_from} onChange={(e) => form.setData('valid_from', e.target.value)} />
                            </FormField>
                            <FormField label="Válida até" span={2} error={getFieldError(form.errors, 'valid_until')}>
                                <TextInput type="date" className="block w-full" value={form.data.valid_until} onChange={(e) => form.setData('valid_until', e.target.value)} />
                            </FormField>
                        </FormGrid>
                        {isRental && (
                            <PeriodBracketsEditor
                                brackets={periodBrackets}
                                onChange={(next) => form.setData('period_brackets', next)}
                                error={getFieldError(form.errors, 'period_brackets')}
                            />
                        )}
                        <FormDetailSection
                            title="Moeda e padrão"
                            icon="coins"
                            persistKey="price-table:defaults"
                            errors={form.errors}
                            fields={['currency', 'is_default']}
                            summary={[form.data.currency, form.data.is_default ? 'Tabela padrão' : null]}
                        >
                            <FormGrid>
                                <FormField label="Moeda" span={4} error={getFieldError(form.errors, 'currency')}>
                                    <TextInput className="block w-full" value={form.data.currency} maxLength={3} onChange={(e) => form.setData('currency', e.target.value)} />
                                </FormField>
                            </FormGrid>
                            <div className="mt-4 flex flex-wrap items-center gap-6">
                                <ToggleSwitch label={isRental ? 'Tabela padrão de locação' : 'Tabela padrão de venda'} checked={Boolean(form.data.is_default)} onChange={(checked) => form.setData('is_default', checked)} />
                            </div>
                        </FormDetailSection>
                    </>
                )}

                {isEdit && (
                <>
                <div className="flex flex-wrap items-center gap-6">
                    <ToggleSwitch
                        label="Ativa"
                        checked={Boolean(form.data.active)}
                        onChange={(checked) => form.setData('active', checked)}
                    />
                    <ToggleSwitch
                        label={isRental ? 'Tabela padrão de locação' : 'Tabela padrão de venda'}
                        checked={Boolean(form.data.is_default)}
                        onChange={(checked) => form.setData('is_default', checked)}
                    />
                </div>

                {isRental && (
                    <PeriodBracketsEditor
                        brackets={periodBrackets}
                        onChange={(next) => form.setData('period_brackets', next)}
                        error={getFieldError(form.errors, 'period_brackets')}
                    />
                )}
                </>
                )}
            </div>

            {isEdit && (
            <PriceTableItemsEditor
                fill={editWorkspace}
                items={form.data.items}
                errors={form.errors}
                onChange={(items) => form.setData('items', items)}
                purpose={form.data.purpose}
                periodBrackets={periodBrackets}
            />
            )}

            <FormActions formId={formId} processing={form.processing} onCancel={onCancel} cancelHref={cancelHref} />
        </form>
    );
}

export function PriceTableCreateForm(props) {
    return <PriceTableForm {...props} />;
}
