import Icon from '@/Components/Icon';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { router } from '@inertiajs/react';

export default function ConnectionCard({ connection }) {
    const toggle = (enabled) => {
        router.post(route('automation.connections.toggle', connection.id), { enabled }, {
            preserveScroll: true,
            only: ['connections', 'flash'],
        });
    };

    const actionCount = connection.actions?.length ?? 0;
    const mapCount =
        connection.actions?.reduce((sum, action) => sum + (action.field_maps?.length ?? 0), 0) ?? 0;

    return (
        <article className="group flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-indigo-200 hover:shadow-md dark:border-gray-700 dark:bg-gray-900 dark:hover:border-indigo-800">
            <header className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 items-start gap-3">
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200">
                        <Icon name="plug" className="h-5 w-5" />
                    </span>
                    <div className="min-w-0">
                        <h3 className="truncate text-base font-semibold text-gray-900 dark:text-white">{connection.name}</h3>
                        <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">{connection.base_url}</p>
                    </div>
                </div>
                <ToggleSwitch checked={connection.enabled} onChange={toggle} label={connection.enabled ? 'Ligada' : 'Desligada'} />
            </header>

            <div className="flex flex-wrap gap-2 text-xs text-gray-600 dark:text-gray-300">
                <span className="rounded-full bg-gray-100 px-2 py-0.5 dark:bg-gray-800">
                    {actionCount} {actionCount === 1 ? 'ação' : 'ações'}
                </span>
                <span className="rounded-full bg-gray-100 px-2 py-0.5 dark:bg-gray-800">
                    {mapCount} {mapCount === 1 ? 'campo mapeado' : 'campos mapeados'}
                </span>
            </div>

            {connection.actions?.[0] && (
                <div className="rounded-xl bg-gray-50 p-3 text-sm dark:bg-gray-800/60">
                    <p className="text-xs font-medium text-gray-500 dark:text-gray-400">Principal</p>
                    <p className="mt-0.5 font-medium text-gray-800 dark:text-gray-100">{connection.actions[0].name}</p>
                    <p className="mt-1 font-mono text-xs text-gray-500 dark:text-gray-400">
                        {connection.actions[0].http_method} {connection.actions[0].path}
                    </p>
                </div>
            )}
        </article>
    );
}
