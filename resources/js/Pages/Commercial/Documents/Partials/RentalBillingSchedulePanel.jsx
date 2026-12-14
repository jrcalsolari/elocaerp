import DropdownSelect from '@/Components/Form/DropdownSelect';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { BILLING_FREQUENCY_OPTIONS } from '@/config/quotationConversion';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';

/**
 * Locação em andamento sem ciclos de cobrança: programa o primeiro vencimento e a frequência.
 */
export default function RentalBillingSchedulePanel({ rental, onClose }) {
    const { data, setData, put, processing, errors } = useForm({
        billing_next_due_date: '',
        billing_frequency: '1 month',
        ...(onClose ? { _modal: 'show-rental', _record: rental.id } : {}),
    });

    const submit = (event) => {
        event.preventDefault();
        put(route('commercial.rentals.billing-schedule', rental.id), { preserveScroll: true });
    };

    return (
        <section className="rounded-xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-900/40 dark:bg-amber-950/20">
            <h3 className="text-sm font-semibold text-amber-900 dark:text-amber-100">
                Locação sem cobrança programada
            </h3>
            <p className="mt-1 text-sm text-amber-800/90 dark:text-amber-200/90">
                Nenhum ciclo de faturamento foi gerado para este contrato. Informe o primeiro vencimento para começar a cobrar.
            </p>

            <form onSubmit={submit} className="mt-4">
                <FormGrid>
                    <FormField
                        label="Primeiro vencimento"
                        htmlFor="billing_next_due_date"
                        span={6}
                        required
                        hint="Os demais vencimentos saem desta data."
                        error={getFieldError(errors, 'billing_next_due_date')}
                    >
                        <TextInput
                            id="billing_next_due_date"
                            type="date"
                            className="block w-full"
                            value={data.billing_next_due_date}
                            onChange={(event) => setData('billing_next_due_date', event.target.value)}
                        />
                    </FormField>
                    <FormField label="Repetir fatura" span={6} error={getFieldError(errors, 'billing_frequency')}>
                        <DropdownSelect
                            value={data.billing_frequency}
                            onChange={(value) => setData('billing_frequency', value)}
                            options={BILLING_FREQUENCY_OPTIONS}
                        />
                    </FormField>
                </FormGrid>
                <div className="mt-3 flex justify-end">
                    <PrimaryButton type="submit" disabled={processing || !data.billing_next_due_date}>
                        Programar cobrança
                    </PrimaryButton>
                </div>
            </form>
        </section>
    );
}
