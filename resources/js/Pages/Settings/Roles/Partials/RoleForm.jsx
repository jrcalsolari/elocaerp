import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormModalHeaderExtra from '@/Components/Form/FormModalHeaderExtra';
import { ToggleOption } from '@/Components/Form/ToggleGroup';
import FormSection from '@/Components/FormSection';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const FORM_TABS = [
    { id: 'geral', label: 'Identificação', icon: 'user-shield' },
    { id: 'permissoes', label: 'Permissões', icon: 'key' },
    { id: 'notificacoes', label: 'Notificações', icon: 'bell' },
];

const MODULE_LABELS = {
    cadastros: 'Cadastros',
    comercial: 'Comercial',
    operacao: 'Operação',
    financeiro: 'Financeiro',
    fiscal: 'Fiscal',
    estoque: 'Estoque',
    atendimento: 'Atendimento',
    pdv: 'PDV',
    configuracoes: 'Configurações',
    plataforma: 'Plataforma',
    inicio: 'Início',
};

function permissionsInResource(resource) {
    const prefix = resource.permissionPrefix ?? resource.key;

    return (resource.actions ?? []).map((action) => `${prefix}.${action.key}`);
}

function permissionsInModule(module) {
    const names = [];

    for (const resource of module.resources ?? []) {
        names.push(...permissionsInResource(resource));
    }

    return names;
}

function countSelected(names, selectedSet) {
    let n = 0;

    for (const name of names) {
        if (selectedSet.has(name)) {
            n += 1;
        }
    }

    return n;
}

function slugifyProfileName(value) {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 120);
}

function ModuleNavButton({ module, selected, total, active, onClick }) {
    const complete = total > 0 && selected === total;
    const partial = selected > 0 && selected < total;

    return (
        <button
            type="button"
            onClick={onClick}
            className={`flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-left text-sm transition ${
                active
                    ? 'bg-indigo-600 text-white shadow-sm'
                    : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800'
            }`}
        >
            <span className="min-w-0 truncate font-medium">{module.label}</span>
            <span
                className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ${
                    active
                        ? 'bg-white/20 text-white'
                        : complete
                          ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'
                          : partial
                            ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100'
                            : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'
                }`}
            >
                {selected}/{total}
            </span>
        </button>
    );
}

export default function RoleForm({
    permissionModules = [],
    notificationEvents = [],
    record = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);
    const locked = Boolean(record?.locked);
    const fullAccess = Boolean(record?.full_access);

    const form = useForm({
        name: '',
        label: '',
        permissions: [],
        notification_events: [],
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            label: record?.label ?? '',
            permissions: record?.permissions ?? [],
            notification_events: record?.notification_events ?? [],
        });
        form.clearErrors();
        setNameTouched(Boolean(record?.name));
    }, [record?.id]);

    const [activeTab, setActiveTab] = useState('geral');
    const [search, setSearch] = useState('');
    const [nameTouched, setNameTouched] = useState(false);
    const [activeModuleKey, setActiveModuleKey] = useState(null);

    const permissionSet = useMemo(() => new Set(form.data.permissions), [form.data.permissions]);

    const activeModules = useMemo(() => {
        const term = search.trim().toLowerCase();

        if (!term) {
            return permissionModules;
        }

        return permissionModules
            .map((module) => {
                const moduleMatch = module.label.toLowerCase().includes(term);

                const resources = (module.resources ?? []).filter((resource) => {
                    if (moduleMatch) {
                        return true;
                    }

                    if (resource.label.toLowerCase().includes(term)) {
                        return true;
                    }

                    return (resource.actions ?? []).some((action) =>
                        action.label.toLowerCase().includes(term),
                    );
                });

                if (resources.length === 0) {
                    return null;
                }

                return { ...module, resources };
            })
            .filter(Boolean);
    }, [permissionModules, search]);

    useEffect(() => {
        if (activeModules.length === 0) {
            setActiveModuleKey(null);
            return;
        }

        const exists = activeModules.some((module) => module.key === activeModuleKey);

        if (!exists) {
            setActiveModuleKey(activeModules[0].key);
        }
    }, [activeModules, activeModuleKey]);

    const activeModule = useMemo(
        () => activeModules.find((module) => module.key === activeModuleKey) ?? null,
        [activeModules, activeModuleKey],
    );

    const moduleStats = useMemo(() => {
        const stats = new Map();

        for (const module of activeModules) {
            const names = permissionsInModule(module);
            stats.set(module.key, {
                total: names.length,
                selected: countSelected(names, permissionSet),
            });
        }

        return stats;
    }, [activeModules, permissionSet]);

    const totalPermissionSlots = useMemo(() => {
        let n = 0;

        for (const module of activeModules) {
            n += permissionsInModule(module).length;
        }

        return n;
    }, [activeModules]);

    const setPermission = (permission, enabled) => {
        if (locked) {
            return;
        }

        const has = form.data.permissions.includes(permission);

        if (enabled && !has) {
            form.setData('permissions', [...form.data.permissions, permission]);
            return;
        }

        if (!enabled && has) {
            form.setData(
                'permissions',
                form.data.permissions.filter((item) => item !== permission),
            );
        }
    };

    const setManyPermissions = (names, enabled) => {
        if (locked) {
            return;
        }

        const current = new Set(form.data.permissions);

        if (enabled) {
            names.forEach((name) => current.add(name));
        } else {
            names.forEach((name) => current.delete(name));
        }

        form.setData('permissions', [...current]);
    };

    const setResourcePermissions = (resource, enabled) => {
        setManyPermissions(permissionsInResource(resource), enabled);
    };

    const setModulePermissions = (module, enabled) => {
        setManyPermissions(permissionsInModule(module), enabled);
    };

    const setNotification = (eventKey, enabled) => {
        if (locked) {
            return;
        }

        const has = form.data.notification_events.includes(eventKey);

        if (enabled && !has) {
            form.setData('notification_events', [...form.data.notification_events, eventKey]);
            return;
        }

        if (!enabled && has) {
            form.setData(
                'notification_events',
                form.data.notification_events.filter((item) => item !== eventKey),
            );
        }
    };

    const notificationGroups = useMemo(() => {
        const groups = new Map();

        for (const event of notificationEvents) {
            const moduleKey = event.module_key ?? 'outros';
            const label = MODULE_LABELS[moduleKey] ?? moduleKey;

            if (!groups.has(moduleKey)) {
                groups.set(moduleKey, { key: moduleKey, label, events: [] });
            }

            groups.get(moduleKey).events.push(event);
        }

        return [...groups.values()];
    }, [notificationEvents]);

    const submit = (event) => {
        event.preventDefault();

        const afterSave = onSuccess ?? onCancel;

        if (isEdit) {
            form.put(route('settings.roles.update', record.id), { preserveScroll: true, onSuccess: afterSave });

            return;
        }

        form.post(route('settings.roles.store'), { preserveScroll: true, onSuccess: afterSave });
    };

    const handleLabelChange = (value) => {
        form.setData({
            ...form.data,
            label: value,
            name: !isEdit && !nameTouched ? slugifyProfileName(value) : form.data.name,
        });
    };

    return (
        <form id="role-form" onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <FormModalHeaderExtra>
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {fullAccess ? (
                        <span className="rounded-full bg-violet-100 px-2.5 py-1 text-xs font-medium text-violet-800 dark:bg-violet-950/60 dark:text-violet-200">
                            Acesso total
                        </span>
                    ) : (
                        <span className="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            {form.data.permissions.length} de {totalPermissionSlots} ações
                        </span>
                    )}
                    <span className="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                        {form.data.notification_events.length} notificações
                    </span>
                </div>
            </FormModalHeaderExtra>

            <ModuleTabsShell tabs={FORM_TABS} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'geral' && (
                    <div className="space-y-5">
                        <FormSection
                            title="Dados do perfil"
                            icon="user-shield"
                            description="Nome exibido para administradores e identificador técnico usado pelo sistema."
                            collapsible={false}
                        >
                            <FormGrid className="gap-y-5">
                                <FormField
                                    label="Nome do perfil"
                                    required
                                    span={6}
                                    error={getFieldError(form.errors, 'label')}
                                    hint="Ex.: Vendedor, Financeiro, Estoquista"
                                >
                                    <TextInput
                                        className="block w-full text-base"
                                        value={form.data.label}
                                        onChange={(e) => handleLabelChange(e.target.value)}
                                        disabled={locked}
                                        hasError={Boolean(getFieldError(form.errors, 'label'))}
                                        placeholder="Como sua equipe verá este perfil"
                                    />
                                </FormField>
                                {!isEdit ? (
                                    <FormField
                                        label="Identificador interno"
                                        required
                                        span={6}
                                        error={getFieldError(form.errors, 'name')}
                                        hint="Minúsculas e underline; preenchido a partir do nome."
                                    >
                                        <TextInput
                                            className="block w-full font-mono text-base"
                                            value={form.data.name}
                                            onChange={(e) => {
                                                setNameTouched(true);
                                                form.setData('name', e.target.value);
                                            }}
                                            placeholder="ex.: vendedor"
                                            disabled={locked}
                                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                                        />
                                    </FormField>
                                ) : null}
                                {isEdit && record?.name ? (
                                    <FormField label="Identificador interno" span={6}>
                                        <p className="flex min-h-[42px] items-center rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 font-mono text-base text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                                            {record.name}
                                        </p>
                                    </FormField>
                                ) : null}
                            </FormGrid>
                        </FormSection>

                        {record?.is_system ? (
                            <div className="rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 text-sm text-amber-950 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100">
                                <i className="fa-solid fa-lock mr-2 opacity-70" aria-hidden />
                                Perfil do sistema: permissões fixas ou protegidas pelo Gestão Hub.
                            </div>
                        ) : null}
                    </div>
                )}

                {activeTab === 'permissoes' && (
                    <div className="space-y-4">
                        {fullAccess ? (
                            <div className="rounded-xl border border-violet-200 bg-violet-50/70 px-4 py-4 text-sm text-violet-950 dark:border-violet-900/40 dark:bg-violet-950/25 dark:text-violet-100">
                                <p className="font-medium">Acesso total implícito</p>
                                <p className="mt-1 text-violet-800/90 dark:text-violet-200/90">
                                    Administradores e perfis equivalentes não usam esta matriz — todas as telas e ações
                                    ficam liberadas.
                                </p>
                            </div>
                        ) : (
                            <>
                                <div className="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white/80 p-4 dark:border-gray-700 dark:bg-gray-900/40 lg:flex-row lg:items-end">
                                    <FormField label="Buscar tela ou ação" span={12} className="mb-0 min-w-0 flex-1">
                                        <TextInput
                                            className="block w-full"
                                            value={search}
                                            onChange={(e) => setSearch(e.target.value)}
                                            placeholder="Ex.: orçamento, NF-e, chamado…"
                                            disabled={locked}
                                        />
                                    </FormField>
                                </div>

                                {activeModules.length === 0 ? (
                                    <p className="text-sm text-gray-600 dark:text-gray-400">
                                        Nenhuma permissão encontrada para &quot;{search}&quot;.
                                    </p>
                                ) : (
                                    <div className="flex min-h-[min(520px,60vh)] flex-col gap-4 lg:flex-row lg:items-stretch">
                                        <nav
                                            className="flex shrink-0 flex-row gap-2 overflow-x-auto pb-1 lg:w-56 lg:flex-col lg:overflow-x-visible lg:overflow-y-auto lg:pb-0 lg:pr-1"
                                            aria-label="Áreas do sistema"
                                        >
                                            {activeModules.map((module) => {
                                                const stat = moduleStats.get(module.key) ?? { selected: 0, total: 0 };

                                                return (
                                                    <ModuleNavButton
                                                        key={module.key}
                                                        module={module}
                                                        selected={stat.selected}
                                                        total={stat.total}
                                                        active={module.key === activeModuleKey}
                                                        onClick={() => setActiveModuleKey(module.key)}
                                                    />
                                                );
                                            })}
                                        </nav>

                                        <div className="min-h-0 min-w-0 flex-1 overflow-y-auto rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-950/40">
                                            {activeModule ? (
                                                <div className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div>
                                                            <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                                                                {activeModule.label}
                                                            </h3>
                                                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                                                Telas e ações desta área do menu
                                                            </p>
                                                        </div>
                                                        {!locked ? (
                                                            <div className="flex gap-2 text-xs">
                                                                <button
                                                                    type="button"
                                                                    className="rounded-md bg-indigo-50 px-2.5 py-1.5 font-medium text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-950/50 dark:text-indigo-200 dark:hover:bg-indigo-950"
                                                                    onClick={() => setModulePermissions(activeModule, true)}
                                                                >
                                                                    Marcar área
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    className="rounded-md px-2.5 py-1.5 font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800"
                                                                    onClick={() => setModulePermissions(activeModule, false)}
                                                                >
                                                                    Limpar área
                                                                </button>
                                                            </div>
                                                        ) : null}
                                                    </div>
                                                </div>
                                            ) : null}

                                            <div className="space-y-4 p-4">
                                                {(activeModule?.resources ?? []).map((resource) => {
                                                    const resourceNames = permissionsInResource(resource);
                                                    const resourceSelected = countSelected(resourceNames, permissionSet);

                                                    return (
                                                        <div
                                                            key={resource.key}
                                                            className="rounded-lg border border-gray-100 p-4 dark:border-gray-800"
                                                        >
                                                            <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                                                                <div>
                                                                    <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                                                                        {resource.label}
                                                                    </p>
                                                                    <p className="text-xs text-gray-500 dark:text-gray-400">
                                                                        {resourceSelected}/{resourceNames.length} ações
                                                                    </p>
                                                                </div>
                                                                {!locked ? (
                                                                    <div className="flex gap-1.5 text-xs">
                                                                        <button
                                                                            type="button"
                                                                            className="rounded-md px-2 py-1 text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950/40"
                                                                            onClick={() =>
                                                                                setResourcePermissions(resource, true)
                                                                            }
                                                                        >
                                                                            Todas
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            className="rounded-md px-2 py-1 text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800"
                                                                            onClick={() =>
                                                                                setResourcePermissions(resource, false)
                                                                            }
                                                                        >
                                                                            Nenhuma
                                                                        </button>
                                                                    </div>
                                                                ) : null}
                                                            </div>
                                                            <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                                                {resource.actions.map((action) => {
                                                                    const permission = `${resource.permissionPrefix ?? resource.key}.${action.key}`;
                                                                    const checked =
                                                                        form.data.permissions.includes(permission);

                                                                    return (
                                                                        <ToggleOption
                                                                            key={permission}
                                                                            label={action.label}
                                                                            checked={checked}
                                                                            disabled={locked}
                                                                            onChange={(enabled) =>
                                                                                setPermission(permission, enabled)
                                                                            }
                                                                        />
                                                                    );
                                                                })}
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                )}

                {activeTab === 'notificacoes' && (
                    <div className="space-y-6">
                        <p className="text-sm text-gray-600 dark:text-gray-400">
                            Escolha quais eventos disparam aviso no sino para quem usa este perfil. Cada usuário ainda
                            pode silenciar itens em Meu perfil.
                        </p>
                        {notificationEvents.length === 0 ? (
                            <p className="text-sm text-gray-600 dark:text-gray-400">Nenhum evento configurável.</p>
                        ) : (
                            notificationGroups.map((group) => (
                                <div key={group.key}>
                                    <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {group.label}
                                    </p>
                                    <div className="grid gap-3 lg:grid-cols-2">
                                        {group.events.map((event) => {
                                            const checked = form.data.notification_events.includes(event.key);

                                            return (
                                                <ToggleOption
                                                    key={event.key ?? event.label}
                                                    label={event.label}
                                                    description={event.description}
                                                    checked={checked}
                                                    disabled={locked}
                                                    onChange={(enabled) => setNotification(event.key, enabled)}
                                                />
                                            );
                                        })}
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                )}
            </ModuleTabsShell>

            {!locked && <FormActions formId="role-form" processing={form.processing} onCancel={onCancel} />}
        </form>
    );
}
