import FormActions from '@/Components/Form/FormActions';
import { toCalendarDateInput } from '@/utils/datetime';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId } from 'react';

export default function FinancialTransferModal({ financialAccounts = [], onCancel, onSuccess }) {
    const formId = useId();
    const form = useForm({
        from_account_id: financialAccounts[0]?.id ?? '',
        to_account_id: financialAccounts[1]?.id ?? '',
        amount: '',
        transfer_date: toCalendarDateInput(),
        description: '',
    });
    const { data, setData, processing, errors } = form;

    const submit = (event) => {
        event.preventDefault();
        form.post(route('financial.transfers.store'), {
            preserveScroll: true,
            onSuccess,
        });
    };

    return (
        <form id={formId} onSubmit={submit} className="space-y-4">
            <FormGrid>
                <FormField label="Conta origem" htmlFor="from_account_id" required span={6} error={errors.from_account_id}>
                    <Select
                        id="from_account_id"
                        value={data.from_account_id}
                        onChange={(e) => setData('from_account_id', e.target.value)}
                        required
                    >
                        {financialAccounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Conta destino" htmlFor="to_account_id" required span={6} error={errors.to_account_id}>
                    <Select
                        id="to_account_id"
                        value={data.to_account_id}
                        onChange={(e) => setData('to_account_id', e.target.value)}
                        required
                    >
                        {financialAccounts.map((account) => (
                            <option key={account.id} value={account.id}>
                                {account.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
            </FormGrid>
            <FormGrid>
                <FormField label="Valor" htmlFor="amount" required span={4} error={errors.amount}>
                    <TextInput
                        id="amount"
                        type="number"
                        step="0.01"
                        min="0.01"
                        className="block w-full"
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                        required
                    />
                </FormField>
                <FormField label="Data" htmlFor="transfer_date" required span={4} error={errors.transfer_date}>
                    <TextInput
                        id="transfer_date"
                        type="date"
                        className="block w-full"
                        value={data.transfer_date}
                        onChange={(e) => setData('transfer_date', e.target.value)}
                        required
                    />
                </FormField>
            </FormGrid>
            <FormField label="Descrição" htmlFor="description" error={errors.description}>
                <TextInput
                    id="description"
                    className="block w-full"
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                />
            </FormField>
            <FormActions formId={formId} processing={processing} onCancel={onCancel} submitLabel="Transferir" />
        </form>
    );
}
