import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormChoiceChip from '@/Components/Form/FormChoiceChip';
import FormLayout from '@/Components/Form/FormLayout';
import FormSection from '@/Components/FormSection';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo, useState } from 'react';

export default function WebhookForm({ record = null, eventGroups = [], onCancel, onSuccess }) {
    const formId = useId();
    const isEdit = Boolean(record?.id);
    const hasSecret = Boolean(record?.has_secret);
    const [eventSearch, setEventSearch] = useState('');

    const defaultEvents = useMemo(() => {
        if (Array.isArray(record?.events) && record.events.length > 0) {
            return record.events;
        }

        const firstGroupEvent = eventGroups[0]?.events?.[0]?.value;

        return firstGroupEvent ? [firstGroupEvent] : [];
    }, [record?.events, eventGroups]);

    const form = useForm({
        url: '',
        events: defaultEvents,
        secret: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            url: record?.url ?? '',
            events: defaultEvents,
            secret: '',
            active: record?.active ?? true,
        });
        form.clearErrors();
        setEventSearch('');
    }, [record?.id, defaultEvents]);

    const selectedEvents = form.data.events ?? [];

    const filteredGroups = useMemo(() => {
        const term = eventSearch.trim().toLowerCase();

        if (!term) {
            return eventGroups;
        }

        return eventGroups
            .map((group) => ({
                ...group,
                events: (group.events ?? []).filter(
                    (event) =>
                        event.label.toLowerCase().includes(term)
                        || event.value.toLowerCase().includes(term),
                ),
            }))
            .filter((group) => (group.events ?? []).length > 0);
    }, [eventGroups, eventSearch]);

    const toggleEvent = (value) => {
        if (selectedEvents.includes(value)) {
            form.setData(
                'events',
                selectedEvents.filter((item) => item !== value),
            );

            return;
        }

        form.setData('events', [...selectedEvents, value]);
    };

    const toggleGroup = (groupEvents, selectAll) => {
        const values = groupEvents.map((event) => event.value);

        if (selectAll) {
            form.setData('events', [...new Set([...selectedEvents, ...values])]);

            return;
        }

        form.setData(
            'events',
            selectedEvents.filter((value) => !values.includes(value)),
        );
    };

    const isGroupFullySelected = (groupEvents) =>
        groupEvents.every((event) => selectedEvents.includes(event.value));

    const submit = (e) => {
        e.preventDefault();

        if (isEdit) {
            form.put(route('platform.webhooks.update', record.id), {
                preserveScroll: true,
                onSuccess,
            });

            return;
        }

        form.post(route('platform.webhooks.store'), {
            preserveScroll: true,
            onSuccess,
        });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="mx-auto max-w-6xl space-y-6 pb-2">
                <FormSection
                    title="Endpoint"
                    icon="link"
                    description="URL que receberá as entregas HTTP assinadas."
                    collapsible={false}
                >
                    <FormGrid>
                        <FormField
                            label="URL de destino"
                            htmlFor="url"
                            required
                            span={12}
                            error={getFieldError(form.errors, 'url')}
                        >
                            <TextInput
                                id="url"
                                type="url"
                                className="block w-full"
                                value={form.data.url}
                                onChange={(e) => form.setData('url', e.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'url'))}
                                placeholder="https://exemplo.com/integracoes/webhook"
                            />
                        </FormField>
                        <FormField
                            label={isEdit && hasSecret ? 'Novo segredo' : 'Segredo'}
                            htmlFor="secret"
                            span={8}
                            error={getFieldError(form.errors, 'secret')}
                            hint={
                                isEdit && hasSecret
                                    ? 'Já existe um segredo cadastrado. Deixe em branco para manter.'
                                    : 'Opcional. Assina as entregas (HMAC). Não será exibido novamente.'
                            }
                        >
                            <TextInput
                                id="secret"
                                type="password"
                                autoComplete="new-password"
                                className="block w-full"
                                value={form.data.secret}
                                onChange={(e) => form.setData('secret', e.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'secret'))}
                                placeholder={isEdit && hasSecret ? '••••••••' : ''}
                            />
                        </FormField>
                        <FormField label="Ativo" span={4}>
                            <div className="pt-2">
                                <ToggleSwitch
                                    label="Receber eventos"
                                    checked={Boolean(form.data.active)}
                                    onChange={(checked) => form.setData('active', checked)}
                                />
                            </div>
                        </FormField>
                    </FormGrid>
                </FormSection>

                <FormSection
                    title="Eventos inscritos"
                    icon="bolt"
                    description={`${selectedEvents.length} evento(s) selecionado(s). Marque os gatilhos que este endpoint deve receber.`}
                    collapsible={false}
                >
                    <div className="space-y-4">
                        <TextInput
                            type="search"
                            className="block w-full"
                            value={eventSearch}
                            onChange={(e) => setEventSearch(e.target.value)}
                            placeholder="Buscar evento por nome..."
                        />

                        {(getFieldError(form.errors, 'events') || getFieldError(form.errors, 'events.0')) && (
                            <p className="text-sm text-red-600 dark:text-red-400">
                                {getFieldError(form.errors, 'events') || getFieldError(form.errors, 'events.0')}
                            </p>
                        )}

                        <div className="grid gap-4 xl:grid-cols-2">
                            {filteredGroups.map((group) => {
                                const fullySelected = isGroupFullySelected(group.events ?? []);

                                return (
                                    <div
                                        key={group.key}
                                        className="rounded-xl border border-gray-100 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-950/40"
                                    >
                                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                            <p className="font-medium text-gray-900 dark:text-gray-100">{group.label}</p>
                                            <button
                                                type="button"
                                                className="text-sm font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                                                onClick={() => toggleGroup(group.events ?? [], !fullySelected)}
                                            >
                                                {fullySelected ? 'Limpar grupo' : 'Selecionar todos'}
                                            </button>
                                        </div>
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {(group.events ?? []).map((event) => (
                                                <FormChoiceChip
                                                    key={event.value}
                                                    label={event.label}
                                                    tone="indigo"
                                                    checked={selectedEvents.includes(event.value)}
                                                    onChange={() => toggleEvent(event.value)}
                                                />
                                            ))}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        {filteredGroups.length === 0 && (
                            <p className="text-sm text-gray-500 dark:text-gray-400">
                                Nenhum evento encontrado para &quot;{eventSearch}&quot;.
                            </p>
                        )}
                    </div>
                </FormSection>

                <FormActions formId={formId} processing={form.processing} onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
