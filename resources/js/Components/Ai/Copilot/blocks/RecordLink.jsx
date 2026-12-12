import Icon from '@/Components/Icon';
import { resolveTabMeta } from '@/config/routeTabs';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { modalReloadOnlyForRoute, queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { router } from '@inertiajs/react';

/**
 * Link para um registro citado no resultado: abre a tela dona (aba) e o modal do registro.
 * Rota e modal vêm do servidor, que já validou existência e permissão.
 */
export default function RecordLink({ record }) {
    const { openTab } = useWorkspaceTabs();

    if (! record?.open?.route || ! record?.id) {
        return null;
    }

    const open = () => {
        const routeName = record.open.route;
        const meta = resolveTabMeta(routeName);

        queueWorkspaceModal({
            routeName,
            type: record.open.modal,
            recordId: record.open.record_id ?? record.id,
            reloadOnly: modalReloadOnlyForRoute(routeName),
        });
        openTab({ route: routeName, title: meta.title, icon: meta.icon });
        router.visit(route(routeName), { preserveState: false });
    };

    return (
        <button
            type="button"
            onClick={open}
            title={`Abrir ${record.label}`}
            className="inline-flex max-w-full items-center gap-1 rounded-md border border-indigo-100 bg-indigo-50/70 px-1.5 py-0.5 text-[11px] font-medium text-indigo-700 transition hover:border-indigo-300 hover:bg-indigo-100 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200 dark:hover:bg-indigo-900/60"
        >
            <Icon name="arrow-up-right-from-square" className="shrink-0 text-[9px]" />
            <span className="truncate">{record.label}</span>
        </button>
    );
}

export function RecordLinks({ records }) {
    if (! Array.isArray(records) || records.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-1">
            {records.map((record) => (
                <RecordLink key={`${record.entity_type}-${record.id}`} record={record} />
            ))}
        </div>
    );
}
