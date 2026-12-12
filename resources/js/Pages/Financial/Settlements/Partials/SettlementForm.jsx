import CurrencyInput from '@/Components/Form/CurrencyInput';
import { toCalendarDateInput } from '@/utils/datetime';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { financialTitleDescriptor } from '@/utils/financialTitleDisplay';
import { formatMoney } from '@/utils/money';
import {
    accountDiffersFromBoleto,
    mergeAccountOptions,
    mergePaymentMethodOptions,
    resolveSettlementDefaults,
} from '@/utils/settlementDefaults';
import { hideWhenSingleOption } from '@/hooks/useEssentialCreateMode';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo } from 'react';

function remainingOf(title) {
    return Math.max(0, Number(title?.amount ?? 0) - Number(title?.paid_amount ?? 0));
}

function sourceTitles({ title, bulkTitles, openTitles, lockedTitleId }) {
    if (Array.isArray(bulkTitles) && bulkTitles.length > 0) {
        return bulkTitles;
    }

    if (title) {
        return [title];
    }

    const fallback = openTitles.find((row) => row.id === lockedTitleId) ?? openTitles[0];

    return fallback ? [fallback] : [];
}

export default function SettlementForm({
    openTitles = [],
    financialAccounts = [],
    paymentMethods = [],
    title = null,
    bulkTitles = null,
    defaultAmount = null,
    lockTitle = false,
    submitLabel = 'Registrar baixa',
    onCancel,
    onSuccess,
}) {
    const formId = useId();
    const isBulk = Array.isArray(bulkTitles) && bulkTitles.length > 0;
    const lockedTitleId = isBulk ? null : (title?.id ?? null);
    const initialTitleId = lockedTitleId ?? openTitles[0]?.id ?? null;
    const initialAmount = defaultAmount ?? (lockedTitleId
        ? remainingOf(title)
        : '');
    const bulkRemaining = useMemo(
        () => (isBulk ? bulkTitles.reduce((sum, row) => sum + remainingOf(row), 0) : 0),
        [isBulk, bulkTitles],
    );
    const bulkKey = isBulk ? bulkTitles.map((row) => row.id).join(',') : '';
    const titlesForDefaults = sourceTitles({
        title,
        bulkTitles,
        openTitles,
        lockedTitleId: initialTitleId,
    });
    const initialDefaults = resolveSettlementDefaults({
        title: titlesForDefaults[0] ?? null,
        bulkTitles: isBulk ? bulkTitles : null,
        paymentMethods,
    });
    const accountOptions = useMemo(
        () => mergeAccountOptions(financialAccounts, titlesForDefaults),
        [financialAccounts, titlesForDefaults],
    );
    const methodOptions = useMemo(
        () => mergePaymentMethodOptions(paymentMethods, titlesForDefaults),
        [paymentMethods, titlesForDefaults],
    );

    const form = useForm(isBulk
        ? {
            ids: bulkTitles.map((row) => row.id),
            financial_account_id: initialDefaults.financialAccountId,
            payment_method_id: initialDefaults.paymentMethodId,
            settled_at: toCalendarDateInput(),
            notes: '',
        }
        : {
            financial_title_id: initialTitleId,
            financial_account_id: initialDefaults.financialAccountId,
            payment_method_id: initialDefaults.paymentMethodId,
            amount: initialAmount === '' ? '' : String(initialAmount),
            settled_at: toCalendarDateInput(),
            notes: '',
        });

    useEffect(() => {
        const nextTitles = sourceTitles({
            title,
            bulkTitles,
            openTitles,
            lockedTitleId: lockedTitleId ?? openTitles[0]?.id ?? null,
        });
        const defaults = resolveSettlementDefaults({
            title: nextTitles[0] ?? null,
            bulkTitles: isBulk ? bulkTitles : null,
            paymentMethods,
        });

        if (isBulk) {
            form.setData({
                ids: bulkTitles.map((row) => row.id),
                financial_account_id: defaults.financialAccountId,
                payment_method_id: defaults.paymentMethodId,
                settled_at: toCalendarDateInput(),
                notes: '',
            });
            form.clearErrors();
            return;
        }

        form.setData({
            financial_title_id: lockedTitleId ?? openTitles[0]?.id ?? null,
            financial_account_id: defaults.financialAccountId,
            payment_method_id: defaults.paymentMethodId,
            amount: initialAmount === '' ? '' : String(initialAmount),
            settled_at: toCalendarDateInput(),
            notes: '',
        });
        form.clearErrors();
    }, [title?.id, lockedTitleId, bulkKey]);

    const selectedTitles = isBulk
        ? bulkTitles
        : sourceTitles({
            title,
            bulkTitles: null,
            openTitles,
            lockedTitleId: form.data.financial_title_id,
        });
    const paymentMethodMissing = !form.data.payment_method_id;
    const boletoAccountHint = accountDiffersFromBoleto(form.data.financial_account_id, selectedTitles)
        ? (isBulk
            ? 'A conta selecionada é diferente do banco do boleto de um ou mais títulos.'
            : 'Conta diferente do banco do boleto deste título.')
        : undefined;

    const applyTitleDefaults = (nextTitleId) => {
        const nextTitle = openTitles.find((row) => row.id === nextTitleId) ?? title;
        const defaults = resolveSettlementDefaults({
            title: nextTitle ?? null,
            paymentMethods,
        });

        form.setData({
            ...form.data,
            financial_title_id: nextTitleId,
            financial_account_id: defaults.financialAccountId,
            payment_method_id: defaults.paymentMethodId,
        });
    };

    const submit = (e) => {
        e.preventDefault();

        if (paymentMethodMissing) {
            form.setError('payment_method_id', 'Selecione a forma de pagamento.');
            return;
        }

        if (isBulk) {
            form.post(route('financial.settlements.bulk-store'), {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset('notes');
                    onSuccess?.();
                },
            });
            return;
        }

        form.post(route('financial.settlements.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('notes');
                onSuccess?.();
            },
        });
    };

    const hideAccountField = hideWhenSingleOption(accountOptions, lockTitle) && Boolean(form.data.financial_account_id);
    const hidePaymentField = hideWhenSingleOption(methodOptions, lockTitle) && Boolean(form.data.payment_method_id);

    return (
        <form id={formId} onSubmit={submit} className="space-y-4">
            <FormGrid>
                {isBulk && (
                    <FormField label="Títulos selecionados" span={12} error={getFieldError(form.errors, 'ids')}>
                        <p className="text-sm text-gray-700 dark:text-gray-300">
                            {bulkTitles.length} título(s) · total a baixar {formatMoney(bulkRemaining)}
                        </p>
                    </FormField>
                )}
                {!isBulk && !lockTitle && (
                    <FormField label="Título" required span={12} error={getFieldError(form.errors, 'financial_title_id')}>
                        <EntityRelationField
                            relationKey="financialTitle"
                            value={form.data.financial_title_id ?? ''}
                            onChange={(val) => applyTitleDefaults(val || null)}
                            options={openTitles}
                            hasError={Boolean(getFieldError(form.errors, 'financial_title_id'))}
                        />
                    </FormField>
                )}
                {!isBulk && lockTitle && title && (
                    <FormField label="Título" span={12}>
                        <p className="text-sm text-gray-700 dark:text-gray-300">{financialTitleDescriptor(title)}</p>
                    </FormField>
                )}
                {!hideAccountField && (
                <FormField
                    label="Conta financeira"
                    span={6}
                    error={getFieldError(form.errors, 'financial_account_id')}
                    hint={boletoAccountHint}
                >
                    <EntityRelationField
                        relationKey="financialAccount"
                        value={form.data.financial_account_id ?? ''}
                        onChange={(val) => form.setData('financial_account_id', val || null)}
                        options={accountOptions}
                        allowEmpty
                    />
                </FormField>
                )}
                {!hidePaymentField && (
                <FormField
                    label="Forma de pagamento"
                    required
                    span={6}
                    error={getFieldError(form.errors, 'payment_method_id')}
                >
                    <EntityRelationField
                        relationKey="paymentMethod"
                        value={form.data.payment_method_id ?? ''}
                        onChange={(val) => form.setData('payment_method_id', val || null)}
                        options={methodOptions}
                        allowEmpty
                        required
                        emptyLabel="Selecione"
                    />
                </FormField>
                )}
                {!isBulk && (
                    <FormField label="Valor" required span={6} error={getFieldError(form.errors, 'amount')}>
                        <CurrencyInput
                            className="block w-full"
                            value={form.data.amount}
                            onChange={(e) => form.setData('amount', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'amount'))}
                        />
                    </FormField>
                )}
                <FormField label="Data da baixa" required span={6} error={getFieldError(form.errors, 'settled_at')}>
                    <TextInput
                        type="date"
                        className="block w-full"
                        value={form.data.settled_at}
                        onChange={(e) => form.setData('settled_at', e.target.value)}
                    />
                </FormField>
                <FormField label="Observações" span={12} error={getFieldError(form.errors, 'notes')}>
                    <TextInput
                        className="block w-full"
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                </FormField>
            </FormGrid>
            <FormActions
                formId={formId}
                processing={
                    form.processing
                    || paymentMethodMissing
                    || (!isBulk && !lockTitle && openTitles.length === 0)
                    || (isBulk && bulkTitles.length === 0)
                }
                submitLabel={submitLabel}
                onCancel={onCancel}
            />
        </form>
    );
}
