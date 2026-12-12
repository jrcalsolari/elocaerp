import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { ICONS } from '@/config/icons';
import ActivationTaskProgressBar from '@/Pages/Platform/Activation/Partials/ActivationTaskProgressBar';
import { formatActivationImportTimestamp } from '@/Pages/Platform/Activation/formatActivationImportTimestamp';
import { router } from '@inertiajs/react';

export default function ActivationConfirmationTab({
    selectedProject,
    entityDiscovery,
    longRunningTask,
    permissions,
    readOnly = false,
    onGoToProposals,
    hideActions = false,
    onDismissTask = null,
}) {
    const commit = () => {
        if (readOnly || !selectedProject?.id) {
            return;
        }

        router.post(route('platform.activation.projects.import-commit', selectedProject.id), {}, { preserveScroll: true });
    };

    const entities = entityDiscovery?.entities ?? [];
    const sumDiscovered = (keys) =>
        entities.filter((e) => keys.includes(e.key)).reduce((sum, e) => sum + (e.discovered ?? 0), 0);

    const lines = [
        {
            label: 'Cadastros no lote',
            value: sumDiscovered(['branch', 'warehouse', 'partner', 'product', 'operation_nature', 'payment_method', 'product_supplier']),
            hint: 'Filiais, parceiros, produtos e auxiliares descobertos',
            icon: 'address-book',
        },
        {
            label: 'Ajustes tributários',
            value: sumDiscovered(['tax_group_create', 'tax_group_rules', 'product_tax_group']),
            hint: 'Grupos e vínculos sugeridos',
            icon: 'scale-balanced',
        },
        {
            label: 'Documentos comerciais',
            value: sumDiscovered(['financial_title', 'commercial_document']),
            hint: 'Títulos e documentos do período',
            icon: 'file-invoice-dollar',
        },
    ];

    const taskRunning =
        longRunningTask?.status === 'running' &&
        (longRunningTask?.type === 'import_commit' ||
            longRunningTask?.type === 'bulk_approve_proposals' ||
            (!longRunningTask?.type && longRunningTask?.label === 'Confirmando importação'));
    const importFailed =
        longRunningTask?.type === 'import_commit' && longRunningTask?.status === 'failed';

    const imported = Boolean(selectedProject?.is_imported || selectedProject?.import_committed_at);
    const importedLabel = formatActivationImportTimestamp(selectedProject?.import_committed_at);

    return (
        <div className="space-y-4">
            {imported && (
                <div className="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-gradient-to-r from-emerald-50 to-teal-50/60 px-4 py-3.5 dark:border-emerald-900 dark:from-emerald-950/40 dark:to-teal-950/20">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500 text-white shadow-sm shadow-emerald-500/30">
                        <Icon name="circle-check" />
                    </span>
                    <div className="min-w-0">
                        <p className="text-sm font-semibold text-emerald-900 dark:text-emerald-100">Importação concluída no ERP</p>
                        {importedLabel && (
                            <p className="mt-0.5 text-xs text-emerald-800 dark:text-emerald-200">
                                Confirmada em {importedLabel}. O projeto segue somente leitura; use a etapa
                                {' '}
                                Resultado
                                {onGoToProposals ? ' ou Histórico' : ''} para conferir o que foi gravado.
                            </p>
                        )}
                    </div>
                </div>
            )}
            {(taskRunning || importFailed) && (
                <ActivationTaskProgressBar task={longRunningTask} onDismiss={importFailed ? onDismissTask : null} />
            )}

            <div className="overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-950">
                <div className="flex items-center gap-3 border-b border-gray-100 bg-gradient-to-r from-gray-50 to-white px-4 py-3.5 dark:border-gray-800 dark:from-gray-900/80 dark:to-gray-950">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm shadow-indigo-500/30">
                        <Icon name="receipt" className="text-sm" />
                    </span>
                    <div className="min-w-0">
                        <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Recibo da importação</h3>
                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            O estoque não é movimentado — apenas cadastros, fiscal e histórico comercial.
                        </p>
                    </div>
                </div>
                <dl className="grid gap-px bg-gray-100 sm:grid-cols-3 dark:bg-gray-800">
                    {lines.map((line) => (
                        <div key={line.label} className="flex flex-col gap-2 bg-white px-4 py-4 dark:bg-gray-950">
                            <div className="flex items-center gap-2">
                                <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">
                                    <Icon name={line.icon} className="text-xs" />
                                </span>
                                <dt className="text-sm font-medium text-gray-900 dark:text-gray-100">{line.label}</dt>
                            </div>
                            <dd className="text-2xl font-semibold tabular-nums text-gray-900 dark:text-gray-50">
                                {Number(line.value ?? 0).toLocaleString('pt-BR')}
                            </dd>
                            <dd className="text-xs text-gray-500 dark:text-gray-400">{line.hint}</dd>
                        </div>
                    ))}
                </dl>
            </div>

            {permissions?.approve && !readOnly && !hideActions && (
                <div className="flex flex-wrap gap-2">
                    <PrimaryButton
                        type="button"
                        icon={ICONS.check}
                        onClick={commit}
                        disabled={taskRunning}
                    >
                        {importFailed ? 'Tentar confirmar novamente' : 'Confirmar importação'}
                    </PrimaryButton>
                    {onGoToProposals && (
                        <SecondaryButton type="button" icon={ICONS.list} onClick={onGoToProposals}>
                            Voltar às propostas
                        </SecondaryButton>
                    )}
                </div>
            )}
        </div>
    );
}

