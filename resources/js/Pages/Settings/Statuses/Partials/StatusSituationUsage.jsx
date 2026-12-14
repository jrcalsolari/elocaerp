import Select from '@/Components/Form/Select';
import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import { formatDateTime } from '@/utils/datetime';
import { router } from '@inertiajs/react';
import { useState } from 'react';

function formatDuration(seconds) {
    if (seconds === null || seconds === undefined) {
        return '—';
    }

    const hours = seconds / 3600;

    if (hours < 1) {
        return `${Math.max(1, Math.round(seconds / 60))} min`;
    }

    if (hours < 48) {
        return `${hours.toFixed(1).replace('.', ',')} h`;
    }

    return `${(hours / 24).toFixed(1).replace('.', ',')} dias`;
}

const EVENT_LABELS = { created: 'Criada', updated: 'Alterada', deleted: 'Excluída' };

/** Aba Uso: impacto da situação e exclusão com migração dos registros. */
export default function StatusSituationUsage({ record, usage, siblings = [], onDeleted }) {
    const [migrateTo, setMigrateTo] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState(null);
    const sameBase = siblings.filter((sibling) => sibling.base === record.base_status);
    const records = usage?.records ?? 0;

    const destroy = () => {
        if (!window.confirm(records > 0 ? `Excluir “${record.label}” e mover ${records} registro(s)?` : `Excluir “${record.label}”?`)) {
            return;
        }

        setProcessing(true);
        router.delete(route('settings.statuses.destroy', record.id), {
            data: migrateTo ? { migrate_to: migrateTo } : {},
            preserveScroll: true,
            onError: (bag) => setError(Object.values(bag)[0] ?? 'Não foi possível excluir.'),
            onSuccess: () => onDeleted?.(),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <div className="space-y-5">
            <div className="grid gap-3 sm:grid-cols-3">
                {[
                    { label: 'Registros nesta situação', value: records.toLocaleString('pt-BR'), icon: 'layer-group' },
                    { label: 'Tempo médio nela', value: formatDuration(usage?.average_seconds), icon: 'stopwatch' },
                    { label: 'Entradas registradas', value: (usage?.entries ?? 0).toLocaleString('pt-BR'), icon: 'arrow-right-to-bracket' },
                ].map((stat) => (
                    <div key={stat.label} className="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                        <p className="flex items-center gap-2 text-xs text-gray-500"><Icon name={stat.icon} /> {stat.label}</p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">{stat.value}</p>
                    </div>
                ))}
            </div>

            <section>
                <h3 className="mb-2 text-sm font-semibold text-gray-800 dark:text-gray-100">Últimas alterações na configuração</h3>
                {(usage?.changes ?? []).length === 0 ? (
                    <p className="text-sm text-gray-500">Nenhuma alteração registrada.</p>
                ) : (
                    <ul className="divide-y divide-gray-100 rounded-xl border border-gray-200 dark:divide-gray-800 dark:border-gray-700">
                        {usage.changes.map((change) => (
                            <li key={change.id} className="flex items-center gap-3 px-3 py-2 text-sm">
                                <span className="font-medium text-gray-700 dark:text-gray-200">{EVENT_LABELS[change.event] ?? change.description}</span>
                                {change.fields?.length > 0 && <span className="truncate text-xs text-gray-500">{change.fields.join(', ')}</span>}
                                <span className="ml-auto shrink-0 text-xs text-gray-500">{change.causer ?? 'Sistema'} · {formatDateTime(change.at)}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="rounded-xl border border-red-200 p-4 dark:border-red-900/60">
                <h3 className="text-sm font-semibold text-red-700 dark:text-red-400">Excluir situação</h3>
                {record.is_system ? (
                    <p className="mt-1 flex items-center gap-1.5 text-sm text-gray-600 dark:text-gray-300">
                        <Icon name="lock" /> Situação do sistema: não pode ser excluída. Você pode renomear ou desativar na aba Geral.
                    </p>
                ) : (
                    <>
                        {records > 0 && (
                            <div className="mt-2">
                                <p className="text-sm text-gray-600 dark:text-gray-300">
                                    {records} registro(s) estão nesta situação. Escolha para onde movê-los (mesmo estado do sistema, sem efeitos colaterais):
                                </p>
                                <Select className="mt-2 block w-full sm:w-80" value={migrateTo} onChange={(event) => setMigrateTo(event.target.value)}>
                                    <option value="">Selecione…</option>
                                    {sameBase.map((sibling) => (
                                        <option key={sibling.id} value={sibling.id}>{sibling.label}</option>
                                    ))}
                                </Select>
                                {migrateTo && (
                                    <p className="mt-2 flex items-center gap-2 text-xs text-gray-500">
                                        <StatusBadge label={record.label} color={record.color} icon={record.icon} />
                                        <Icon name="arrow-right" />
                                        {(() => {
                                            const target = sameBase.find((sibling) => sibling.id === migrateTo);

                                            return <StatusBadge label={target?.label} color={target?.color} icon={target?.icon} />;
                                        })()}
                                    </p>
                                )}
                            </div>
                        )}
                        {error && <p className="mt-2 text-sm text-red-600">{error}</p>}
                        <button
                            type="button"
                            onClick={destroy}
                            disabled={processing || (records > 0 && !migrateTo)}
                            className="mt-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-40"
                        >
                            <Icon name="trash" className="mr-1.5" /> {records > 0 ? 'Mover registros e excluir' : 'Excluir situação'}
                        </button>
                    </>
                )}
            </section>
        </div>
    );
}
