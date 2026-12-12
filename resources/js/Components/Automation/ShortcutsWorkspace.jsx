import FilterRows from '@/Components/Filters/FilterRows';
import { useConfirm } from '@/Components/ConfirmDialog';
import Icon from '@/Components/Icon';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import FilterScopeSelect from '@/Components/Automation/FilterScopeSelect';
import { describeFilterConfig } from '@/config/automationLabels';
import { scopeLabel } from '@/utils/automationFilterScopes';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export default function ShortcutsWorkspace({
    filterShortcuts,
    flowConditionSchema,
    filterScopeOptions = [],
    showForm = false,
    onOpenForm,
    onCloseForm,
}) {
    const confirm = useConfirm();

    return (
        <div data-tour="automation-shortcuts" className="flex flex-col gap-6">
            {showForm && (
                <ShortcutCreateForm
                    flowConditionSchema={flowConditionSchema}
                    filterScopeOptions={filterScopeOptions}
                    onCancel={onCloseForm}
                    onSuccess={onCloseForm}
                />
            )}

            {filterShortcuts.length === 0 ? (
                <div className="rounded-3xl border border-dashed border-gray-300 px-8 py-12 text-center dark:border-gray-600">
                    <Icon name="filter" className="mx-auto h-10 w-10 text-gray-300" />
                    <p className="mt-3 text-sm font-medium text-gray-800 dark:text-gray-200">Nenhum atalho salvo</p>
                    <p className="mt-1 text-sm text-gray-500">Use Novo atalho na barra acima ou salve direto na aba Campos do fluxo.</p>
                    <button
                        type="button"
                        onClick={onOpenForm}
                        className="mt-3 text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                    >
                        Novo atalho
                    </button>
                </div>
            ) : (
                <ul className="grid gap-4 md:grid-cols-2">
                    {filterShortcuts.map((shortcut) => (
                        <ShortcutCard
                            key={shortcut.id}
                            shortcut={shortcut}
                            flowConditionSchema={flowConditionSchema}
                            onDelete={async () => {
                                const ok = await confirm({
                                    title: 'Excluir atalho',
                                    message: `Remover «${shortcut.name}»? Só é possível se nenhum fluxo estiver usando este atalho.`,
                                    confirmLabel: 'Excluir',
                                    variant: 'danger',
                                });
                                if (ok) {
                                    router.delete(route('automation.filter-shortcuts.destroy', shortcut.id), {
                                        preserveScroll: true,
                                        only: ['filterShortcuts', 'flash'],
                                    });
                                }
                            }}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}

function ShortcutCard({ shortcut, flowConditionSchema, onDelete }) {
    const summary = useMemo(() => {
        if (shortcut.kind === 'fields' && shortcut.tql) {
            const short = shortcut.tql.length > 72 ? `${shortcut.tql.slice(0, 69)}…` : shortcut.tql;

            return `Campos: ${short}`;
        }

        return describeFilterConfig({
            mode: 'preset',
            preset_match: shortcut.preset_match,
            ...shortcut.filter,
        });
    }, [shortcut]);

    const scopeLabelText = scopeLabel(flowConditionSchema, shortcut.scope);

    return (
        <li className="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div>
                <h3 className="font-semibold text-gray-900 dark:text-white">{shortcut.name}</h3>
                {shortcut.description && (
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{shortcut.description}</p>
                )}
            </div>
            <p className="text-xs text-gray-600 dark:text-gray-300">
                <span className="font-medium">{scopeLabelText}</span>
                <span className="mx-1.5 text-gray-400">·</span>
                {summary}
            </p>
            <button
                type="button"
                onClick={() => void onDelete()}
                className="mt-auto self-start text-xs font-medium text-rose-600 hover:text-rose-500 dark:text-rose-400"
            >
                Excluir atalho
            </button>
        </li>
    );
}

function ShortcutCreateForm({ flowConditionSchema, filterScopeOptions, onCancel, onSuccess }) {
    const [scope, setScope] = useState('commercial_document');
    const form = useForm({
        name: '',
        description: '',
        scope: 'commercial_document',
        kind: 'fields',
        tql: '',
        preset_match: 'any',
    });

    const activeScope = flowConditionSchema?.[scope] ?? flowConditionSchema?.commercial_document ?? {};
    const schema = activeScope?.tqlSchema ?? { conditionFields: [], operators: {}, values: {} };
    const fieldLabels = activeScope?.fieldLabels ?? {};

    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, scope }));
        form.post(route('automation.filter-shortcuts.store'), {
            preserveScroll: true,
            only: ['filterShortcuts', 'flash'],
            onSuccess: () => {
                form.reset();
                onSuccess?.();
            },
        });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-2xl border border-indigo-200 bg-indigo-50/40 p-5 dark:border-indigo-900 dark:bg-indigo-950/20"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel value="Nome do atalho" />
                    <TextInput
                        className="mt-1 w-full"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        hasError={Boolean(form.errors.name)}
                    />
                </div>
                <div>
                    <InputLabel value="Descrição (opcional)" />
                    <TextInput
                        className="mt-1 w-full"
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </div>
            </div>

            <FilterScopeSelect
                flowConditionSchema={flowConditionSchema}
                filterScopeOptions={filterScopeOptions}
                value={scope}
                onChange={(next) => {
                    setScope(next);
                    form.setData('scope', next);
                    if (scope !== next) {
                        form.setData('tql', '');
                    }
                }}
            />

            <div className="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                <InputLabel value="Condição por campos" />
                {schema?.conditionFields?.length ? (
                    <FilterRows
                        schema={schema}
                        fieldLabels={fieldLabels}
                        value={form.data.tql}
                        onChange={(tql) => form.setData('tql', tql)}
                    />
                ) : (
                    <p className="text-xs text-gray-500">Carregando campos…</p>
                )}
            </div>

            <div className="flex flex-wrap gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                >
                    Salvar atalho
                </button>
                <button type="button" onClick={onCancel} className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium">
                    Cancelar
                </button>
            </div>
        </form>
    );
}