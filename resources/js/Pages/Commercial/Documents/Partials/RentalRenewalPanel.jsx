import CurrencyInput from '@/Components/Form/CurrencyInput';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { addCalendarDays, formatDate } from '@/utils/datetime';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';

/**
 * QA2-COM-072 (RN-REC-02 a 05): renova a locação. Pede a nova data de fim e, se quiser, o valor do período
 * renovado; o modo (estender a data ou termo aditivo) vem da configuração da empresa.
 */
export default function RentalRenewalPanel({ rental, renewalMode = 'extend', onClose, onCancel, onDone }) {
    const currentEnd = rental.end_date ? String(rental.end_date).slice(0, 10) : null;
    const minDate = currentEnd ? addCalendarDays(currentEnd, 1) : undefined;
    const isAddendum = renewalMode === 'addendum';

    const { data, setData, post, processing, errors } = useForm({
        end_date: '',
        amount: '',
        notes: '',
        ...(onClose ? { _modal: 'show-rental', _record: rental.id } : {}),
    });

    const submit = (event) => {
        event.preventDefault();
        post(route('commercial.rentals.renew', rental.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                if (!page.props.errors || Object.keys(page.props.errors).length === 0) {
                    onDone?.();
                }
            },
        });
    };

    return (
        <section className="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-900/40 dark:bg-indigo-950/20">
            <h3 className="text-sm font-semibold text-indigo-900 dark:text-indigo-100">
                {isAddendum ? 'Renovar com termo aditivo' : 'Renovar locação'}
            </h3>
            <p className="mt-1 text-sm text-indigo-800/90 dark:text-indigo-200/90">
                {isAddendum
                    ? 'Registra um termo aditivo numerado com a nova vigência; os termos do contrato assinado ficam preservados.'
                    : 'Prorroga a data de fim do contrato.'}
                {' '}Os ciclos ainda não faturados acompanham a nova data; ciclo faturado não muda.
                {currentEnd ? ` Fim atual: ${formatDate(currentEnd)}.` : ''}
            </p>

            <form onSubmit={submit} className="mt-4">
                <FormGrid>
                    <FormField label="Nova data de fim" htmlFor="renew_end_date" span={4} required error={getFieldError(errors, 'end_date')}>
                        <TextInput
                            id="renew_end_date"
                            type="date"
                            className="block w-full"
                            min={minDate}
                            value={data.end_date}
                            onChange={(event) => setData('end_date', event.target.value)}
                        />
                    </FormField>
                    <FormField
                        label="Valor do período renovado"
                        htmlFor="renew_amount"
                        span={4}
                        hint="Vazio: valor diário do contrato × dias acrescidos."
                        error={getFieldError(errors, 'amount')}
                    >
                        <CurrencyInput
                            id="renew_amount"
                            value={data.amount}
                            onChange={(event) => setData('amount', event.target.value)}
                            hasError={Boolean(getFieldError(errors, 'amount'))}
                        />
                    </FormField>
                    <FormField label="Observação" htmlFor="renew_notes" span={4} error={getFieldError(errors, 'notes')}>
                        <TextInput
                            id="renew_notes"
                            className="block w-full"
                            value={data.notes}
                            onChange={(event) => setData('notes', event.target.value)}
                        />
                    </FormField>
                </FormGrid>
                <div className="mt-3 flex justify-end gap-2">
                    <SecondaryButton type="button" onClick={onCancel}>Voltar</SecondaryButton>
                    <PrimaryButton type="submit" disabled={processing || !data.end_date}>
                        {isAddendum ? 'Registrar aditivo' : 'Renovar'}
                    </PrimaryButton>
                </div>
            </form>
        </section>
    );
}
