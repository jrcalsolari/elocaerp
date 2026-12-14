import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';

export default function OpenCashForm({
    register = null,
    autoPostOpeningToFinancial = false,
    onCancel,
    onSuccess,
}) {
    const form = useForm({
        pdv_register_id: register?.id ?? '',
        opening_balance: '0',
        post_to_financial: Boolean(autoPostOpeningToFinancial),
        notes: '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('platform.pdv.open-cash'), {
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        });
    };

    if (!register) {
        return (
            <p className="text-sm text-gray-500">Selecione um caixa para abrir o turno.</p>
        );
    }

    return (
        <form id="pdv-open-cash-form" onSubmit={submit} className="space-y-4">
            <div className="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm dark:border-gray-700 dark:bg-gray-800">
                <p className="font-medium text-gray-900 dark:text-gray-100">{register.name}</p>
                <p className="mt-1 text-gray-500">
                    {register.branch?.name}
                    {' · '}
                    {register.financial_account?.name}
                </p>
            </div>

            {getFieldError(form.errors, 'pdv_register_id') ? (
                <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300">
                    {getFieldError(form.errors, 'pdv_register_id')}
                </p>
            ) : null}

            <FormField label="Saldo inicial" error={getFieldError(form.errors, 'opening_balance')}>
                <TextInput
                    type="number"
                    step="0.01"
                    min="0"
                    value={form.data.opening_balance}
                    onChange={(e) => form.setData('opening_balance', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'opening_balance'))}
                />
            </FormField>

            <label className="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input
                    type="checkbox"
                    checked={form.data.post_to_financial}
                    onChange={(e) => form.setData('post_to_financial', e.target.checked)}
                />
                Lançar abertura no financeiro
            </label>

            <FormActions
                formId="pdv-open-cash-form"
                processing={form.processing}
                submitLabel="Abrir caixa e vender"
                onCancel={onCancel}
            />
        </form>
    );
}
