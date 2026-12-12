import EntityRelationField from '@/Components/Form/EntityRelationField';
import { toCalendarDateInput } from '@/utils/datetime';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { inspectionStatusLabels } from '@/config/constants';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useId } from 'react';

const toDateInput = (value) => (value ? String(value).slice(0, 10) : '');

export function InspectionForm({
    returns = [],
    assets = [],
    record = null,
    relationKey = null,
    onCancel,
    cancelHref,
    onSuccess,
}) {
    const formId = useId();
    const isEdit = Boolean(record?.id);

    const form = useForm({
        return_id: null,
        asset_id: null,
        inspected_at: toCalendarDateInput(),
        notes: '',
        status: 'pending',
    });

    useEffect(() => {
        form.setData({
            return_id: record?.return_id ?? null,
            asset_id: record?.asset_id ?? null,
            inspected_at: toDateInput(record?.inspected_at) || toCalendarDateInput(),
            notes: record?.notes ?? '',
            status: record?.status ?? 'pending',
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('operation.inspections.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('operation.inspections.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id={formId} onSubmit={submit} className="space-y-4" data-tour-section="dados">
            <FormGrid>
                <FormField label="Retorno vinculado" htmlFor="return_id" span={6} error={getFieldError(form.errors, 'return_id')}>
                    <EntityRelationField
                        relationKey="returnEntry"
                        value={form.data.return_id ?? ''}
                        onChange={(val) => form.setData('return_id', val || null)}
                        options={returns}
                        allowEmpty
                        hasError={Boolean(getFieldError(form.errors, 'return_id'))}
                    />
                </FormField>
                <FormField label="Bem seriado" htmlFor="asset_id" span={6} error={getFieldError(form.errors, 'asset_id')}>
                    <EntityRelationField
                        relationKey="asset"
                        value={form.data.asset_id ?? ''}
                        onChange={(val) => form.setData('asset_id', val || null)}
                        options={assets}
                        allowEmpty
                        hasError={Boolean(getFieldError(form.errors, 'asset_id'))}
                    />
                </FormField>
                <FormField label="Data da vistoria" htmlFor="inspected_at" span={isEdit ? 4 : 3} error={getFieldError(form.errors, 'inspected_at')}>
                    <TextInput
                        id="inspected_at"
                        type="date"
                        className="block w-full"
                        value={form.data.inspected_at}
                        onChange={(e) => form.setData('inspected_at', e.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'inspected_at'))}
                    />
                </FormField>
                {isEdit && (
                    <FormField label="Situação" span={4} error={getFieldError(form.errors, 'status')}>
                        <Select
                            value={form.data.status}
                            onChange={(e) => form.setData('status', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'status'))}
                        >
                            {Object.entries(inspectionStatusLabels).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                )}
                <FormField label="Laudo / observações" htmlFor="notes" span={isEdit ? 4 : 9} error={getFieldError(form.errors, 'notes')}>
                    <textarea
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                        rows={3}
                        className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    />
                </FormField>
            </FormGrid>
            <FormActions
                formId={formId}
                processing={form.processing}
                submitLabel={isEdit ? 'Atualizar' : 'Registrar vistoria'}
                onCancel={onCancel}
                cancelHref={cancelHref}
            />
        </form>
    );
}

export function InspectionCreateForm(props) {
    return <InspectionForm {...props} />;
}
