import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId } from 'react';

export default function AbsenceForm({ technicians = [], onSuccess, onCancel }) {
    const formId = useId();
    const form = useForm({
        field_technician_id: '',
        starts_at: '',
        ends_at: '',
        reason: '',
    });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('field.absences.store'), { onSuccess, onFinish: () => form.reset() });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Colaborador" htmlFor="field_technician_id" span={12}>
                        <Select id="field_technician_id" value={form.data.field_technician_id} onChange={(e) => form.setData('field_technician_id', e.target.value)} required>
                            <option value="">Selecione</option>
                            {technicians.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Início" htmlFor="starts_at" span={6}>
                        <TextInput id="starts_at" type="datetime-local" className="block w-full" value={form.data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} required />
                    </FormField>
                    <FormField label="Fim" htmlFor="ends_at" span={6}>
                        <TextInput id="ends_at" type="datetime-local" className="block w-full" value={form.data.ends_at} onChange={(e) => form.setData('ends_at', e.target.value)} required />
                    </FormField>
                    <FormField label="Motivo" htmlFor="reason" span={12}>
                        <TextInput id="reason" className="block w-full" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                    </FormField>
                </FormGrid>
                <FormActions formId={formId} processing={form.processing} submitLabel="Registrar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
