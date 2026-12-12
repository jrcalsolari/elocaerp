import Icon from '@/Components/Icon';
import TargetPicker from '@/Components/Integrations/Inbound/TargetPicker';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { useForm } from '@inertiajs/react';

const inputClass = 'w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100';

/**
 * Criação enxuta: nome, sistema de origem, destino e modo. O resto (de/para, ações, segurança) vem no editor,
 * que abre logo em seguida já com a URL e o segredo.
 */
export default function InboundWebhookCreateModal({ catalog, onClose, onCreated }) {
    const form = useForm({
        name: '',
        source_system: '',
        target_key: '',
        operation_mode: 'upsert',
        external_id_path: '$.id',
    });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('platform.inbound-webhooks.store'), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => onCreated?.(),
        });
    };

    const footer = (
        <div className="flex w-full items-center justify-end gap-2">
            <button type="button" onClick={onClose} className="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">
                Cancelar
            </button>
            <button
                type="submit"
                form="inbound-webhook-create"
                disabled={form.processing}
                className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50"
            >
                <Icon name={form.processing ? 'spinner' : 'wand-magic-sparkles'} className={form.processing ? 'animate-spin' : ''} />
                Criar e gerar URL
            </button>
        </div>
    );

    return (
        <FormModalLayout
            onClose={onClose}
            title="Novo webhook de entrada"
            subtitle="Gere uma URL segura para outro sistema enviar eventos que viram registros no ERP."
            icon="tower-broadcast"
            zIndex={220}
            mainClassName="w-full max-w-none"
            actions={footer}
        >
            <form id="inbound-webhook-create" onSubmit={submit} className="flex w-full flex-col gap-5 pb-6">
                <div className="grid gap-4 md:grid-cols-2">
                    <label className="block">
                        <span className="text-sm font-medium text-gray-700 dark:text-gray-200">Nome <span className="text-indigo-500">*</span></span>
                        <input autoFocus value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} placeholder="Pedidos da loja virtual" className={`mt-1 ${inputClass}`} />
                        {form.errors.name && <p className="mt-1 text-xs text-rose-600">{form.errors.name}</p>}
                    </label>
                    <label className="block">
                        <span className="text-sm font-medium text-gray-700 dark:text-gray-200">Sistema de origem <span className="text-indigo-500">*</span></span>
                        <input value={form.data.source_system} onChange={(event) => form.setData('source_system', event.target.value)} placeholder="Shopify, VTEX, CRM…" className={`mt-1 ${inputClass}`} />
                        {form.errors.source_system ? (
                            <p className="mt-1 text-xs text-rose-600">{form.errors.source_system}</p>
                        ) : (
                            <p className="mt-1 text-xs text-gray-500">Agrupa os vínculos de ID externo entre webhooks do mesmo sistema.</p>
                        )}
                    </label>
                </div>

                <div>
                    <p className="text-sm font-medium text-gray-700 dark:text-gray-200">O que o evento cria ou atualiza <span className="text-indigo-500">*</span></p>
                    <p className="mb-2 text-xs text-gray-500">Este é o destino principal. Depois você pode acrescentar ações com condições para alimentar outras entidades com o mesmo evento.</p>
                    <TargetPicker targets={catalog?.targets ?? []} value={form.data.target_key} onChange={(key) => form.setData('target_key', key)} />
                    {form.errors.target_key && <p className="mt-1 text-xs text-rose-600">{form.errors.target_key}</p>}
                </div>

                <div>
                    <p className="mb-2 text-sm font-medium text-gray-700 dark:text-gray-200">Quando o mesmo registro chegar de novo</p>
                    <div className="grid gap-2 sm:grid-cols-3">
                        {(catalog?.operationModes ?? []).map((mode) => (
                            <button
                                key={mode.value}
                                type="button"
                                onClick={() => form.setData('operation_mode', mode.value)}
                                className={`rounded-xl border p-3 text-left transition ${form.data.operation_mode === mode.value ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-500/20 dark:bg-indigo-950/40' : 'border-gray-200 hover:border-indigo-200 dark:border-gray-700'}`}
                            >
                                <span className="block text-sm font-semibold text-gray-900 dark:text-white">{mode.label}</span>
                                <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{mode.description}</span>
                            </button>
                        ))}
                    </div>
                </div>
            </form>
        </FormModalLayout>
    );
}
