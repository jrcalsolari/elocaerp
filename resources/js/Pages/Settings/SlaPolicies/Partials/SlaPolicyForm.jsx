import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

function resolveSourceTarget(input, priority) {
    if (input?.[priority] && typeof input[priority] === 'object') {
        return input[priority];
    }

    if (Array.isArray(input)) {
        return input.find((row) => row?.priority === priority) ?? null;
    }

    return null;
}

function normalizeTargets(source, fallback) {
    const base = fallback ?? {};
    const input = source ?? {};

    return Object.fromEntries(
        Object.keys(base).map((priority) => {
            const row = resolveSourceTarget(input, priority);

            return [
                priority,
                {
                    first_response_minutes: Number(
                        row?.first_response_minutes ?? base[priority]?.first_response_minutes ?? 60,
                    ),
                    resolution_minutes: Number(
                        row?.resolution_minutes ?? base[priority]?.resolution_minutes ?? 240,
                    ),
                },
            ];
        }),
    );
}

function normalizeFieldTargets(source, fallback) {
    const base = fallback ?? {};
    const input = source ?? {};

    return Object.fromEntries(
        Object.keys(base).map((priority) => {
            const row = input[priority] ?? {};

            return [
                priority,
                {
                    dispatch_minutes: Number(row.dispatch_minutes ?? base[priority]?.dispatch_minutes ?? 480),
                    on_site_minutes: Number(row.on_site_minutes ?? base[priority]?.on_site_minutes ?? 1440),
                },
            ];
        }),
    );
}

export default function SlaPolicyForm({
    priorities = [],
    defaultTargets = {},
    defaultFieldTargets = {},
    record = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);

    const initialTargets = useMemo(
        () => normalizeTargets(record?.targets, defaultTargets),
        [record?.id, defaultTargets],
    );

    const form = useForm({
        name: record?.name ?? '',
        is_default: record?.is_default ?? false,
        pause_on_waiting: record?.pause_on_waiting ?? true,
        use_business_hours: record?.use_business_hours ?? true,
        targets: initialTargets,
        field_targets: normalizeFieldTargets(record?.field_targets, defaultFieldTargets),
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            is_default: record?.is_default ?? false,
            pause_on_waiting: record?.pause_on_waiting ?? true,
            use_business_hours: record?.use_business_hours ?? true,
            targets: normalizeTargets(record?.targets, defaultTargets),
            field_targets: normalizeFieldTargets(record?.field_targets, defaultFieldTargets),
        });
        form.clearErrors();
    }, [record?.id, defaultTargets, defaultFieldTargets]);

    const updateFieldTarget = (priority, field, value) => {
        form.setData('field_targets', {
            ...form.data.field_targets,
            [priority]: {
                ...form.data.field_targets[priority],
                [field]: value === '' ? '' : Number(value),
            },
        });
    };

    const updateTarget = (priority, field, value) => {
        form.setData('targets', {
            ...form.data.targets,
            [priority]: {
                ...form.data.targets[priority],
                [field]: value === '' ? '' : Number(value),
            },
        });
    };

    const submit = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        };

        if (isEdit) {
            form.put(route('settings.sla-policies.update', record.id), options);
            return;
        }

        form.post(route('settings.sla-policies.store'), options);
    };

    return (
        <form id="sla-policy-form" onSubmit={submit} className="space-y-5">
            <FormGrid>
                <FormField label="Nome" required span={12} error={getFieldError(form.errors, 'name')}>
                    <TextInput
                        className="block w-full"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'name'))}
                        placeholder="Ex.: Padrão, Premium, Plantão"
                    />
                </FormField>
            </FormGrid>

            <ToggleGroup
                title="Comportamento"
                description="Regras globais aplicadas aos chamados que usam esta política."
            >
                <ToggleOption
                    label="Política padrão"
                    description="Usada automaticamente na abertura de novos chamados."
                    checked={form.data.is_default}
                    onChange={(checked) => form.setData('is_default', checked)}
                />
                <ToggleOption
                    label="Hora útil da filial"
                    description="Prazos contam apenas dentro da janela de atendimento da filial."
                    checked={form.data.use_business_hours}
                    onChange={(checked) => form.setData('use_business_hours', checked)}
                />
                <ToggleOption
                    label="Pausar em aguardando"
                    description="Relógio de resolução para quando o chamado está aguardando cliente/peça."
                    checked={form.data.pause_on_waiting}
                    onChange={(checked) => form.setData('pause_on_waiting', checked)}
                />
            </ToggleGroup>

            <FormSection
                title="Metas por prioridade"
                icon="clock"
                description="Prazos em minutos para 1ª resposta e resolução."
                collapsible={false}
            >
                <div className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                    <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                        <thead className="bg-gray-50 dark:bg-gray-800/60">
                            <tr>
                                <th className="px-3 py-2 text-left font-medium">Prioridade</th>
                                <th className="px-3 py-2 text-left font-medium">1ª resposta (min)</th>
                                <th className="px-3 py-2 text-left font-medium">Resolução (min)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                            {priorities.map((priority) => (
                                <tr key={priority.value}>
                                    <td className="px-3 py-2 font-medium text-gray-900 dark:text-gray-100">
                                        {priority.label}
                                    </td>
                                    <td className="px-3 py-2">
                                        <TextInput
                                            type="number"
                                            min="1"
                                            className="block w-full"
                                            value={form.data.targets[priority.value]?.first_response_minutes ?? ''}
                                            onChange={(e) =>
                                                updateTarget(priority.value, 'first_response_minutes', e.target.value)
                                            }
                                            hasError={Boolean(
                                                getFieldError(form.errors, `targets.${priority.value}.first_response_minutes`),
                                            )}
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <TextInput
                                            type="number"
                                            min="1"
                                            className="block w-full"
                                            value={form.data.targets[priority.value]?.resolution_minutes ?? ''}
                                            onChange={(e) =>
                                                updateTarget(priority.value, 'resolution_minutes', e.target.value)
                                            }
                                            hasError={Boolean(
                                                getFieldError(form.errors, `targets.${priority.value}.resolution_minutes`),
                                            )}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    Exemplos: 60 = 1 h · 480 = 8 h · 1440 = 24 h · 2880 = 48 h
                </p>
            </FormSection>

            <FormSection
                title="Field Service — despacho"
                icon="location-dot"
                description="Prazos para visitas de campo (minutos a partir do agendamento)."
                collapsible
            >
                <div className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                    <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                        <thead className="bg-gray-50 dark:bg-gray-800/60">
                            <tr>
                                <th className="px-3 py-2 text-left font-medium">Prioridade</th>
                                <th className="px-3 py-2 text-left font-medium">Despacho (min)</th>
                                <th className="px-3 py-2 text-left font-medium">No local (min)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                            {priorities.map((priority) => (
                                <tr key={`field-${priority.value}`}>
                                    <td className="px-3 py-2 font-medium">{priority.label}</td>
                                    <td className="px-3 py-2">
                                        <TextInput
                                            type="number"
                                            min="1"
                                            className="block w-full"
                                            value={form.data.field_targets[priority.value]?.dispatch_minutes ?? ''}
                                            onChange={(e) => updateFieldTarget(priority.value, 'dispatch_minutes', e.target.value)}
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <TextInput
                                            type="number"
                                            min="1"
                                            className="block w-full"
                                            value={form.data.field_targets[priority.value]?.on_site_minutes ?? ''}
                                            onChange={(e) => updateFieldTarget(priority.value, 'on_site_minutes', e.target.value)}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </FormSection>

            <FormActions formId="sla-policy-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
