import { useConfirm } from '@/Components/ConfirmDialog';
import FileDropzone from '@/Components/FileDropzone';
import PersonPicker from '@/Components/Form/PersonPicker';
import Select from '@/Components/Form/Select';
import {
    RecordShowHero,
    ShowEmpty,
    ShowLayout,
    ShowSection,
    ShowSummaryList,
    ShowTimeline,
    themeFromStatus,
} from '@/Components/RecordShow';
import StatusTransitionMenu from '@/Components/Status/StatusTransitionMenu';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import PrimaryButton from '@/Components/PrimaryButton';
import Icon from '@/Components/Icon';
import {
    slaStateLabels,
    slaStateTones,
    ticketCategoryLabels,
    ticketPriorityLabels,
    ticketStatusLabels,
    ticketStatusTones,
} from '@/config/constants';
import { textareaClasses } from '@/config/formClasses';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { formatDateTime } from '@/utils/datetime';
import { fileIconName, formatFileSize } from '@/utils/files';
import { commercialDocumentHref, openCommercialDocument } from '@/utils/commercialDocumentLink';
import { reloadModalProps, reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { router, useForm } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';

const allowedTransitions = {
    open: ['in_progress', 'waiting', 'cancelled'],
    in_progress: ['waiting', 'resolved', 'cancelled'],
    waiting: ['in_progress', 'resolved', 'cancelled'],
    resolved: ['closed', 'in_progress'],
    closed: [],
    cancelled: [],
};

const occurrenceTypeLabels = {
    comment: 'Comentário',
    status_change: 'Situação',
    assignment: 'Atribuição',
    sla_event: 'SLA',
    os_created: 'O.S.',
    attachment: 'Anexo',
    reopen: 'Reabertura',
};

const transitionActionLabels = {
    in_progress: 'Iniciar atendimento',
    waiting: 'Aguardando cliente',
    resolved: 'Resolver chamado',
    closed: 'Encerrar chamado',
    cancelled: 'Cancelar chamado',
};

const irreversibleTransitions = {
    cancelled: {
        title: 'Cancelar chamado?',
        message: 'O chamado será marcado como cancelado e não poderá ser reaberto.',
        confirmLabel: 'Sim, cancelar',
    },
    closed: {
        title: 'Encerrar chamado?',
        message: 'O chamado será encerrado e não poderá ser reaberto.',
        confirmLabel: 'Sim, encerrar',
    },
};

function transitionLabel(status, currentStatus) {
    if (status === 'in_progress' && (currentStatus === 'waiting' || currentStatus === 'resolved')) {
        return 'Retomar atendimento';
    }

    return transitionActionLabels[status] ?? ticketStatusLabels[status] ?? status;
}

export default function TicketShowPanel({
    ticket,
    sla,
    stageBreakdown = {},
    unifiedAttachments = [],
    attendanceToday = null,
    relatedTickets = [],
    users = [],
    onClose,
}) {
    const [occurrenceFiles, setOccurrenceFiles] = useState([]);
    const confirm = useConfirm();
    const ticketStatusCatalog = useStatusCatalog('ticket');

    const reloadTicket = useCallback(() => {
        if (onClose && ticket?.id) {
            reloadModalProps({ _modal: 'show', _record: ticket.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    }, [onClose, ticket?.id]);

    useTenantChannel(ticket?.id ? `tickets.${ticket.id}` : null, '.ticket.updated', reloadTicket);
    useTenantChannel(ticket?.id ? `tickets.${ticket.id}` : null, '.ticket.occurrence.added', reloadTicket);

    const customerParty = ticket.parties?.find((p) => p.role === 'customer' || p.role === 'client');
    const details = ticket.ticket_details ?? ticket.ticketDetails;
    const subject = ticket.metadata?.subject ?? ticket.notes?.slice(0, 80) ?? ticket.number;

    const transitions = allowedTransitions[ticket.status] ?? [];

    const assignForm = useForm({ assigned_to: details?.assigned_to ?? '' });
    const occurrenceForm = useForm({ body: '', visibility: 'internal' });

    const handleTransition = async (status) => {
        const confirmOptions = irreversibleTransitions[status];

        if (confirmOptions) {
            const accepted = await confirm(confirmOptions);

            if (!accepted) {
                return;
            }
        }

        router.post(route('operation.tickets.transition', ticket.id), { status }, {
            preserveScroll: true,
            onSuccess: reloadTicket,
        });
    };

    const handleAssign = (e) => {
        e.preventDefault();
        assignForm.post(route('operation.tickets.assign', ticket.id), {
            preserveScroll: true,
            onSuccess: reloadTicket,
        });
    };

    const handleOccurrence = (e) => {
        e.preventDefault();
        occurrenceForm.transform((data) => ({ ...data, files: occurrenceFiles }));
        occurrenceForm.post(route('operation.tickets.occurrences.store', ticket.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                occurrenceForm.reset('body');
                setOccurrenceFiles([]);
                reloadTicket();
            },
        });
    };

    const handleConvertOs = async () => {
        const accepted = await confirm({
            title: 'Gerar ordem de serviço?',
            message: 'Uma ordem de serviço será criada a partir deste chamado.',
            confirmLabel: 'Gerar ordem de serviço',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.tickets.convert-service-order', ticket.id), {}, {
            preserveScroll: true,
            preserveState: Boolean(onClose),
            preserveUrl: Boolean(onClose),
            onSuccess: reloadTicket,
        });
    };

    const serviceOrderChild = ticket.service_order_child ?? ticket.serviceOrderChild;
    const serviceOrderHref = serviceOrderChild
        ? commercialDocumentHref({ ...serviceOrderChild, type: 'service_order' })
        : null;

    const occurrences = useMemo(
        () => [...(ticket.ticket_occurrences ?? ticket.ticketOccurrences ?? [])].sort(
            (a, b) => new Date(b.occurred_at ?? b.created_at) - new Date(a.occurred_at ?? a.created_at),
        ),
        [ticket],
    );

    const forwardTransition = transitions.find((status) => !['cancelled', 'waiting'].includes(status)) ?? null;
    const statusLabel = (status) => ticketStatusCatalog.labels?.[status] ?? ticketStatusLabels[status] ?? status;
    const assignedName = details?.assigned_to
        ? (users.find((user) => String(user.id) === String(details.assigned_to))?.name ?? null)
        : null;
    const visibleStages = Object.entries(stageBreakdown).filter(([, row]) => row.seconds > 0);

    const actions = [
        ...transitions.map((status) => ({
            key: `transition-${status}`,
            label: transitionLabel(status, ticket.status),
            icon: status === 'cancelled' ? 'ban' : status === 'resolved' ? 'circle-check' : status === 'closed' ? 'lock' : status === 'waiting' ? 'hourglass-half' : 'play',
            variant: status === 'cancelled' ? 'danger' : status === forwardTransition ? 'primary' : undefined,
            section: status === 'cancelled' ? undefined : status === forwardTransition ? undefined : 'Mudar situação',
            menu: status !== forwardTransition && status !== 'cancelled',
            onClick: () => handleTransition(status),
        })),
        !serviceOrderChild && {
            key: 'convert-os',
            label: 'Gerar ordem de serviço',
            icon: 'screwdriver-wrench',
            variant: forwardTransition ? undefined : 'primary',
            onClick: handleConvertOs,
        },
    ];

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(ticket.status)}
                eyebrow="Chamado"
                eyebrowIcon="headset"
                title={ticket.number || 'Chamado'}
                subtitle={subject}
                badge={(
                    <StatusTransitionMenu
                        entityType="ticket"
                        recordId={ticket.id}
                        onChanged={reloadTicket}
                        fallback={<StatusBadge entityType="ticket" value={ticket.status} labels={ticketStatusLabels} tones={ticketStatusTones} size="lg" />}
                    />
                )}
                meta={[
                    `Aberto em ${formatDateTime(ticket.created_at)}`,
                    ticket.branch?.name,
                ]}
                facts={[
                    { label: 'Cliente', icon: 'user', value: customerParty?.partner?.name ?? '—' },
                    { label: 'Categoria', icon: 'tag', value: ticketCategoryLabels[details?.category] ?? '—' },
                    { label: 'Prioridade', icon: 'flag', value: ticketPriorityLabels[details?.priority] ?? '—' },
                    { label: 'Responsável', icon: 'user-gear', value: assignedName ?? 'Sem responsável' },
                ]}
                actions={actions}
            />

            <ShowLayout
                aside={(
                    <>
                        <ShowSection title="Responsável" icon="user-gear">
                            <form onSubmit={handleAssign} className="space-y-3">
                                <PersonPicker
                                    value={assignForm.data.assigned_to ?? ''}
                                    onChange={(val) => assignForm.setData('assigned_to', val || '')}
                                    options={users}
                                    allowEmpty
                                />
                                <PrimaryButton type="submit" disabled={assignForm.processing} className="w-full justify-center">
                                    Atribuir
                                </PrimaryButton>
                            </form>
                        </ShowSection>

                        {sla && (
                            <ShowSection title="Prazos (SLA)" icon="stopwatch" description="Calculados em hora útil da filial.">
                                <div className="space-y-3">
                                    <SlaCard title="1ª resposta" state={sla.first_response} dueAt={sla.first_response_due_at} metAt={sla.first_responded_at} />
                                    <SlaCard title="Resolução" state={sla.resolution} dueAt={sla.resolution_due_at} metAt={details?.resolved_at} />
                                </div>
                                {attendanceToday && (
                                    <p className="mt-3 rounded-xl bg-gray-50 px-3 py-2 text-xs text-gray-600 dark:bg-gray-800/60 dark:text-gray-300">
                                        <span className="font-semibold">Atendimento hoje:</span> {attendanceToday.label}
                                    </p>
                                )}
                            </ShowSection>
                        )}

                        {serviceOrderChild && (
                            <ShowSection title="Ordem de serviço" icon="screwdriver-wrench">
                                {serviceOrderHref ? (
                                    <button
                                        type="button"
                                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400"
                                        onClick={() => openCommercialDocument({ ...serviceOrderChild, type: 'service_order' })}
                                    >
                                        {serviceOrderChild.number}
                                        <Icon name="arrow-up-right-from-square" className="text-[10px]" />
                                    </button>
                                ) : (
                                    <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{serviceOrderChild.number}</p>
                                )}
                            </ShowSection>
                        )}

                        {visibleStages.length > 0 && (
                            <ShowSection title="Tempo por etapa" icon="chart-simple">
                                <ShowSummaryList
                                    items={visibleStages.map(([status, row]) => ({ label: statusLabel(status), value: row.label }))}
                                />
                            </ShowSection>
                        )}

                        {relatedTickets.length > 0 && (
                            <ShowSection title="Chamados relacionados" icon="link" count={relatedTickets.length}>
                                <ShowSummaryList
                                    items={relatedTickets.map((related) => ({
                                        label: related.number ?? `#${related.id}`,
                                        value: statusLabel(related.status),
                                    }))}
                                />
                            </ShowSection>
                        )}
                    </>
                )}
            >
                {ticket.notes && (
                    <ShowSection title="Descrição" icon="align-left">
                        <p className="whitespace-pre-wrap text-sm leading-relaxed text-gray-700 dark:text-gray-200">{ticket.notes}</p>
                    </ShowSection>
                )}

                <ShowSection title="Atividade" icon="comments" count={occurrences.length || null} description="Registre o andamento e acompanhe o histórico do chamado.">
                    <form onSubmit={handleOccurrence} className="rounded-2xl border border-gray-200 bg-gray-50/60 p-3 dark:border-gray-800 dark:bg-gray-800/30">
                        <textarea
                            rows={3}
                            className={textareaClasses}
                            value={occurrenceForm.data.body}
                            onChange={(e) => occurrenceForm.setData('body', e.target.value)}
                            placeholder="Descreva o andamento, contato com cliente ou ação interna…"
                        />
                        {occurrenceForm.errors.body && (
                            <p className="mt-1 text-sm text-red-600">{occurrenceForm.errors.body}</p>
                        )}
                        <div className="mt-3">
                            <FileDropzone
                                accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"
                                multiple
                                compact
                                hint="Anexar arquivos (arraste ou clique)"
                                onFiles={(incoming) => setOccurrenceFiles((current) => [...current, ...incoming])}
                            />
                        </div>
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <div className="w-52">
                                    <Select
                                        value={occurrenceForm.data.visibility}
                                        onChange={(e) => occurrenceForm.setData('visibility', e.target.value)}
                                        aria-label="Visibilidade"
                                    >
                                        <option value="internal">Interna</option>
                                        <option value="public">Visível ao cliente</option>
                                    </Select>
                                </div>
                                {occurrenceFiles.length > 0 && (
                                    <span className="text-xs text-gray-500">{occurrenceFiles.length} arquivo(s) selecionado(s)</span>
                                )}
                            </div>
                            <PrimaryButton type="submit" icon="paper-plane" disabled={occurrenceForm.processing}>
                                Registrar ocorrência
                            </PrimaryButton>
                        </div>
                    </form>

                    <div className="mt-5">
                        {occurrences.length === 0 ? (
                            <ShowEmpty icon="comments" title="Nenhuma ocorrência registrada" description="As mudanças de situação, atribuições e comentários aparecem aqui." />
                        ) : (
                            <ShowTimeline
                                items={occurrences.map((occurrence) => ({
                                    key: occurrence.id,
                                    icon: occurrenceIcons[occurrence.type] ?? 'comment',
                                    tone: occurrenceTones[occurrence.type] ?? 'neutral',
                                    time: formatDateTime(occurrence.occurred_at ?? occurrence.created_at),
                                    title: (
                                        <span className="inline-flex flex-wrap items-center gap-2">
                                            {occurrenceTypeLabels[occurrence.type] ?? occurrence.type}
                                            {occurrence.user_name && (
                                                <span className="font-normal text-gray-500 dark:text-gray-400">por {occurrence.user_name}</span>
                                            )}
                                            {occurrence.visibility === 'public' && (
                                                <span className="rounded-md bg-sky-100 px-1.5 py-0.5 text-[11px] font-medium text-sky-800 dark:bg-sky-900/40 dark:text-sky-200">
                                                    Visível ao cliente
                                                </span>
                                            )}
                                        </span>
                                    ),
                                    description: (
                                        <>
                                            {occurrence.body && <p className="whitespace-pre-wrap">{occurrence.body}</p>}
                                            {(occurrence.attachments ?? []).length > 0 && (
                                                <ul className="mt-2 space-y-1">
                                                    {occurrence.attachments.map((file) => (
                                                        <li key={file.id}><AttachmentLink file={file} /></li>
                                                    ))}
                                                </ul>
                                            )}
                                        </>
                                    ),
                                }))}
                            />
                        )}
                    </div>
                </ShowSection>

                {unifiedAttachments.length > 0 && (
                    <ShowSection title="Anexos" icon="paperclip" count={unifiedAttachments.length}>
                        <ul className="divide-y divide-gray-100 dark:divide-gray-800">
                            {unifiedAttachments.map((file) => (
                                <li key={file.id} className="flex items-center justify-between gap-3 py-2 text-sm first:pt-0 last:pb-0">
                                    <div className="min-w-0">
                                        <AttachmentLink file={file} />
                                        <p className="text-xs text-gray-500">{file.origin_label}</p>
                                    </div>
                                    <span className="shrink-0 text-xs text-gray-400">{formatFileSize(file.size)}</span>
                                </li>
                            ))}
                        </ul>
                    </ShowSection>
                )}
            </ShowLayout>
        </div>
    );
}

const occurrenceIcons = {
    comment: 'comment',
    status_change: 'arrow-right-arrow-left',
    assignment: 'user-gear',
    sla_event: 'stopwatch',
    os_created: 'screwdriver-wrench',
    attachment: 'paperclip',
    reopen: 'rotate-left',
};

const occurrenceTones = {
    status_change: 'accent',
    assignment: 'accent',
    sla_event: 'warning',
    os_created: 'positive',
    reopen: 'warning',
};

function SlaCard({ title, state, dueAt, metAt }) {
    const lateMet = state === 'breached' && Boolean(metAt);
    const labels = lateMet
        ? { ...slaStateLabels, breached: 'Violado (respondido atrasado)' }
        : slaStateLabels;

    return (
        <div className="rounded-xl border border-gray-100 bg-gray-50/60 p-3 dark:border-gray-800 dark:bg-gray-800/40">
            <div className="flex items-center justify-between gap-2">
                <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{title}</h4>
                <StatusBadge value={state} labels={labels} tones={slaStateTones} />
            </div>
            {dueAt && !metAt && (
                <p className="mt-2 text-xs text-gray-500">Prazo: {formatDateTime(dueAt)}</p>
            )}
            {metAt && !lateMet && (
                <p className="mt-2 text-xs text-green-700 dark:text-green-300">Cumprido em {formatDateTime(metAt)}</p>
            )}
            {lateMet && (
                <p className="mt-2 text-xs text-red-700 dark:text-red-300">Respondido atrasado em {formatDateTime(metAt)}</p>
            )}
        </div>
    );
}

function AttachmentLink({ file }) {
    const href = file.url ?? route('attachments.show', file.id);
    return (
        <a
            href={href}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-2 text-indigo-600 hover:underline dark:text-indigo-400"
        >
            <i className={`fa-solid fa-${fileIconName(file.mime_type ?? file.mime)} text-xs`} aria-hidden />
            <span className="truncate">{file.filename ?? file.name}</span>
        </a>
    );
}
