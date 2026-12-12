import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import Select from '@/Components/Form/Select';
import { useStatusCatalog } from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import ExpenseAllocationEditor, {
    allocationsFromPercentages,
    equalSplitAllocations,
} from '@/Pages/Field/Expenses/Partials/ExpenseAllocationEditor';
import { useForm, router } from '@inertiajs/react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';

function mapRecordAllocations(record) {
    return (record?.allocations ?? []).map((row) => ({
        commercial_document_id: row.commercial_document_id,
        field_visit_id: row.field_visit_id,
        amount: Number(row.amount),
        share_percent: Number(row.share_percent ?? 0),
        service_order_number: row.service_order?.number,
        visit_sequence: row.visit?.sequence,
    }));
}

export default function ExpenseForm({ record, formOptions, visitPickerOptions = [], onSuccess, onCancel }) {
    const statusCatalog = useStatusCatalog('field_expense');
    const formId = useId();
    const form = useForm({
        field_technician_id: record?.field_technician_id ?? '',
        field_visit_id: record?.field_visit_id ?? '',
        amount: record?.amount ?? '',
        description: record?.description ?? '',
        status: record?.status ?? 'draft',
        allocations: mapRecordAllocations(record),
    });

    const [localAllocations, setLocalAllocations] = useState(() => mapRecordAllocations(record));
    const lastTechnicianRef = useRef(form.data.field_technician_id);
    const loadedVisitsForRecord = useRef(false);

    useEffect(() => {
        if (!record?.field_technician_id || loadedVisitsForRecord.current) {
            return;
        }
        loadedVisitsForRecord.current = true;
        router.reload({
            only: ['visitPickerOptions'],
            data: { expense_technician_id: record.field_technician_id },
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
        });
    }, [record?.field_technician_id]);

    const visitsForTechnician = useMemo(
        () => visitPickerOptions.filter((v) => v.id),
        [visitPickerOptions],
    );

    useEffect(() => {
        if (form.data.field_technician_id === lastTechnicianRef.current) {
            return;
        }
        lastTechnicianRef.current = form.data.field_technician_id;

        if (!form.data.field_technician_id) {
            form.setData('field_visit_id', '');
            setLocalAllocations([]);
            return;
        }

        router.reload({
            only: ['visitPickerOptions'],
            data: { expense_technician_id: form.data.field_technician_id },
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
        });
    }, [form.data.field_technician_id]);

    const applyVisitCandidates = (visitId, amountOverride = null) => {
        const visit = visitsForTechnician.find((v) => v.id === visitId);
        if (!visit?.candidates?.length) {
            setLocalAllocations([]);
            form.setData('allocations', []);
            return;
        }

        const total = Number(amountOverride ?? form.data.amount) || 0;
        const rows = equalSplitAllocations(total, visit.candidates);
        setLocalAllocations(rows);
        form.setData('allocations', rows);
    };

    useEffect(() => {
        if (!form.data.field_visit_id) {
            return;
        }
        const visitStillValid = visitsForTechnician.some((v) => v.id === form.data.field_visit_id);
        if (!visitStillValid && visitsForTechnician.length > 0 && !record?.id) {
            form.setData('field_visit_id', '');
            setLocalAllocations([]);
        }
    }, [visitsForTechnician, form.data.field_visit_id, record?.id]);

    const onVisitChange = (visitId) => {
        form.setData('field_visit_id', visitId);
        applyVisitCandidates(visitId);
    };

    const onAmountBlur = () => {
        if (localAllocations.length === 0) {
            return;
        }
        const hasPercents = localAllocations.some((r) => Number(r.share_percent) > 0);
        const rows = hasPercents
            ? allocationsFromPercentages(form.data.amount, localAllocations)
            : equalSplitAllocations(Number(form.data.amount) || 0, localAllocations);
        setLocalAllocations(rows);
        form.setData('allocations', rows);
    };

    const onAllocationsChange = (rows) => {
        setLocalAllocations(rows);
        form.setData('allocations', rows);
    };

    const submit = (event) => {
        event.preventDefault();
        const payload = {
            ...form.data,
            allocations: localAllocations.map(({ commercial_document_id, field_visit_id, amount, share_percent }) => ({
                commercial_document_id,
                field_visit_id,
                amount,
                share_percent,
            })),
        };

        if (record?.id) {
            form.transform(() => payload).put(route('field.expenses.update', record.id), { onSuccess });
            return;
        }
        form.transform(() => payload).post(route('field.expenses.store'), { onSuccess });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Colaborador" htmlFor="field_technician_id" span={12}>
                        <Select
                            id="field_technician_id"
                            value={form.data.field_technician_id}
                            onChange={(e) => form.setData('field_technician_id', e.target.value)}
                            required
                        >
                            <option value="">Selecione</option>
                            {formOptions?.technicians?.map((t) => (
                                <option key={t.id} value={t.id}>{t.name}</option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField
                        label="Visita"
                        htmlFor="field_visit_id"
                        span={12}
                        hint="Visita em que a despesa ocorreu; as O.S. do mesmo dia e local entram no rateio."
                        error={form.errors.field_visit_id}
                    >
                        <Select
                            id="field_visit_id"
                            value={form.data.field_visit_id}
                            onChange={(e) => onVisitChange(e.target.value)}
                            required
                            disabled={!form.data.field_technician_id}
                        >
                            <option value="">
                                {form.data.field_technician_id ? 'Selecione a visita' : 'Escolha o colaborador primeiro'}
                            </option>
                            {visitsForTechnician.map((v) => (
                                <option key={v.id} value={v.id}>{v.label}</option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Valor total" htmlFor="amount" span={6} error={form.errors.amount}>
                        <TextInput
                            id="amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            className="block w-full"
                            value={form.data.amount}
                            onChange={(e) => form.setData('amount', e.target.value)}
                            onBlur={onAmountBlur}
                            required
                        />
                    </FormField>
                    <FormField label="Descrição" htmlFor="description" span={12}>
                        <TextInput
                            id="description"
                            className="block w-full"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            placeholder="Ex.: Combustível, pedágio, estacionamento"
                        />
                    </FormField>
                    {record?.id && (
                        <FormField label="Situação" htmlFor="status" span={6}>
                            <Select id="status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                {statusCatalog.options.map((option) => (
                                    <option key={option.value} value={option.value}>{option.label}</option>
                                ))}
                            </Select>
                        </FormField>
                    )}
                </FormGrid>

                <ExpenseAllocationEditor
                    allocations={localAllocations}
                    onChange={onAllocationsChange}
                    totalAmount={form.data.amount}
                    error={form.errors.allocations}
                />

                <FormActions formId={formId} processing={form.processing} submitLabel="Salvar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
