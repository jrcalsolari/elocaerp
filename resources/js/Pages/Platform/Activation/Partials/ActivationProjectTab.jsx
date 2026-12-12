import DangerButton from '@/Components/DangerButton';
import Icon from '@/Components/Icon';
import { ShowDetailField, ShowSection } from '@/Components/RecordShow/ShowPrimitives';
import { FILE_STATE_LABELS } from '@/Pages/Platform/Activation/activationConstants';
import { ICONS } from '@/config/icons';
import { formatMoney } from '@/utils/money';

const KPI_ICON_TONES = {
    indigo: 'text-indigo-500',
    sky: 'text-sky-500',
    amber: 'text-amber-500',
    green: 'text-emerald-500',
};

export default function ActivationProjectTab({
    selectedProject,
    insights,
    pendingCount,
    fileCount,
    canManage,
    onDelete,
}) {
    const processingQueue = insights?.processing_queue_count ?? 0;

    const summaryChips = [
        { key: 'files', label: 'Notas', value: fileCount, tone: 'indigo', icon: 'file-lines' },
        ...(processingQueue > 0
            ? [{ key: 'queue', label: 'Na fila', value: processingQueue, tone: 'sky', icon: 'spinner' }]
            : []),
        {
            key: 'pending',
            label: 'Pendentes',
            value: pendingCount,
            tone: pendingCount > 0 ? 'amber' : 'green',
            icon: pendingCount > 0 ? 'hourglass-half' : 'circle-check',
        },
    ];

    if (insights?.effected_value != null) {
        summaryChips.push({
            key: 'value',
            label: 'Valor histórico',
            value: formatMoney(insights.effected_value),
            tone: 'sky',
            icon: 'sack-dollar',
        });
    }

    const showDelete = canManage && (selectedProject?.can_delete || selectedProject?.delete_block_reason);

    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {summaryChips.map((chip) => (
                    <div
                        key={chip.key}
                        className="rounded-xl border border-gray-200/80 bg-gradient-to-br from-white to-gray-50 px-3 py-2.5 dark:border-gray-800 dark:from-gray-900 dark:to-gray-900/40"
                    >
                        <div className="flex items-center gap-1.5 text-[11px] font-medium text-gray-500 dark:text-gray-400">
                            <Icon
                                name={chip.icon}
                                className={`text-[10px] ${KPI_ICON_TONES[chip.tone] ?? KPI_ICON_TONES.indigo} ${chip.icon === 'spinner' ? 'animate-spin' : ''}`}
                            />
                            {chip.label}
                        </div>
                        <p className="mt-1 truncate text-lg font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                            {typeof chip.value === 'number' ? chip.value.toLocaleString('pt-BR') : chip.value}
                        </p>
                    </div>
                ))}
            </div>

            <ShowSection title="Resumo do projeto" icon="folder">
                <dl className="grid gap-4 sm:grid-cols-2">
                    <ShowDetailField label="Nome" value={selectedProject.name} emphasize span={2} />
                    <ShowDetailField label="Situação" value={selectedProject.status_label} />
                    <ShowDetailField
                        label="Notas no projeto"
                        value={String(fileCount)}
                    />
                    <ShowDetailField
                        label="Objetivo"
                        value={selectedProject.objective || '—'}
                        span={2}
                    />
                </dl>
            </ShowSection>

            {insights && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <ShowSection title="Notas por situação" icon="chart-column">
                        <ul className="space-y-2 text-sm">
                            {Object.entries(insights.files_by_state ?? {})
                                .filter(([, count]) => count > 0)
                                .map(([state, count]) => (
                                    <li
                                        key={state}
                                        className="flex items-center justify-between rounded-lg border border-gray-100 px-3 py-2 dark:border-gray-800"
                                    >
                                        <span className="text-gray-600 dark:text-gray-300">
                                            {FILE_STATE_LABELS[state] ?? state}
                                        </span>
                                        <span className="font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                            {count}
                                        </span>
                                    </li>
                                ))}
                        </ul>
                    </ShowSection>

                    <ShowSection title="Parceiros mais frequentes" icon="users">
                        <ul className="list-disc space-y-1 pl-4 text-sm text-gray-600 dark:text-gray-300">
                            {(insights.top_partners ?? []).length === 0 && (
                                <li className="list-none pl-0 text-gray-500">Nenhum dado ainda</li>
                            )}
                            {(insights.top_partners ?? []).map((name) => (
                                <li key={name} className="truncate">
                                    {name}
                                </li>
                            ))}
                        </ul>
                    </ShowSection>
                </div>
            )}

            {showDelete && (
                <ShowSection title="Excluir projeto" icon="trash">
                    {selectedProject.can_delete ? (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="max-w-xl space-y-2 text-sm text-gray-600 dark:text-gray-300">
                                <p>
                                    Remove o projeto, notas enviadas e propostas ainda pendentes ou rejeitadas. Documentos
                                    fiscais já efetivados no ERP permanecem no tenant.
                                </p>
                                {selectedProject.delete_block_reason && (
                                    <p className="rounded-md border border-amber-200 bg-amber-50 px-2 py-1.5 text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100">
                                        {selectedProject.delete_block_reason}
                                    </p>
                                )}
                            </div>
                            <DangerButton type="button" icon={ICONS.delete} onClick={onDelete}>
                                Excluir projeto
                            </DangerButton>
                        </div>
                    ) : (
                        <p className="text-sm text-amber-800 dark:text-amber-200">
                            {selectedProject.delete_block_reason ??
                                'Este projeto não pode ser excluído.'}
                        </p>
                    )}
                </ShowSection>
            )}
        </div>
    );
}