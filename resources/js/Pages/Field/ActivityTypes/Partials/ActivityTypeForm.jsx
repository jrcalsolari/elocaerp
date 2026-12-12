import ColorInput from '@/Components/Form/ColorInput';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId } from 'react';

export default function ActivityTypeForm({ record, onSuccess, onCancel }) {
    const formId = useId();
    const form = useForm({
        name: record?.name ?? '',
        color: record?.color ?? '#3B82F6',
        default_duration_minutes: record?.default_duration_minutes ?? 60,
    });

    const submit = (event) => {
        event.preventDefault();
        if (record?.id) {
            form.put(route('field.activity-types.update', record.id), { onSuccess });
            return;
        }
        form.post(route('field.activity-types.store'), { onSuccess });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Nome" htmlFor="name" span={12} required>
                        <TextInput id="name" className="block w-full" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                    </FormField>
                    <FormField label="Cor" htmlFor="color" span={6} hint="Usada no calendário, listagens e nos apps de campo.">
                        <ColorInput
                            id="color"
                            value={form.data.color}
                            onChange={(color) => form.setData('color', color)}
                            hasError={Boolean(form.errors.color)}
                        />
                    </FormField>
                    <FormField label="Duração padrão (min)" htmlFor="default_duration_minutes" span={6}>
                        <TextInput id="default_duration_minutes" type="number" min={15} className="block w-full" value={form.data.default_duration_minutes} onChange={(e) => form.setData('default_duration_minutes', Number(e.target.value))} />
                    </FormField>
                </FormGrid>
                <FormActions formId={formId} processing={form.processing} submitLabel="Salvar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
