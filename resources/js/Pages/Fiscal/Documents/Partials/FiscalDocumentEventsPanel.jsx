import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import {
    fiscalDocumentEventStatusLabels,
    fiscalDocumentEventStatusTones,
    fiscalDocumentEventTypeLabels,
} from '@/config/constants';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { formatDateTime } from '@/utils/datetime';

function eventDetailText(event) {
    const metadata = event.metadata ?? {};

    if (event.event_type === 'cce') {
        return metadata.correction ?? null;
    }

    if (event.event_type === 'cancelamento') {
        return metadata.reason ?? null;
    }

    if (event.event_type === 'inutilizacao') {
        return metadata.justification ?? null;
    }

    return null;
}

function canPrintEvent(event) {
    if (event.status !== 'authorized') {
        return false;
    }

    if (event.event_type === 'cce') {
        return Boolean(event.metadata?.correction);
    }

    if (event.event_type === 'cancelamento') {
        return Boolean(event.metadata?.reason);
    }

    return false;
}

function printEventLabel(event) {
    if (event.event_type === 'cancelamento') {
        return 'Imprimir cancelamento';
    }

    if (event.event_type === 'cce') {
        return 'Imprimir CC-e';
    }

    return 'Imprimir evento';
}

function printPreviewTitle(event, fiscalDocument) {
    const nf = fiscalDocument.number ?? fiscalDocument.id;

    if (event.event_type === 'cancelamento') {
        return `Cancelamento — NF ${nf}`;
    }

    if (event.event_type === 'cce') {
        return `CC-e — NF ${nf}`;
    }

    return `Evento fiscal — NF ${nf}`;
}

export default function FiscalDocumentEventsPanel({
    fiscalDocument,
    onNewCorrection,
    onRetryCorrection,
}) {
    const { open: openPrintPreview } = usePrintPreview();
    const events = fiscalDocument?.events ?? [];
    const canAddCce = fiscalDocument?.type === 'nfe' && fiscalDocument?.status === 'authorized';

    if (events.length === 0 && !canAddCce) {
        return (
            <p className="text-sm text-gray-500 dark:text-gray-400">
                Nenhum evento fiscal registrado para este documento.
            </p>
        );
    }

    return (
        <div className="space-y-4">
            {canAddCce && (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-gray-600 dark:text-gray-300">
                        Cartas de correção, cancelamentos e demais eventos vinculados à NF-e.
                    </p>
                    <PrimaryButton type="button" icon="pen-to-square" onClick={() => onNewCorrection?.(fiscalDocument)}>
                        Nova carta de correção
                    </PrimaryButton>
                </div>
            )}

            {events.length === 0 ? (
                <p className="rounded-lg border border-dashed border-gray-200 px-4 py-6 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
                    Ainda não há eventos. Use &quot;Nova carta de correção&quot; para registrar uma CC-e.
                </p>
            ) : (
                <ul className="space-y-3">
                    {events.map((event) => {
                        const detail = eventDetailText(event);
                        const typeLabel = fiscalDocumentEventTypeLabels[event.event_type] ?? event.event_type;
                        const sequence = event.metadata?.sequence_number;

                        return (
                            <li
                                key={event.id}
                                className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900"
                            >
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                                                {typeLabel}
                                                {event.event_type === 'cce' && sequence ? (
                                                    <span className="font-normal text-gray-500"> · Sequência {sequence}</span>
                                                ) : null}
                                            </h4>
                                            <StatusBadge
                                                entityType="fiscal_document_event"
                                                value={event.status}
                                                labels={fiscalDocumentEventStatusLabels}
                                                tones={fiscalDocumentEventStatusTones}
                                            />
                                        </div>

                                        <dl className="grid gap-2 text-sm sm:grid-cols-2">
                                            <div>
                                                <dt className="text-xs uppercase tracking-wide text-gray-500">Registrado em</dt>
                                                <dd>{formatDateTime(event.created_at)}</dd>
                                            </div>
                                            {event.updated_at && event.updated_at !== event.created_at && (
                                                <div>
                                                    <dt className="text-xs uppercase tracking-wide text-gray-500">Última atualização</dt>
                                                    <dd>{formatDateTime(event.updated_at)}</dd>
                                                </div>
                                            )}
                                            {event.protocol && (
                                                <div className="sm:col-span-2">
                                                    <dt className="text-xs uppercase tracking-wide text-gray-500">Protocolo</dt>
                                                    <dd className="font-mono text-xs">{event.protocol}</dd>
                                                </div>
                                            )}
                                            {event.metadata?.cStat && (
                                                <div>
                                                    <dt className="text-xs uppercase tracking-wide text-gray-500">Código SEFAZ</dt>
                                                    <dd className="font-mono text-xs">{event.metadata.cStat}</dd>
                                                </div>
                                            )}
                                            {(event.metadata?.xMotivo || event.status === 'rejected') && (
                                                <div className="sm:col-span-2">
                                                    <dt className="text-xs uppercase tracking-wide text-gray-500">
                                                        {event.status === 'rejected' ? 'Motivo da rejeição' : 'Retorno SEFAZ'}
                                                    </dt>
                                                    <dd className="whitespace-pre-line text-gray-700 dark:text-gray-300">
                                                        {event.metadata?.xMotivo || 'Motivo não registrado. Reabra o documento ou retransmita após atualizar o sistema.'}
                                                    </dd>
                                                </div>
                                            )}
                                            {event.metadata?.sefaz_registered_at && (
                                                <div>
                                                    <dt className="text-xs uppercase tracking-wide text-gray-500">Registro na SEFAZ</dt>
                                                    <dd>{formatDateTime(event.metadata.sefaz_registered_at)}</dd>
                                                </div>
                                            )}
                                        </dl>

                                        {detail && (
                                            <div className="rounded-lg bg-gray-50 p-3 dark:bg-gray-800/60">
                                                <p className="text-xs font-medium uppercase tracking-wide text-gray-500">
                                                    {event.event_type === 'cce' ? 'Texto da correção' : 'Justificativa'}
                                                </p>
                                                <p className="mt-1 whitespace-pre-line text-sm text-gray-800 dark:text-gray-100">
                                                    {detail}
                                                </p>
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap gap-2">
                                        {canPrintEvent(event) && (
                                            <SecondaryButton
                                                type="button"
                                                icon="file-pdf"
                                                onClick={() => openPrintPreview(
                                                    absoluteRoute('fiscal.documents.events.print', {
                                                        fiscalDocument: fiscalDocument.id,
                                                        event: event.id,
                                                    }),
                                                    printPreviewTitle(event, fiscalDocument),
                                                )}
                                            >
                                                {printEventLabel(event)}
                                            </SecondaryButton>
                                        )}
                                        {event.event_type === 'cce' && event.status === 'rejected' && (
                                            <PrimaryButton
                                                type="button"
                                                icon="rotate-right"
                                                onClick={() => onRetryCorrection?.(fiscalDocument, event)}
                                            >
                                                Retransmitir
                                            </PrimaryButton>
                                        )}
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
