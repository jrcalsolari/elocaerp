import Checkbox from '@/Components/Checkbox';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useId, useMemo } from 'react';

export default function TeamForm({ record, formOptions, onSuccess, onCancel }) {
    const formId = useId();
    const technicians = formOptions?.technicians ?? [];

    const form = useForm({
        name: record?.name ?? '',
        technician_ids: record?.technicians?.map((t) => t.id) ?? [],
    });

    const selectedSet = useMemo(() => new Set(form.data.technician_ids), [form.data.technician_ids]);

    const toggle = (id) => {
        const set = new Set(form.data.technician_ids);
        if (set.has(id)) {
            set.delete(id);
        } else {
            set.add(id);
        }
        form.setData('technician_ids', [...set]);
    };

    const selectAllTechnicians = () => {
        form.setData(
            'technician_ids',
            technicians.map((t) => t.id),
        );
    };

    const submit = (event) => {
        event.preventDefault();
        if (record?.id) {
            form.put(route('field.teams.update', record.id), { onSuccess });
            return;
        }
        form.post(route('field.teams.store'), { onSuccess });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Nome da equipe" htmlFor="name" span={12}>
                        <TextInput
                            id="name"
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            required
                        />
                    </FormField>
                </FormGrid>

                <FormField
                    label="Colaboradores"
                    hint="Técnicos de campo que fazem parte desta equipe."
                    span={12}
                    error={form.errors.technician_ids}
                >
                    {technicians.length === 0 ? (
                        <p className="text-sm text-gray-600 dark:text-gray-300">
                            Nenhum colaborador de campo cadastrado. Marque funcionários como técnicos em Parceiros → Funcionários.
                        </p>
                    ) : (
                        <>
                            <div className="mb-2 flex justify-end">
                                <button
                                    type="button"
                                    className="text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                                    onClick={selectAllTechnicians}
                                >
                                    Selecionar todos
                                </button>
                            </div>
                            <ul className="max-h-48 divide-y divide-gray-200 overflow-y-auto rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                                {technicians.map((t) => (
                                    <li key={t.id} className="px-4 py-2.5">
                                        <label className="flex cursor-pointer items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                            <Checkbox
                                                checked={selectedSet.has(t.id)}
                                                onChange={() => toggle(t.id)}
                                            />
                                            {t.name}
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </FormField>

                <FormActions formId={formId} processing={form.processing} submitLabel="Salvar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
