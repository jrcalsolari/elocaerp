import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId } from 'react';

export default function PendingForm({ record, onSuccess, onCancel }) {
    const formId = useId();
    const form = useForm({
        title: record?.title ?? '',
        description: record?.description ?? '',
        status: record?.status ?? 'open',
        due_at: record?.due_at?.slice?.(0, 10) ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        if (record?.id) {
            form.put(route('field.pendings.update', record.id), { onSuccess });
            return;
        }
        form.post(route('field.pendings.store'), { onSuccess });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Título" htmlFor="title" span={12}>
                        <TextInput id="title" className="block w-full" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                    </FormField>
                    <FormField label="Vencimento" htmlFor="due_at" span={6}>
                        <TextInput id="due_at" type="date" className="block w-full" value={form.data.due_at} onChange={(e) => form.setData('due_at', e.target.value)} />
                    </FormField>
                    {record?.id && (
                        <FormField label="Situação" htmlFor="status" span={6}>
                            <TextInput id="status" className="block w-full" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} />
                        </FormField>
                    )}
                    <FormField label="Descrição" htmlFor="description" span={12}>
                        <textarea id="description" rows={4} className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </FormField>
                </FormGrid>
                <FormActions formId={formId} processing={form.processing} submitLabel="Salvar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
