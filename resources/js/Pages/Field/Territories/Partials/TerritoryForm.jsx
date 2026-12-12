import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId } from 'react';

export default function TerritoryForm({ onSuccess, onCancel }) {
    const formId = useId();
    const form = useForm({ name: '' });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('field.territories.store'), { onSuccess, onFinish: () => form.reset('name') });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Nome do território" htmlFor="name" span={12}>
                        <TextInput id="name" className="block w-full" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                    </FormField>
                </FormGrid>
                <FormActions formId={formId} processing={form.processing} submitLabel="Adicionar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
