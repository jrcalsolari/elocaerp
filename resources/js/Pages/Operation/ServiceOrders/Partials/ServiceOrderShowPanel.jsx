import StatusTransitionMenu from '@/Components/Status/StatusTransitionMenu';
import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowEmpty,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import {
    maintenanceStatusLabels,
    maintenanceStatusTones,
    maintenanceTypeLabels,
    serviceOrderPriorityLabels,
} from '@/config/constants';
import FiscalDocumentOriginSection from '@/Components/Fiscal/FiscalDocumentOriginSection';
import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import { fiscalSetupBlockingMessage } from '@/utils/fiscalEmissionSetup';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useConfirm } from '@/Components/ConfirmDialog';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import { reloadModalProps, reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { router, usePage } from '@inertiajs/react';
import { formatMoney } from '@/utils/money';
import { useMemo } from 'react';

const formatDateTime = (value) =>
    value ? new Date(value).toLocaleString('pt-BR') : '—';

const equipmentSummary = (record) => {
    const equipments = record?.metadata?.equipments ?? [];
    if (equipments.length === 0) {
        return record?.asset?.serial_number ?? record?.asset?.asset_tag ?? '—';
    }

    return equipments.map((item) => item.name || item.serial || 'Equipamento').join(', ');
};

export default function ServiceOrderShowPanel({
    record,
    transitions = [],
    hasFinancialPosting = false,
    canCancel = false,
    fiscalReadiness: documentFiscalReadiness,
    onClose,
    onEdit,
}) {
    const confirm = useConfirm();
    const { open: openPrintPreview } = usePrintPreview();
    const pageFiscalReadiness = usePage().props.fiscalEmissionReadiness;
    // QA2-COM-056: aviso e trava pela filial da O.S., não pela filial principal.
    const fiscalReadiness = documentFiscalReadiness !== undefined ? documentFiscalReadiness : pageFiscalReadiness;

    if (!record) {
        return null;
    }

    const customerParty = record.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    );
    const technicians = (record.parties ?? []).filter((party) => party.role === 'technician');
    const equipments = record.metadata?.equipments ?? [];

    const primaryNfse = useMemo(
        () => (record.fiscal_documents ?? []).find((doc) => doc.type === 'nfse') ?? null,
        [record.fiscal_documents],
    );

    const showEmitNfse = record.status !== 'cancelled' && (
        !primaryNfse || ['draft', 'rejected'].includes(primaryNfse.status)
    );

    const reload = () => {
        if (onClose && record?.id) {
            reloadModalProps({ _modal: 'show', _record: record.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    };

    const handleCancel = async () => {
        // QA2-COM-055 (RN-AUD-05): o diálogo pede o motivo; o confirm devolve o texto digitado.
        const reason = await confirm({
            title: 'Cancelar O.S.?',
            message: 'A ordem de serviço será marcada como cancelada.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
            prompt: documentCancelReasonPrompt,
        });

        if (!reason) {
            return;
        }

        router.post(route('operation.service-orders.transition', record.id), { status: 'cancelled', reason }, {
            preserveScroll: true,
            onSuccess: reload,
        });
    };

    const handleTransition = (status) => {
        if (status === 'cancelled') {
            handleCancel();

            return;
        }

        router.post(route('operation.service-orders.transition', record.id), { status }, {
            preserveScroll: true,
            onSuccess: reload,
        });
    };

    const emitNfse = async () => {
        const blockMessage = fiscalSetupBlockingMessage(fiscalReadiness, 'nfse');

        if (blockMessage) {
            await confirm({
                title: 'Configuração fiscal incompleta',
                message: blockMessage,
                confirmLabel: 'Entendi',
                cancelLabel: 'Fechar',
                variant: 'primary',
            });

            return;
        }

        const accepted = await confirm({
            title: 'Emitir NFS-e?',
            message: 'A nota será transmitida ao ADN a partir desta O.S.',
            confirmLabel: 'Emitir NFS-e',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.service-orders.emit-nfse', record.id), {}, {
            preserveScroll: true,
            onSuccess: reload,
        });
    };

    const actions = [
        showEmitNfse && { key: 'emit-nfse', label: 'Emitir NFS-e', icon: 'file-invoice', variant: 'primary', onClick: emitNfse },
        onEdit && { key: 'edit', label: 'Editar', icon: 'pen', onClick: onEdit },
        {
            key: 'print',
            label: 'Imprimir',
            icon: 'print',
            onClick: () => openPrintPreview(
                absoluteRoute('commercial.documents.print', record.id),
                `O.S. — ${record.number ?? 'documento'}`,
            ),
        },
        ...transitions
            .filter((transition) => transition.value !== 'cancelled' || !canCancel)
            .map((transition) => ({
                key: `transition-${transition.value}`,
                label: transition.label,
                icon: 'arrow-right-arrow-left',
                menu: true,
                section: 'Mudar situação',
                onClick: () => handleTransition(transition.value),
            })),
        canCancel && { key: 'cancel', label: 'Cancelar O.S.', icon: 'ban', variant: 'danger', onClick: handleCancel },
    ];

    const fieldVisits = record.field_visits ?? [];
    const items = record.items ?? [];
    const titles = record.financial_titles ?? [];
    const equipmentSourceLabel = record.metadata?.equipment_source
        ? ({
            rental: 'Alugado',
            stock: 'Estoque',
            third_party: 'De terceiro',
            standalone: 'Avulso',
        }[record.metadata.equipment_source] ?? record.metadata.equipment_source)
        : null;

    return (
        <div className="space-y-5">
            {showEmitNfse && <FiscalEmissionSetupAlert documentType="nfse" readiness={fiscalReadiness} />}
            <RecordShowHero
                theme={themeFromStatus(record.status)}
                eyebrow="Ordem de serviço"
                eyebrowIcon="screwdriver-wrench"
                title={record.number || 'O.S.'}
                subtitle={customerParty?.partner?.name ?? equipmentSummary(record)}
                meta={[customerParty?.partner?.name ? equipmentSummary(record) : null].filter((value) => value && value !== '—')}
                badge={(
                    <StatusTransitionMenu
                        entityType="service_order"
                        recordId={record.id}
                        onChanged={reload}
                        fallback={<StatusBadge
                        entityType="service_order"
                        value={record.status}
                        labels={maintenanceStatusLabels}
                        tones={maintenanceStatusTones}
                        size="lg"
                    />}
                    />
                )}
                chips={[serviceOrderPriorityLabels[record.priority]].filter(Boolean)}
                amount={formatMoney(record.total)}
                amountLabel="Total"
                amountHint={hasFinancialPosting ? 'Financeiro lançado' : 'Financeiro pendente'}
                amountHintClassName={hasFinancialPosting ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}
                facts={[
                    { label: 'Entrada', icon: 'right-to-bracket', value: formatDateTime(record.entry_at) },
                    { label: 'Saída prevista', icon: 'calendar-check', value: formatDateTime(record.due_at) },
                    { label: 'Tipo de O.S.', icon: 'tag', value: maintenanceTypeLabels[record.metadata?.maintenance_type] ?? '—' },
                    { label: 'Técnicos', icon: 'user-gear', value: technicians.length ? technicians.map((party) => party.partner?.name).filter(Boolean).join(', ') : 'Nenhum' },
                ]}
                actions={actions}
            />

            <ShowLayout
                aside={(
                    <>
                        <ShowSection title="Vínculos" icon="link">
                            <ShowFieldGrid columns={1}>
                                <ShowDetailField label="Cliente" icon="user" value={customerParty?.partner?.name} />
                                {record.parent && <ShowDetailField label="Chamado de origem" icon="headset" value={record.parent.number} />}
                                {record.linked_rental && (
                                    <ShowDetailField label="Contrato / locação" icon="file-contract" value={record.linked_rental.number} />
                                )}
                                {equipmentSourceLabel && <ShowDetailField label="Origem do equipamento" icon="box" value={equipmentSourceLabel} />}
                            </ShowFieldGrid>
                        </ShowSection>

                        <ShowSection title="Financeiro" icon="wallet" count={titles.length || null}>
                            {titles.length > 0 ? (
                                <ul className="space-y-2">
                                    {titles.map((title) => (
                                        <li key={title.id} className="rounded-xl bg-gray-50 px-3 py-2 text-sm dark:bg-gray-800/50">
                                            <div className="flex items-center justify-between gap-3">
                                                <span className="min-w-0 truncate text-gray-700 dark:text-gray-300">{title.description}</span>
                                                <span className="shrink-0 font-semibold tabular-nums">{formatMoney(title.amount)}</span>
                                            </div>
                                            <div className="mt-1"><StatusBadge entityType="financial_title" value={title.status} /></div>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <ShowEmpty icon="wallet" title="Nenhum título lançado" />
                            )}
                        </ShowSection>
                    </>
                )}
            >
                <ShowSection title="Itens" icon="boxes-stacked" count={items.length} flush>
                    <ShowTable
                        rows={items}
                        empty="Nenhum item na O.S."
                        columns={[
                            { key: 'description', label: 'Descrição', render: (item) => <span className="font-medium">{item.description || item.product?.name}</span> },
                            { key: 'total', label: 'Total', align: 'end', render: (item) => <span className="font-semibold">{formatMoney(item.total)}</span> },
                        ]}
                    />
                </ShowSection>

                {equipments.length > 0 && (
                    <ShowSection title="Equipamentos" icon="toolbox" count={equipments.length}>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {equipments.map((equipment, index) => (
                                <div key={index} className="rounded-xl border border-gray-100 bg-gray-50/60 p-3 text-sm dark:border-gray-800 dark:bg-gray-800/40">
                                    <p className="font-semibold text-gray-900 dark:text-gray-100">{equipment.name}</p>
                                    <p className="text-xs text-gray-500 dark:text-gray-400">{[equipment.brand, equipment.model, equipment.serial].filter(Boolean).join(' · ')}</p>
                                    {equipment.defects && <p className="mt-2 text-gray-700 dark:text-gray-300"><span className="font-medium">Defeitos:</span> {equipment.defects}</p>}
                                    {equipment.report && <p className="mt-1 text-gray-700 dark:text-gray-300"><span className="font-medium">Laudo:</span> {equipment.report}</p>}
                                </div>
                            ))}
                        </div>
                    </ShowSection>
                )}

                {fieldVisits.length > 0 && (
                    <ShowSection title="Visitas de campo" icon="location-dot" count={fieldVisits.length} flush>
                        <ShowTable
                            rows={fieldVisits}
                            columns={[
                                { key: 'sequence', label: '#', render: (visit) => <span className="font-semibold">#{visit.sequence}</span> },
                                { key: 'status', label: 'Situação', render: (visit) => <StatusBadge entityType="field_visit" value={visit.status} /> },
                                { key: 'scheduled_at', label: 'Agendada', render: (visit) => formatDateTime(visit.scheduled_at) },
                                { key: 'technician', label: 'Técnico', render: (visit) => visit.responsible_technician?.partner?.name ?? '—' },
                                {
                                    key: 'sla',
                                    label: 'SLA de despacho',
                                    render: (visit) => (visit.sla_dispatch_due_at
                                        ? <span className="text-amber-700 dark:text-amber-300">{formatDateTime(visit.sla_dispatch_due_at)}</span>
                                        : '—'),
                                },
                            ]}
                        />
                    </ShowSection>
                )}

                <FiscalDocumentOriginSection
                    fiscalDocument={primaryNfse}
                    title="NFS-e da O.S."
                    onReload={reload}
                />
            </ShowLayout>
        </div>
    );
}
