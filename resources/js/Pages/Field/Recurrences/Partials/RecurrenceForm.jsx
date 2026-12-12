import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId } from 'react';

export default function RecurrenceForm({ record, formOptions, onSuccess, onCancel }) {
    const formId = useId();
    const form = useForm({
        name: record?.name ?? '',
        partner_id: record?.partner_id ?? '',
        field_activity_type_id: record?.field_activity_type_id ?? '',
        next_run_on: record?.next_run_on?.slice(0, 10) ?? '',
        rule: record?.rule ?? { interval_days: 30 },
    });

    const submit = (event) => {
        event.preventDefault();
        if (record?.id) {
            form.put(route('field.recurrences.update', record.id), { onSuccess });
            return;
        }
        form.post(route('field.recurrences.store'), { onSuccess });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Nome" htmlFor="name" span={12}>
                        <TextInput id="name" className="block w-full" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                    </FormField>
                    <FormField label="Cliente" htmlFor="partner_id" span={6}>
                        <Select id="partner_id" value={form.data.partner_id} onChange={(e) => form.setData('partner_id', e.target.value)}>
                            <option value="">Selecione</option>
                            {formOptions?.partners?.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Tipo de atividade" htmlFor="field_activity_type_id" span={6}>
                        <Select id="field_activity_type_id" value={form.data.field_activity_type_id} onChange={(e) => form.setData('field_activity_type_id', e.target.value)}>
                            <option value="">Selecione</option>
                            {formOptions?.activityTypes?.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Próxima execução" htmlFor="next_run_on" span={6}>
                        <TextInput id="next_run_on" type="date" className="block w-full" value={form.data.next_run_on} onChange={(e) => form.setData('next_run_on', e.target.value)} />
                    </FormField>
                    <FormField label="Intervalo (dias)" htmlFor="interval_days" span={6}>
                        <TextInput id="interval_days" type="number" min={1} className="block w-full" value={form.data.rule?.interval_days ?? 30} onChange={(e) => form.setData('rule', { ...form.data.rule, interval_days: Number(e.target.value) })} />
                    </FormField>
                </FormGrid>
                <FormActions formId={formId} processing={form.processing} submitLabel="Salvar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
