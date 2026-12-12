import CompactFormModal from '@/Components/CompactFormModal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { formatMoney } from '@/utils/money';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';

const statusBadgeClasses = {
    open: 'bg-sky-100 text-sky-800 dark:bg-sky-950/50 dark:text-sky-200',
    active: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200',
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200',
    overdue: 'bg-red-100 text-red-800 dark:bg-red-950/50 dark:text-red-200',
    cancelled: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
    completed: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-200',
    draft: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200',
};

function formatCell(value, format) {
    if (format === 'money') {
        return formatMoney(value ?? 0);
    }

    if (format === 'badge') {
        const key = String(value ?? '').toLowerCase();
        const label = value ?? '—';
        const classes = statusBadgeClasses[key] ?? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200';

        return (
            <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${classes}`}>
                {label}
            </span>
        );
    }

    return value ?? '—';
}

export default function CockpitDrilldownModal({ drilldown, loading = false, onClose }) {
    const { openTab } = useWorkspaceTabs();

    if (!drilldown && !loading) {
        return null;
    }

    const openFullList = () => {
        if (!drilldown?.listRoute) {
            return;
        }

        const listParams = {};
        Object.entries(drilldown.listParams ?? {}).forEach(([key, value]) => {
            if (value !== null && value !== undefined && value !== '') {
                listParams[key] = value;
            }
        });

        openTab({ route: drilldown.listRoute });

        router.visit(workspacePathname(route(drilldown.listRoute)), {
            preserveState: false,
            onSuccess: () => {
                if (Object.keys(listParams).length > 0) {
                    reloadListData(listParams);
                }
            },
        });
        onClose?.();
    };

    const rows = drilldown?.rows ?? [];
    const total = drilldown?.total ?? rows.length;

    return (
        <CompactFormModal
            show
            title={drilldown?.title ?? 'Detalhes'}
            subtitle={loading ? 'Carregando registros…' : `Exibindo ${rows.length} de ${total}`}
            icon="table-list"
            maxWidth="2xl"
            onClose={onClose}
            tourOverlay="show"
        >
            <div className="max-h-[min(60vh,480px)] overflow-auto px-4 py-3">
                {loading ? (
                    <p className="text-sm text-gray-500">Carregando…</p>
                ) : (
                    <table className="min-w-full text-sm">
                        <thead className="sticky top-0 z-10 bg-white dark:bg-gray-900">
                            <tr className="border-b border-gray-200 text-left text-xs font-semibold tracking-wide text-gray-500 dark:border-gray-700">
                                {(drilldown?.columns ?? []).map((column) => (
                                    <th key={column.key} className="px-3 py-2 font-medium">
                                        {column.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={drilldown?.columns?.length ?? 1}
                                        className="px-3 py-8 text-center text-gray-500"
                                    >
                                        Nenhum registro encontrado.
                                    </td>
                                </tr>
                            ) : (
                                rows.map((row, index) => (
                                    <tr
                                        key={`${drilldown.scope}-${index}`}
                                        className={`border-b border-gray-100 transition hover:bg-indigo-50/50 dark:border-gray-800 dark:hover:bg-indigo-950/20 ${
                                            index % 2 === 1 ? 'bg-gray-50/50 dark:bg-gray-900/30' : ''
                                        }`}
                                    >
                                        {drilldown.columns.map((column) => (
                                            <td key={column.key} className="px-3 py-2.5 text-gray-800 dark:text-gray-100">
                                                {formatCell(row[column.key], column.format)}
                                            </td>
                                        ))}
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                )}
            </div>

            <div className="sticky bottom-0 flex items-center justify-between gap-2 border-t border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                <p className="text-xs text-gray-500">
                    {loading ? '…' : `${rows.length} de ${total} registros`}
                </p>
                <div className="flex items-center gap-2">
                    <SecondaryButton type="button" onClick={onClose}>
                        Fechar
                    </SecondaryButton>
                    {drilldown?.listRoute && (
                        <PrimaryButton type="button" icon="arrow-up-right-from-square" onClick={openFullList}>
                            Abrir listagem completa
                        </PrimaryButton>
                    )}
                </div>
            </div>
        </CompactFormModal>
    );
}
