import StatusDefinitionListAssistant from '@/Components/Ai/StatusDefinitionListAssistant';
import Icon from '@/Components/Icon';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import StatusBadge from '@/Components/StatusBadge';
import { useConfirm } from '@/Components/ConfirmDialog';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import AppShell from '@/Layouts/AppShell';
import StatusBoard from '@/Pages/Settings/Statuses/Partials/StatusBoard';
import StatusForm, { CATEGORY_META } from '@/Pages/Settings/Statuses/Partials/StatusForm';
import StatusWorkflowMatrix from '@/Pages/Settings/Statuses/Partials/StatusWorkflowMatrix';
import { Head, router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const moduleOnly = ['filters', 'selectedModule', 'moduleSituations', 'moduleSummaries', 'workflow', 'modalProps'];
const CATEGORY_ORDER = ['todo', 'in_progress', 'done', 'cancelled'];

const VIEWS = [
    { id: 'list', label: 'Lista', icon: 'list' },
    { id: 'board', label: 'Quadro', icon: 'table-columns' },
    { id: 'flow', label: 'Fluxo', icon: 'diagram-project' },
];

const GROUP_ICONS = {
    Comercial: 'handshake',
    Operação: 'truck',
    Financeiro: 'wallet',
    Campo: 'location-dot',
    Cadastros: 'address-book',
    Integrações: 'plug',
};

function selectModule(entityType) {
    reloadListData({ entity_type: entityType }, moduleOnly);
}

/** Coluna esquerda: módulos agrupados por área. */
function ModuleRail({ summaries, selected }) {
    const [query, setQuery] = useState('');
    const term = query.trim().toLowerCase();
    const groups = useMemo(() => {
        const map = new Map();
        summaries
            .filter((item) => term === '' || item.label.toLowerCase().includes(term))
            .forEach((item) => map.set(item.group, [...(map.get(item.group) ?? []), item]));

        return [...map.entries()];
    }, [summaries, term]);

    return (
        <aside className="flex w-72 shrink-0 flex-col border-r border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <div className="border-b border-gray-100 p-3 dark:border-gray-800">
                <div className="relative">
                    <Icon name="magnifying-glass" className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400" />
                    <input
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Buscar módulo"
                        className="block w-full rounded-lg border-gray-200 py-2 pl-8 text-sm dark:border-gray-700 dark:bg-gray-800"
                    />
                </div>
            </div>
            <nav className="flex-1 space-y-4 overflow-y-auto p-3" aria-label="Módulos">
                {groups.map(([group, items]) => (
                    <div key={group}>
                        <p className="mb-1 flex items-center gap-1.5 px-2 text-[0.7rem] font-semibold uppercase tracking-wide text-gray-400">
                            <Icon name={GROUP_ICONS[group] ?? 'folder'} /> {group}
                        </p>
                        <ul>
                            {items.map((item) => {
                                const active = item.entity_type === selected;

                                return (
                                    <li key={item.entity_type}>
                                        <button
                                            type="button"
                                            onClick={() => !active && selectModule(item.entity_type)}
                                            aria-current={active ? 'page' : undefined}
                                            className={`flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-sm transition ${
                                                active
                                                    ? 'bg-indigo-50 font-semibold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300'
                                                    : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800'
                                            }`}
                                        >
                                            <span className="min-w-0 flex-1 truncate">{item.label}</span>
                                            {item.needs_review > 0 && <Icon name="circle-exclamation" className="text-amber-500" title="Situações para revisar" />}
                                            <span className={`rounded-full px-2 text-xs tabular-nums ${active ? 'bg-indigo-100 dark:bg-indigo-900' : 'bg-gray-100 text-gray-500 dark:bg-gray-800'}`}>{item.count}</span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}
                {groups.length === 0 && <p className="px-2 text-sm text-gray-500">Nenhum módulo encontrado.</p>}
            </nav>
        </aside>
    );
}

/** Próximos destinos de cada situação, a partir do fluxo do módulo. */
function useNextSteps(workflow) {
    return useMemo(() => {
        const situations = new Map((workflow?.situations ?? []).map((item) => [item.id, item]));
        const edges = (workflow?.transitions ?? []).filter((edge) => edge.is_active !== false);
        const free = edges.length === 0;
        const next = new Map();

        edges.forEach((edge) => {
            const targets = edge.from_id ? [edge.from_id] : [...situations.keys()];

            targets.forEach((fromId) => {
                const to = situations.get(edge.to_id);

                if (!to || fromId === edge.to_id) {
                    return;
                }

                const list = next.get(fromId) ?? [];

                if (!list.some((item) => item.id === to.id)) {
                    next.set(fromId, [...list, to]);
                }
            });
        });

        return { free, next };
    }, [workflow]);
}

/** Resumo em linguagem simples das regras configuradas na situação. */
function ruleChips(row) {
    const behaviors = row.behaviors ?? {};
    const chips = [];

    if (behaviors.blocks_editing) {
        chips.push({ icon: 'lock', text: 'Não deixa alterar' });
    }
    if (behaviors.requires_comment) {
        chips.push({ icon: 'comment', text: 'Pede comentário' });
    }
    if (Array.isArray(behaviors.notify_roles) && behaviors.notify_roles.length > 0) {
        chips.push({ icon: 'bell', text: behaviors.notify_roles.length === 1 ? 'Avisa 1 perfil' : `Avisa ${behaviors.notify_roles.length} perfis` });
    }
    if (behaviors.sla_hours) {
        chips.push({ icon: 'clock', text: `Alerta após ${behaviors.sla_hours}h` });
    }
    if (behaviors.show_in_listing === false) {
        chips.push({ icon: 'eye-slash', text: 'Oculta na listagem' });
    }

    return chips;
}

function recordsLabel(count) {
    if (!count) {
        return 'Nenhum registro';
    }

    return count === 1 ? '1 registro' : `${Number(count).toLocaleString('pt-BR')} registros`;
}

/** Lista do módulo agrupada por etapa; arrastar reordena dentro da etapa. */
function SituationList({ situations, workflow, onEdit, onSetInitial, onDelete, filter }) {
    const [items, setItems] = useState(situations);
    const { free, next } = useNextSteps(workflow);
    const [dragging, setDragging] = useState(null);

    useEffect(() => setItems(situations), [situations]);

    const term = filter.trim().toLowerCase();
    const visible = items.filter((item) => term === '' || item.label.toLowerCase().includes(term) || (item.base_label ?? '').toLowerCase().includes(term));

    const dropOn = (target) => {
        const moving = items.find((item) => item.id === dragging);

        if (!moving || moving.id === target.id || moving.category !== target.category) {
            return;
        }

        const without = items.filter((item) => item.id !== moving.id);
        const index = without.findIndex((item) => item.id === target.id);
        const next = [...without.slice(0, index), moving, ...without.slice(index)];

        setItems(next);
        router.post(route('settings.statuses.reorder'), { entity_type: moving.entity_type, ids: next.map((item) => item.id) }, { preserveScroll: true, preserveState: true });
    };

    return (
        <div className="space-y-6">
            {CATEGORY_ORDER.map((category) => {
                const rows = visible.filter((item) => item.category === category);
                const meta = CATEGORY_META[category];

                if (rows.length === 0) {
                    return null;
                }

                return (
                    <section key={category}>
                        <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-200">
                            <Icon name={meta.icon} style={{ color: meta.color }} />
                            {meta.label}
                            <span className="text-xs font-normal text-gray-400">{meta.hint.toLowerCase()} · {rows.length}</span>
                        </h3>
                        <ul className="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 bg-white dark:divide-gray-800 dark:border-gray-800 dark:bg-gray-900">
                            {rows.map((row) => (
                                <li
                                    key={row.id}
                                    draggable={term === ''}
                                    onDragStart={() => setDragging(row.id)}
                                    onDragEnd={() => setDragging(null)}
                                    onDragOver={(event) => event.preventDefault()}
                                    onDrop={() => dropOn(row)}
                                    className={`group flex items-center gap-4 px-4 py-3 transition hover:bg-gray-50 dark:hover:bg-gray-800/60 ${dragging === row.id ? 'opacity-40' : ''} ${row.is_active ? '' : 'opacity-60'}`}
                                >
                                    <Icon name="grip-vertical" className={`text-gray-300 ${term === '' ? 'cursor-grab' : 'invisible'}`} />
                                    <button type="button" onClick={() => onEdit(row.id)} className="min-w-0 flex-1 space-y-1.5 text-left">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <StatusBadge label={row.label} color={row.color} icon={row.icon} size="lg" title={row.description ?? undefined} />
                                            {row.is_initial && <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700 dark:bg-amber-950/40 dark:text-amber-300"><Icon name="star" className="mr-1" />inicial</span>}
                                            {row.needs_review && <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">revisar</span>}
                                            {!row.is_active && <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500 dark:bg-gray-800">inativa</span>}
                                            {row.base_label && row.base_label !== row.label && (
                                                <span className="text-xs text-gray-400">equivale a {row.base_label}</span>
                                            )}
                                            {row.description && <span className="min-w-0 truncate text-xs text-gray-500">{row.description}</span>}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                                            <span className="inline-flex flex-wrap items-center gap-1.5">
                                                <Icon name="arrow-right" className="text-gray-300" />
                                                {free ? (
                                                    <span>Pode ir para qualquer situação</span>
                                                ) : (next.get(row.id) ?? []).length === 0 ? (
                                                    <span className="italic">Fim do caminho</span>
                                                ) : (
                                                    <>
                                                        <span>Vai para</span>
                                                        {(next.get(row.id) ?? []).map((to) => (
                                                            <StatusBadge key={to.id} label={to.label} color={to.color} icon={to.icon} size="sm" />
                                                        ))}
                                                    </>
                                                )}
                                            </span>
                                            {ruleChips(row).map((chip) => (
                                                <span key={chip.text} className="inline-flex items-center gap-1 text-gray-600 dark:text-gray-300">
                                                    <Icon name={chip.icon} className="text-gray-400" /> {chip.text}
                                                </span>
                                            ))}
                                        </span>
                                    </button>
                                    <span className={`w-32 shrink-0 text-right text-sm tabular-nums ${row.records_count ? 'text-gray-700 dark:text-gray-200' : 'text-gray-400'}`} title="Registros nesta situação">
                                        {recordsLabel(row.records_count)}
                                    </span>
                                    <span className="flex w-24 shrink-0 justify-end gap-1 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                                        {!row.is_initial && row.is_active && (
                                            <button type="button" onClick={() => onSetInitial(row)} className="rounded-md p-1.5 text-gray-400 hover:bg-amber-50 hover:text-amber-500" title="Definir como inicial" aria-label={`Definir ${row.label} como inicial`}>
                                                <Icon name="star" />
                                            </button>
                                        )}
                                        <button type="button" onClick={() => onEdit(row.id)} className="rounded-md p-1.5 text-gray-400 hover:bg-indigo-50 hover:text-indigo-600" title="Editar" aria-label={`Editar ${row.label}`}>
                                            <Icon name="pen" />
                                        </button>
                                        {!row.is_system && (
                                            <button type="button" onClick={() => onDelete(row)} className="rounded-md p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" title="Excluir" aria-label={`Excluir ${row.label}`}>
                                                <Icon name="trash" />
                                            </button>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                );
            })}
            {visible.length === 0 && <p className="py-10 text-center text-sm text-gray-500">Nenhuma situação encontrada.</p>}
        </div>
    );
}

export default function Index({
    entityTypes = [],
    statusModules = [],
    moduleSummaries = [],
    moduleSituations = [],
    selectedModule = null,
    workflow = null,
    modalProps = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const confirm = useConfirm();
    const [view, setView] = useState('list');
    const [filter, setFilter] = useState('');
    const summary = moduleSummaries.find((item) => item.entity_type === selectedModule) ?? null;
    const initial = moduleSituations.find((item) => item.is_initial);
    const reviewCount = moduleSituations.filter((item) => item.needs_review).length;

    useEffect(() => setFilter(''), [selectedModule]);

    useTenantChannel('lists', '.status.catalog.updated', () => reloadListData({ entity_type: selectedModule }, moduleOnly));

    const setInitial = async (row) => {
        const accepted = await confirm({
            title: 'Definir como inicial?',
            message: `Novos registros de ${summary?.label ?? 'este módulo'} passarão a começar em “${row.label}”.`,
            confirmLabel: 'Definir',
            cancelLabel: 'Voltar',
        });

        if (accepted) {
            router.post(route('settings.statuses.initial', row.id), {}, { preserveScroll: true });
        }
    };

    const destroy = async (row) => {
        if ((row.records_count ?? 0) > 0) {
            openModal('edit', row.id);

            return;
        }

        const accepted = await confirm({
            title: 'Excluir situação?',
            message: `“${row.label}” será excluída. Nenhum registro usa esta situação.`,
            confirmLabel: 'Excluir',
            cancelLabel: 'Voltar',
        });

        if (accepted) {
            router.delete(route('settings.statuses.destroy', row.id), { preserveScroll: true });
        }
    };

    const formProps = { entityTypes, statusModules, defaultEntityType: selectedModule };
    const canCreate = summary?.allows_custom !== false;

    return (
        <>
            <Head title="Situações" />
            <AppShell
                fillMain
                header={(
                    <div className="flex items-center justify-between gap-4">
                        <div>
                            <h1 className="text-base font-semibold text-gray-900 dark:text-gray-100">Situações</h1>
                            <p className="text-xs text-gray-500">Defina as etapas por que cada registro passa e o que acontece em cada uma.</p>
                        </div>
                        {canCreate && <ListModalOpenButton onClick={openCreate}>Nova situação</ListModalOpenButton>}
                    </div>
                )}
            >
                <div className="flex min-h-0 flex-1">
                    <ModuleRail summaries={moduleSummaries} selected={selectedModule} />

                    <main className="min-w-0 flex-1 overflow-y-auto p-6">
                        {summary && (
                            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                                <div>
                                    <p className="text-xs font-semibold uppercase tracking-wide text-gray-400">{summary.group}</p>
                                    <h2 className="text-xl font-semibold text-gray-900 dark:text-gray-100">{summary.label}</h2>
                                    <p className="mt-1 text-sm text-gray-500">
                                        {moduleSituations.length} situação(ões)
                                        {initial && <> · novos registros começam em <strong className="text-gray-700 dark:text-gray-200">{initial.label}</strong></>}
                                        {!summary.workflow_editable && ' · caminho definido pelo sistema'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-3">
                                    {view === 'list' && (
                                        <div className="relative">
                                            <Icon name="magnifying-glass" className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400" />
                                            <input
                                                type="search"
                                                value={filter}
                                                onChange={(event) => setFilter(event.target.value)}
                                                placeholder="Buscar situação"
                                                className="w-56 rounded-lg border-gray-200 py-2 pl-8 text-sm dark:border-gray-700 dark:bg-gray-800"
                                            />
                                        </div>
                                    )}
                                    <nav className="inline-flex rounded-xl bg-gray-100 p-1 dark:bg-gray-800" role="tablist" aria-label="Visualização">
                                        {VIEWS.map((item) => (
                                            <button
                                                key={item.id}
                                                type="button"
                                                role="tab"
                                                aria-selected={view === item.id}
                                                onClick={() => setView(item.id)}
                                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                                                    view === item.id ? 'bg-white text-indigo-700 shadow-sm dark:bg-gray-900 dark:text-indigo-300' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300'
                                                }`}
                                            >
                                                <Icon name={item.icon} /> {item.label}
                                            </button>
                                        ))}
                                    </nav>
                                </div>
                            </div>
                        )}

                        {reviewCount > 0 && (
                            <p className="mb-5 flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                                <Icon name="circle-exclamation" />
                                {reviewCount === 1 ? '1 situação precisa' : `${reviewCount} situações precisam`} que você confirme em que etapa fica. Abra as marcadas com “revisar”.
                            </p>
                        )}

                        {view === 'list' && (
                            <SituationList situations={moduleSituations} workflow={workflow} filter={filter} onEdit={(id) => openModal('edit', id)} onSetInitial={setInitial} onDelete={destroy} />
                        )}
                        {view === 'board' && (
                            <StatusBoard workflow={workflow} onOpen={(id) => openModal('edit', id)} onSaved={() => reloadListData({ entity_type: selectedModule }, moduleOnly)} />
                        )}
                        {view === 'flow' && (
                            <StatusWorkflowMatrix workflow={workflow} onSaved={() => reloadListData({ entity_type: selectedModule }, moduleOnly)} />
                        )}
                    </main>
                </div>
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={modal?.type === 'create' ? { ...formProps, ...(modalProps ?? {}), record: null } : { ...formProps, record: null }}
                title="Nova situação"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <StatusForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={modal?.type === 'edit' ? { ...formProps, ...modalProps } : null}
                title="Editar situação"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <StatusForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <StatusDefinitionListAssistant
                columnStorageKey="list-columns-statuses"
                tableColumns={[]}
                search=""
                onReloadList={() => reloadListData({ entity_type: selectedModule }, moduleOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
