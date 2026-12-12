import FormActions from '@/Components/Form/FormActions';
import FormModalLayout from '@/Layouts/FormModalLayout';
import Icon from '@/Components/Icon';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

const sourceFieldOptions = [
    { value: 'document.number', label: 'Número do documento' },
    { value: 'document.total', label: 'Valor total' },
    { value: 'customer.name', label: 'Nome do cliente' },
    { value: 'carrier.id', label: 'ID da transportadora' },
];

const STEPS = [
    { id: 'access', title: 'Acesso', icon: 'key' },
    { id: 'action', title: 'Ação', icon: 'code' },
    { id: 'map', title: 'Campos', icon: 'table-columns' },
];

export default function ConnectionCreateModal({ show, onClose }) {
    const [step, setStep] = useState(0);
    const form = useForm({
        name: '',
        base_url: '',
        auth_type: 'bearer',
        token: '',
        action: {
            name: 'Enviar documento',
            http_method: 'POST',
            path: '/',
        },
        field_maps: [{ source_field: 'document.number', target_field: 'order_id', mode: 'map' }],
    });

    const updateMap = (index, key, value) => {
        const maps = [...form.data.field_maps];
        maps[index] = { ...maps[index], [key]: value };
        form.setData('field_maps', maps);
    };

    const addMapRow = () => {
        form.setData('field_maps', [
            ...form.data.field_maps,
            { source_field: 'document.total', target_field: '', mode: 'map' },
        ]);
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(route('automation.connections.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setStep(0);
                onClose();
            },
        });
    };

    const goNext = () => setStep((s) => Math.min(s + 1, STEPS.length - 1));
    const goBack = () => setStep((s) => Math.max(s - 1, 0));

    if (!show) {
        return null;
    }

    return (
        <FormModalLayout
            onClose={onClose}
            title="Nova conexão"
            subtitle="API externa com campos mapeados — o token fica criptografado no servidor."
            icon="plug"
            zIndex={220}
            mainClassName="w-full max-w-none"
        >
            <StepIndicator step={step} />
            <form id="automation-connection-create" onSubmit={submit} className="mt-4 flex flex-col gap-5 pb-4">
                {step === 0 && <AccessStep form={form} />}
                {step === 1 && <ActionStep form={form} />}
                {step === 2 && <MapStep maps={form.data.field_maps} updateMap={updateMap} onAddRow={addMapRow} />}

                <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                    <div className="flex gap-2">
                        {step > 0 && (
                            <button
                                type="button"
                                onClick={goBack}
                                className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                            >
                                Voltar
                            </button>
                        )}
                        {step < STEPS.length - 1 && (
                            <button
                                type="button"
                                onClick={goNext}
                                className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500"
                            >
                                Continuar
                            </button>
                        )}
                    </div>
                    {step === STEPS.length - 1 && (
                        <FormActions
                            formId="automation-connection-create"
                            processing={form.processing}
                            onCancel={onClose}
                            submitLabel="Salvar conexão"
                        />
                    )}
                </footer>
            </form>
        </FormModalLayout>
    );
}

function StepIndicator({ step }) {
    return (
        <ol className="flex gap-2">
            {STEPS.map((s, index) => {
                const active = index === step;
                const done = index < step;

                return (
                    <li
                        key={s.id}
                        className={`flex flex-1 items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium ${
                            active
                                ? 'border-indigo-300 bg-indigo-50 text-indigo-900 dark:border-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-100'
                                : done
                                  ? 'border-gray-200 bg-gray-50 text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200'
                                  : 'border-gray-100 bg-white text-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-500'
                        }`}
                    >
                        <Icon name={s.icon} className="h-3.5 w-3.5 shrink-0" />
                        <span className="truncate">{s.title}</span>
                    </li>
                );
            })}
        </ol>
    );
}

function AccessStep({ form }) {
    return (
        <div className="grid gap-4">
            <div>
                <InputLabel value="Nome em português" />
                <TextInput
                    className="mt-1 w-full"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    placeholder="Enviar venda aprovada para o ERP"
                    hasError={Boolean(form.errors.name)}
                />
                <InputError message={form.errors.name} className="mt-1" />
            </div>
            <div>
                <InputLabel value="URL base" />
                <TextInput
                    className="mt-1 w-full"
                    value={form.data.base_url}
                    onChange={(e) => form.setData('base_url', e.target.value)}
                    placeholder="https://api.exemplo.com"
                    hasError={Boolean(form.errors.base_url)}
                />
                <InputError message={form.errors.base_url} className="mt-1" />
            </div>
            <div>
                <InputLabel value="Token Bearer" />
                <TextInput
                    type="password"
                    className="mt-1 w-full"
                    value={form.data.token}
                    onChange={(e) => form.setData('token', e.target.value)}
                    hasError={Boolean(form.errors.token)}
                />
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">Nunca aparece de novo na tela depois de salvo.</p>
                <InputError message={form.errors.token} className="mt-1" />
            </div>
        </div>
    );
}

function ActionStep({ form }) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div className="sm:col-span-2">
                <InputLabel value="Nome da ação (vira ferramenta do agente)" />
                <TextInput
                    className="mt-1 w-full"
                    value={form.data.action.name}
                    onChange={(e) => form.setData('action', { ...form.data.action, name: e.target.value })}
                />
            </div>
            <div>
                <InputLabel value="Método HTTP" />
                <select
                    className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900"
                    value={form.data.action.http_method}
                    onChange={(e) => form.setData('action', { ...form.data.action, http_method: e.target.value })}
                >
                    {['GET', 'POST', 'PUT', 'PATCH'].map((m) => (
                        <option key={m} value={m}>
                            {m}
                        </option>
                    ))}
                </select>
            </div>
            <div>
                <InputLabel value="Caminho" />
                <TextInput
                    className="mt-1 w-full"
                    value={form.data.action.path}
                    onChange={(e) => form.setData('action', { ...form.data.action, path: e.target.value })}
                    placeholder="/pedidos"
                />
            </div>
        </div>
    );
}

function MapStep({ maps, updateMap, onAddRow }) {
    return (
        <div className="rounded-2xl border border-gray-200 bg-gray-50/80 p-4 dark:border-gray-700 dark:bg-gray-800/40">
            <div className="mb-3 flex items-center justify-between gap-2">
                <p className="text-sm font-medium text-gray-800 dark:text-gray-200">Mapeamento de campos</p>
                <button
                    type="button"
                    onClick={onAddRow}
                    className="text-xs font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                >
                    + Linha
                </button>
            </div>
            <div className="mb-2 hidden gap-2 text-xs font-medium text-gray-500 sm:grid sm:grid-cols-[1fr_auto_1fr]">
                <span>Gestão Hub</span>
                <span className="w-8" />
                <span>API externa</span>
            </div>
            <div className="flex flex-col gap-3">
                {maps.map((map, index) => (
                    <div key={index} className="grid items-center gap-2 sm:grid-cols-[1fr_auto_1fr]">
                        <select
                            className="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900"
                            value={map.source_field}
                            onChange={(e) => updateMap(index, 'source_field', e.target.value)}
                        >
                            {sourceFieldOptions.map((opt) => (
                                <option key={opt.value} value={opt.value}>
                                    {opt.label}
                                </option>
                            ))}
                        </select>
                        <Icon name="arrow-right" className="mx-auto h-4 w-4 text-indigo-400" />
                        <TextInput
                            value={map.target_field}
                            onChange={(e) => updateMap(index, 'target_field', e.target.value)}
                            placeholder="Nome do campo na API"
                        />
                    </div>
                ))}
            </div>
        </div>
    );
}
