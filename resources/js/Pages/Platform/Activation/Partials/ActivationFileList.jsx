import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import { ICONS } from '@/config/icons';
import { FILE_STATE_LABELS } from '@/Pages/Platform/Activation/activationConstants';
import { useMemo } from 'react';

const FILE_STATE_TONES = {
    received: 'gray',
    interpreted: 'blue',
    validated: 'indigo',
    staged: 'green',
    effected: 'green',
    skipped: 'gray',
    error: 'red',
};

export default function ActivationFileList({
    files,
    permissions,
    onReprocess,
    onDismiss,
    readOnly = false,
    onPageChange,
    onPerPageChange,
    showDiagnostics = false,
    emptyIcon = 'file-lines',
    emptyTitle = 'Nenhuma nota',
    emptyMessage = 'Envie XML na aba Arquivos.',
}) {
    const paginator = files?.data ? files : null;
    const rows = paginator?.data ?? (Array.isArray(files) ? files : []);
    const columns = useMemo(() => {
        const base = [
            {
                key: 'title',
                label: 'Nota',
                sortable: false,
                render: (file) => {
                    const display = file.display ?? {};
                    const title =
                        display.title ??
                        (file.fiscal?.number != null && file.fiscal.number !== ''
                            ? `NF ${file.fiscal.number}`
                            : 'Nota');

                    return (
                        <div className="min-w-0">
                            <p className="truncate font-medium text-gray-900 dark:text-gray-100">{title}</p>
                            {display.subtitle && (
                                <p className="truncate text-xs text-gray-500 dark:text-gray-400">{display.subtitle}</p>
                            )}
                            {showDiagnostics && file.error_message && (
                                <p
                                    className={
                                        file.state === 'skipped'
                                            ? 'mt-1 text-xs text-gray-600 dark:text-gray-400'
                                            : 'mt-1 text-xs text-rose-600 dark:text-rose-400'
                                    }
                                >
                                    {file.error_message}
                                </p>
                            )}
                            {showDiagnostics &&
                                (display.commercial_class_label || file.classification?.commercial_class_label) && (
                                    <p className="mt-0.5 text-xs text-gray-500">
                                        Operação:{' '}
                                        {display.commercial_class_label ?? file.classification?.commercial_class_label}
                                    </p>
                                )}
                        </div>
                    );
                },
            },
            {
                key: 'state',
                label: 'Situação',
                sortable: false,
                render: (file) => (
                    <StatusBadge
                        value={file.state}
                        labels={FILE_STATE_LABELS}
                        tones={FILE_STATE_TONES}
                    />
                ),
            },
        ];

        if (permissions?.upload && !readOnly) {
            base.push({
                key: 'actions',
                label: '',
                sortable: false,
                render: (file) =>
                    file.state === 'error' ? (
                        <div className="flex flex-wrap gap-1">
                            <SecondaryButton
                                type="button"
                                icon={ICONS.sync}
                                className="!px-2.5 !py-1 !text-xs"
                                onClick={() => onReprocess(file.id)}
                            >
                                Reprocessar
                            </SecondaryButton>
                            {onDismiss && (
                                <SecondaryButton
                                    type="button"
                                    icon={ICONS.cancel}
                                    className="!px-2.5 !py-1 !text-xs"
                                    onClick={() => onDismiss(file.id)}
                                >
                                    Ignorar
                                </SecondaryButton>
                            )}
                        </div>
                    ) : (
                        '—'
                    ),
            });
        }

        return base;
    }, [onDismiss, onReprocess, permissions?.upload, readOnly, showDiagnostics]);

    if (rows.length === 0 && !paginator?.total) {
        return <EmptyState icon={emptyIcon} title={emptyTitle} message={emptyMessage} />;
    }

    return (
        <DataTable
            columns={columns}
            paginator={paginator ?? undefined}
            rows={paginator ? undefined : rows}
            scrollBody
            pageQueryKey="files_page"
            onPageChange={onPageChange}
            onPerPageChange={onPerPageChange}
            emptyState={<EmptyState icon={emptyIcon} title={emptyTitle} message={emptyMessage} />}
        />
    );
}