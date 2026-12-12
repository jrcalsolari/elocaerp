import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import { ICONS } from '@/config/icons';
import { useMemo, useState } from 'react';

function projectInitials(name) {
    const words = String(name ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (words.length === 0) {
        return '?';
    }

    return (words[0][0] + (words[1]?.[0] ?? '')).toUpperCase();
}

function projectTone(project) {
    if (project.is_imported) {
        return {
            dot: 'bg-emerald-500',
            avatar: 'from-emerald-500 to-teal-500',
            label: 'Importado',
        };
    }

    return {
        dot: 'bg-indigo-500',
        avatar: 'from-indigo-500 to-violet-500',
        label: project.status_label,
    };
}

export default function ActivationProjectAside({ projects, selectedId, onSelect, onCreate, canManage }) {
    const [search, setSearch] = useState('');
    const normalizedSearch = search.trim().toLowerCase();

    const visibleProjects = useMemo(
        () =>
            normalizedSearch === ''
                ? projects
                : projects.filter((project) => String(project.name ?? '').toLowerCase().includes(normalizedSearch)),
        [normalizedSearch, projects],
    );

    const importedCount = projects.filter((project) => project.is_imported).length;

    return (
        <aside
            data-tour="activation-projects"
            className="flex min-h-0 flex-col overflow-hidden rounded-2xl border border-gray-200/70 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900"
        >
            <div
                data-tour="activation-projects-header"
                className="shrink-0 space-y-3 border-b border-gray-100 px-4 pb-3 pt-4 dark:border-gray-800"
            >
                <div className="flex items-center justify-between gap-2">
                    <div className="flex min-w-0 items-center gap-2.5">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm shadow-indigo-500/30">
                            <Icon name="rocket" className="text-sm" />
                        </span>
                        <div className="min-w-0">
                            <h2 className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">Projetos</h2>
                            <p className="truncate text-[11px] text-gray-500 dark:text-gray-400">
                                {projects.length} no total
                                {importedCount > 0 ? ` · ${importedCount} importado${importedCount === 1 ? '' : 's'}` : ''}
                            </p>
                        </div>
                    </div>
                    {canManage && (
                        <PrimaryButton
                            type="button"
                            icon={ICONS.create}
                            className="!h-9 !w-9 !rounded-xl !p-0"
                            onClick={onCreate}
                            title="Novo projeto"
                            aria-label="Novo projeto"
                        />
                    )}
                </div>

                {projects.length > 4 && (
                    <label className="relative block">
                        <span className="sr-only">Buscar projeto</span>
                        <Icon
                            name="magnifying-glass"
                            className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"
                        />
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Buscar projeto…"
                            className="w-full rounded-xl border-gray-200 bg-gray-50 py-1.5 pl-8 pr-3 text-sm placeholder:text-gray-400 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-100 dark:focus:bg-gray-900"
                        />
                    </label>
                )}
            </div>

            <ul className="min-h-0 flex-1 space-y-1 overflow-y-auto p-2">
                {projects.length === 0 && (
                    <li className="flex flex-col items-center gap-2 px-4 py-10 text-center">
                        <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-gray-800">
                            <Icon name="folder-open" />
                        </span>
                        <p className="text-xs text-gray-500 dark:text-gray-400">
                            Nenhum projeto ainda.
                            {canManage ? ' Use o botão + para começar.' : ''}
                        </p>
                    </li>
                )}

                {projects.length > 0 && visibleProjects.length === 0 && (
                    <li className="px-4 py-6 text-center text-xs text-gray-500 dark:text-gray-400">
                        Nenhum projeto com “{search.trim()}”.
                    </li>
                )}

                {visibleProjects.map((project) => {
                    const selected = project.id === selectedId;
                    const tone = projectTone(project);

                    return (
                        <li key={project.id}>
                            <button
                                type="button"
                                onClick={() => onSelect(project.id)}
                                aria-current={selected ? 'true' : undefined}
                                className={`group relative flex w-full items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-left text-sm transition ${
                                    selected
                                        ? 'bg-gradient-to-r from-indigo-50 to-violet-50/60 ring-1 ring-indigo-200 dark:from-indigo-950/60 dark:to-violet-950/30 dark:ring-indigo-800'
                                        : 'hover:bg-gray-50 dark:hover:bg-gray-800/70'
                                }`}
                            >
                                {selected && (
                                    <span
                                        aria-hidden
                                        className="absolute inset-y-2 left-0 w-1 rounded-r-full bg-gradient-to-b from-indigo-500 to-violet-500"
                                    />
                                )}
                                <span
                                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br text-[11px] font-bold text-white shadow-sm ${tone.avatar} ${
                                        selected ? '' : 'opacity-80 group-hover:opacity-100'
                                    }`}
                                >
                                    {projectInitials(project.name)}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span
                                        className={`block truncate font-medium ${
                                            selected ? 'text-indigo-950 dark:text-indigo-50' : 'text-gray-800 dark:text-gray-100'
                                        }`}
                                    >
                                        {project.name}
                                    </span>
                                    <span className="mt-0.5 flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                                        <span className={`h-1.5 w-1.5 shrink-0 rounded-full ${tone.dot}`} aria-hidden />
                                        <span className="truncate">{tone.label}</span>
                                    </span>
                                </span>
                                <span
                                    className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ${
                                        selected
                                            ? 'bg-white text-indigo-700 shadow-sm dark:bg-indigo-900 dark:text-indigo-100'
                                            : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'
                                    }`}
                                    title={`${project.files_count} nota(s)`}
                                >
                                    {Number(project.files_count ?? 0).toLocaleString('pt-BR')} NF
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </aside>
    );
}
