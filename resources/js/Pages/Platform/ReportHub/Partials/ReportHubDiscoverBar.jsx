import { loadReportRecents } from '@/utils/reportHubStorage';
import { useEffect, useRef } from 'react';

export default function ReportHubDiscoverBar({
    search,
    onSearchChange,
    onOpenRecent,
    searchInputRef,
}) {
    const recents = loadReportRecents(4);

    useEffect(() => {
        const handleKeyDown = (event) => {
            if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
                const tag = event.target?.tagName?.toLowerCase();
                if (tag === 'input' || tag === 'textarea' || tag === 'select') {
                    return;
                }

                event.preventDefault();
                searchInputRef?.current?.focus();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [searchInputRef]);

    return (
        <div className="space-y-3">
            <div>
                <h1 className="text-lg font-semibold text-slate-900 dark:text-white">Hub Relatórios</h1>
                <p className="text-sm text-slate-500 dark:text-slate-400">
                    Relatórios tabulares e análises do tenant — busque ou escolha uma área nas abas.
                </p>
            </div>

            <div className="relative">
                <input
                    ref={searchInputRef}
                    type="search"
                    value={search}
                    onChange={(e) => onSearchChange(e.target.value)}
                    placeholder="Buscar relatório (ex.: contas a receber, envios…) — tecla /"
                    className="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-4 pr-4 text-sm shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                />
            </div>

            {recents.length > 0 && (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-xs font-medium uppercase tracking-wide text-slate-500">Últimos abertos</span>
                    {recents.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => onOpenRecent?.(item.id)}
                            className="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-700 hover:border-indigo-300 hover:text-indigo-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                        >
                            {item.label}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
