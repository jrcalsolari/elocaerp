import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { getFieldError } from '@/utils/formErrors';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export default function PdvScaleForm({
    record = null,
    branches = [],
    relationKey = 'pdvScale',
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);
    const [channelForm, setChannelForm] = useState({ branch_id: '', port: '', baud_rate: '', active: true });

    const form = useForm({
        name: '',
        model: '',
        protocol: 'stub',
        active: true,
    });

    useEffect(() => {
        if (!record) {
            return;
        }

        form.setData({
            name: record.name ?? '',
            model: record.model ?? '',
            protocol: record.protocol ?? 'stub',
            active: record.active ?? true,
        });
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();

        applyRelationTransform(form, relationKey);

        const options = {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        };

        if (isEdit) {
            form.put(route('settings.pdv-scales.update', record.id), options);
            return;
        }

        form.post(route('settings.pdv-scales.store'), options);
    };

    const addChannel = (e) => {
        e.preventDefault();

        router.post(route('settings.pdv-scales.channels.store', record.id), channelForm, {
            preserveScroll: true,
            onSuccess: () => setChannelForm({ branch_id: '', port: '', baud_rate: '', active: true }),
        });
    };

    const removeChannel = (channelId) => {
        router.delete(route('settings.pdv-scales.channels.destroy', channelId), { preserveScroll: true });
    };

    return (
        <div className="space-y-6">
            <form id="pdv-scale-form" onSubmit={submit} className="space-y-4">
                <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                    <TextInput
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'name'))}
                    />
                </FormField>
                <FormField label="Modelo" error={getFieldError(form.errors, 'model')}>
                    <TextInput
                        value={form.data.model}
                        onChange={(e) => form.setData('model', e.target.value)}
                    />
                </FormField>
                <FormField label="Protocolo" error={getFieldError(form.errors, 'protocol')}>
                    <TextInput value={form.data.protocol} disabled />
                </FormField>
                <ToggleSwitch
                    checked={form.data.active}
                    onChange={(checked) => form.setData('active', checked)}
                    label="Ativa"
                />
                <FormActions
                    formId="pdv-scale-form"
                    processing={form.processing}
                    submitLabel={isEdit ? 'Salvar balança' : 'Cadastrar balança'}
                    onCancel={onCancel}
                />
            </form>

            {isEdit && (
                <div className="space-y-4 border-t border-gray-200 pt-6 dark:border-gray-700">
                    <div>
                        <h3 className="font-medium text-gray-900 dark:text-gray-100">Canais de comunicação</h3>
                        <p className="mt-1 text-sm text-gray-500">
                            Vincule portas seriais/USB por filial. Integração hardware na v2.
                        </p>
                    </div>

                    {(record.channels ?? []).length > 0 && (
                        <ul className="space-y-2 text-sm">
                            {(record.channels ?? []).map((channel) => (
                                <li
                                    key={channel.id}
                                    className="flex items-center justify-between rounded-md border border-gray-200 px-3 py-2 dark:border-gray-700"
                                >
                                    <span>
                                        {channel.branch?.name ?? 'Todas filiais'}
                                        {' · '}
                                        Porta {channel.port ?? '—'}
                                        {channel.baud_rate ? ` · ${channel.baud_rate} baud` : ''}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => removeChannel(channel.id)}
                                        className="text-sm text-red-600 hover:underline"
                                    >
                                        Remover
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={addChannel} className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Filial">
                            <EntityRelationField
                                relationKey="branch"
                                value={channelForm.branch_id}
                                onChange={(val) => setChannelForm((prev) => ({ ...prev, branch_id: val ?? '' }))}
                                options={branches}
                                allowEmpty
                                placeholder="Todas"
                            />
                        </FormField>
                        <FormField label="Porta">
                            <TextInput
                                value={channelForm.port}
                                onChange={(e) => setChannelForm((prev) => ({ ...prev, port: e.target.value }))}
                                placeholder="COM1, /dev/ttyUSB0"
                            />
                        </FormField>
                        <FormField label="Baud rate">
                            <TextInput
                                value={channelForm.baud_rate}
                                onChange={(e) => setChannelForm((prev) => ({ ...prev, baud_rate: e.target.value }))}
                                placeholder="9600"
                            />
                        </FormField>
                        <div className="flex items-end">
                            <button
                                type="submit"
                                className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                            >
                                Adicionar canal
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </div>
    );
}
