import { formatQty } from '@/utils/quantity';
import StatusTransitionMenu from '@/Components/Status/StatusTransitionMenu';
import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowStepper,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import FormAlert from '@/Components/Form/FormAlert';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    rentalTransitionActionLabels,
} from '@/config/constants';
import { useConfirm } from '@/Components/ConfirmDialog';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { router, usePage } from '@inertiajs/react';
import { buildRentalCancelConfirmOptions } from '@/utils/rentalCancelConfirm';
import RentalAssignAssetsPanel from '@/Pages/Commercial/Documents/Partials/RentalAssignAssetsPanel';
import RentalBillingSchedulePanel from '@/Pages/Commercial/Documents/Partials/RentalBillingSchedulePanel';
import RentalRenewalPanel from '@/Pages/Commercial/Documents/Partials/RentalRenewalPanel';
import { useCallback, useMemo, useRef, useState } from 'react';
import { formatMoney } from '@/utils/money';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { reloadModalProps, reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { workspacePathname } from '@/utils/workspaceTabUrl';

const ADJUSTMENT_INDEX_LABELS = { ipca: 'IPCA', igpm: 'IGP-M', inpc: 'INPC', fixed: 'Percentual fixo' };

const TRAIL_STEPS = [
    { key: 'contracted', label: 'Contratado' },
    { key: 'shipped', label: 'Enviado' },
    { key: 'in_possession', label: 'Em posse' },
    { key: 'returned', label: 'Retornado' },
    { key: 'released', label: 'Liberado' },
];

function trailStepState(stepKey, progress) {
    const contracted = Number(progress?.contracted ?? 0);
    const shipped = Number(progress?.shipped ?? 0);
    const returned = Number(progress?.returned ?? 0);
    const inPossession = Number(progress?.in_possession ?? 0);

    switch (stepKey) {
    case 'contracted':
        return contracted > 0 ? 'done' : 'pending';
    case 'shipped':
        if (shipped <= 0) return contracted > 0 ? 'current' : 'pending';
        return shipped + 0.0001 >= contracted ? 'done' : 'current';
    case 'in_possession':
        if (inPossession > 0) return 'current';
        return shipped > 0 ? 'done' : 'pending';
    case 'returned':
        if (returned <= 0) return inPossession > 0 ? 'pending' : shipped > 0 ? 'current' : 'pending';
        return inPossession <= 0 && returned + 0.0001 >= shipped ? 'done' : 'current';
    case 'released':
        if (inPossession > 0) return 'pending';
        return returned > 0 && shipped > 0 && returned + 0.0001 >= shipped ? 'done' : 'pending';
    default:
        return 'pending';
    }
}

function OperationalTrail({ progress }) {
    if (!progress) {
        return null;
    }

    const counts = {
        contracted: progress.contracted ?? 0,
        shipped: progress.shipped ?? 0,
        in_possession: progress.in_possession ?? 0,
        returned: progress.returned ?? 0,
    };

    return (
        <ShowSection title="Andamento físico" icon="route" description="Do contrato à liberação dos equipamentos.">
            <ShowStepper
                steps={TRAIL_STEPS.map((step) => ({
                    key: step.key,
                    label: step.label,
                    state: trailStepState(step.key, progress),
                    value: counts[step.key],
                }))}
            />
            {(progress.progress ?? []).length > 0 ? (
                <div className="mt-5 overflow-hidden rounded-xl border border-gray-100 dark:border-gray-800">
                    <ShowTable
                        rows={progress.progress}
                        getKey={(line) => line.product_id}
                        columns={[
                            { key: 'product_name', label: 'Produto', render: (line) => <span className="font-medium">{line.product_name}</span> },
                            { key: 'contracted', label: 'Contratado', align: 'end' },
                            { key: 'shipped', label: 'Enviado', align: 'end' },
                            { key: 'in_possession', label: 'Em posse', align: 'end' },
                            { key: 'returned', label: 'Retornado', align: 'end' },
                        ]}
                    />
                </div>
            ) : null}
        </ShowSection>
    );
}

export default function RentalShowPanel({
    rental,
    transitions = [],
    suggestedTransition = null,
    canCancel = false,
    cancelAssessment = null,
    canAssignAssets = false,
    canDefineBillingSchedule = false,
    canRenew = false,
    renewalMode = 'extend',
    operationalProgress = null,
    pendingInspectionsCount = 0,
    pendingBillingCyclesCount = 0,
    expiredWithoutShipment = false,
    cancellationReason = null,
    onClose,
}) {
    const confirm = useConfirm();
    const [cancelBlockMessage, setCancelBlockMessage] = useState(null);
    const [renewing, setRenewing] = useState(false);
    // QA2-X-028: a transição trava o botão até a resposta (o duplo clique não manda a segunda requisição).
    const [transitioning, setTransitioning] = useState(false);
    const transitioningRef = useRef(false);
    const pageErrors = usePage().props.errors;
    const pageCancelError = pageErrors?.cancel ?? pageErrors?.reason;
    const cancelErrorMessage = cancelBlockMessage
        ?? (Array.isArray(pageCancelError) ? pageCancelError[0] : pageCancelError);

    const reloadRental = useCallback(() => {
        if (!rental?.id) {
            return;
        }

        if (onClose) {
            reloadModalProps({ _modal: 'show-rental', _record: rental.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    }, [onClose, rental?.id]);

    const openWorkspaceCreate = useCallback((routeName, documentId) => {
        queueWorkspaceModal({
            routeName,
            type: 'create',
            reloadOnly: ['modalProps', 'createFormProps'],
            data: { document_id: documentId },
        });
        router.visit(workspacePathname(route(routeName)), {
            preserveState: true,
            preserveScroll: true,
        });
    }, []);

    const nextActions = useMemo(() => {
        const actions = [];
        // QA2-COM-019: vencida sem envio não sugere "Enviar"; o aviso sugere reprogramar ou cancelar.
        const shipAction = operationalProgress?.can_ship
            ? {
                key: 'ship',
                label: expiredWithoutShipment ? 'Enviar mesmo assim' : 'Enviar',
                tone: expiredWithoutShipment ? 'secondary' : 'primary',
                onClick: () => openWorkspaceCreate('operation.shipments.index', rental.id),
            }
            : null;

        if (shipAction && !expiredWithoutShipment) {
            actions.push(shipAction);
        }

        if (operationalProgress?.can_return) {
            actions.push({
                key: 'return',
                label: 'Retornar',
                tone: 'primary',
                onClick: () => openWorkspaceCreate('operation.rental-returns.index', rental.id),
            });
        }

        if (pendingInspectionsCount > 0) {
            actions.push({
                key: 'inspect',
                label: `Vistoriar (${pendingInspectionsCount})`,
                tone: 'secondary',
                onClick: () => {
                    router.visit(workspacePathname(route('operation.inspections.index')), {
                        preserveState: true,
                        preserveScroll: true,
                        data: { commercial_document_id: rental.id },
                    });
                },
            });
        }

        if (pendingBillingCyclesCount > 0) {
            actions.push({
                key: 'bill',
                label: `Gerar cobrança (${pendingBillingCyclesCount})`,
                tone: 'secondary',
                onClick: () => {
                    router.visit(workspacePathname(route('fiscal.billing.index')), {
                        preserveState: true,
                        preserveScroll: true,
                        data: { commercial_document_id: rental.id },
                    });
                },
            });
        }

        if (shipAction && expiredWithoutShipment) {
            actions.push(shipAction);
        }

        return actions;
    }, [
        expiredWithoutShipment,
        openWorkspaceCreate,
        operationalProgress?.can_return,
        operationalProgress?.can_ship,
        pendingBillingCyclesCount,
        pendingInspectionsCount,
        rental?.id,
    ]);

    if (!rental) {
        return null;
    }

    const assessmentBlockReason = cancelAssessment?.block_reason ?? null;

    const handleCancel = async () => {
        const accepted = await confirm(buildRentalCancelConfirmOptions(cancelAssessment));

        if (!accepted) {
            return;
        }

        // RN-AUD-05 (QA2-COM-025): o diálogo pede o motivo; o confirm devolve o texto digitado.
        const reason = typeof accepted === 'string' ? accepted : '';

        router.post(
            route('commercial.documents.cancel', rental.id),
            {
                reason,
                ...(onClose && rental?.id ? { _modal: 'show-rental', _record: rental.id } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const message = page.props.errors?.cancel ?? page.props.errors?.reason;
                    setCancelBlockMessage(
                        message ? (Array.isArray(message) ? message[0] : message) : null,
                    );
                    reloadRental();
                },
            },
        );
    };

    const awaitingApproval = ['draft', 'negotiation', 'pending'].includes(rental.status);
    const approvalTransition = transitions.find((item) => item.value === 'approved');

    const workflowTransitions = transitions.filter(
        (item) => !['approved', 'active', 'completed', 'pending'].includes(item.value),
    );
    const primaryTransition = transitions.find((item) =>
        ['approved', 'active', 'completed', 'pending'].includes(item.value),
    ) ?? transitions[0];

    // QA2-X-029: a próxima ação segue o caminho do contrato (doc 05) vindo do backend; o envio fica como ação secundária.
    const contractStep = !expiredWithoutShipment && suggestedTransition
        && transitions.some((item) => item.value === suggestedTransition.value)
        ? suggestedTransition
        : null;
    const heroPrimaryTransition = awaitingApproval && approvalTransition
        ? approvalTransition
        : contractStep;

    const customerParty = rental.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    );
    const salespersonParty = rental.parties?.find((party) => party.role === 'salesperson');
    const metadata = rental.metadata ?? {};
    // QA2-COM-071: aprovada, a locação mostra o cliente do snapshot do contrato.
    const customerSnapshot = metadata.customer_snapshot ?? null;

    const handleTransition = (status) => {
        if (transitioningRef.current) {
            return;
        }

        transitioningRef.current = true;
        setTransitioning(true);

        router.post(
            route('commercial.rentals.transition', rental.id),
            onClose && rental?.id ? { status, _modal: 'show-rental', _record: rental.id } : { status },
            {
                preserveScroll: true,
                onSuccess: reloadRental,
                onFinish: () => {
                    transitioningRef.current = false;
                    setTransitioning(false);
                },
            },
        );
    };

    const transitionLabelOf = (transition) => transition.label
        ?? rentalTransitionActionLabels[transition.value]
        ?? transition.value;
    const leadAction = heroPrimaryTransition
        ? { key: 'hero-transition', label: transitionLabelOf(heroPrimaryTransition), icon: 'circle-check', variant: 'primary', disabled: transitioning, onClick: () => handleTransition(heroPrimaryTransition.value) }
        : nextActions[0]
            ? { key: nextActions[0].key, label: nextActions[0].label, variant: nextActions[0].tone === 'primary' && !expiredWithoutShipment ? 'primary' : undefined, onClick: nextActions[0].onClick }
            : primaryTransition
                ? { key: 'primary-transition', label: transitionLabelOf(primaryTransition), variant: 'primary', disabled: transitioning, onClick: () => handleTransition(primaryTransition.value) }
                : null;
    const heroActions = [
        leadAction,
        ...(heroPrimaryTransition ? nextActions : nextActions.slice(1)).map((action) => ({
            key: action.key,
            label: action.label,
            variant: action.tone === 'primary' ? 'primary' : undefined,
            onClick: action.onClick,
        })),
        ...workflowTransitions.filter((item) => item.value !== heroPrimaryTransition?.value).map((item) => ({
            key: `workflow-${item.value}`,
            label: transitionLabelOf(item),
            icon: 'arrow-right-arrow-left',
            menu: true,
            section: 'Mudar situação',
            disabled: transitioning,
            onClick: () => handleTransition(item.value),
        })),
        // QA2-COM-072: Renovar pede a nova data de fim (não só muda a situação).
        canRenew && {
            key: 'renew',
            label: renewalMode === 'addendum' ? 'Renovar (termo aditivo)' : 'Renovar',
            icon: 'rotate',
            menu: true,
            onClick: () => setRenewing(true),
        },
        canCancel && { key: 'cancel', label: 'Cancelar locação', icon: 'ban', variant: 'danger', onClick: handleCancel },
        // QA2-X-030: o motivo do bloqueio só aparece quando o usuário pede para cancelar.
        !canCancel && assessmentBlockReason && !['cancelled', 'completed', 'reversed'].includes(rental.status) && {
            key: 'cancel-blocked',
            label: 'Cancelar locação',
            icon: 'ban',
            menu: true,
            onClick: () => setCancelBlockMessage(assessmentBlockReason),
        },
    ];

    return (
        <div className="space-y-5">
            {cancelErrorMessage ? (
                <FormAlert>{cancelErrorMessage}</FormAlert>
            ) : null}

            <RecordShowHero
                theme={themeFromStatus(rental.status)}
                eyebrow="Locação"
                eyebrowIcon="key"
                title={rental.number || 'Locação'}
                subtitle={customerSnapshot?.name ?? customerParty?.partner?.name ?? 'Cliente não informado'}
                badge={(
                    <StatusTransitionMenu
                        entityType="rental"
                        recordId={rental.id}
                        onChanged={reloadRental}
                        fallback={<StatusBadge
                        entityType="rental"
                        value={rental.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                        size="lg"
                    />}
                    />
                )}
                meta={[
                    `Criada em ${formatDateTime(rental.created_at)}`,
                    rental.branch?.name,
                ]}
                amount={formatMoney(rental.total)}
                amountLabel="Total"
                amountHint={`${formatDate(rental.start_date)} — ${formatDate(rental.end_date)}`}
                facts={[
                    { label: 'Período', icon: 'calendar', value: `${formatDate(rental.start_date)} — ${formatDate(rental.end_date)}` },
                    { label: 'Vendedor', icon: 'user-tie', value: salespersonParty?.partner?.name ?? '—' },
                    { label: 'Itens', icon: 'boxes-stacked', value: String(rental.items?.length ?? 0) },
                ]}
                actions={heroActions}
            />

            {rental.status === 'cancelled' && cancellationReason ? (
                <FormAlert tone="warning">
                    Cancelada. Motivo: <strong>{cancellationReason}</strong>
                </FormAlert>
            ) : expiredWithoutShipment ? (
                <FormAlert tone="warning">
                    Vencida sem envio: o período terminou em <strong>{formatDate(rental.end_date)}</strong> e nada saiu do pátio.
                    {' '}A reserva não segura mais os itens na disponibilidade. Reprograme o período ou cancele a locação; envie só se o cliente ainda vai receber.
                </FormAlert>
            ) : awaitingApproval && approvalTransition ? (
                <FormAlert tone="info">
                    Próxima ação sugerida: <strong>Aprovar</strong> — libera faturamento, envio e O.S. do contrato.
                </FormAlert>
            ) : contractStep ? (
                <FormAlert tone="info">
                    Próxima ação sugerida: <strong>{transitionLabelOf(contractStep)}</strong>
                </FormAlert>
            ) : nextActions.length > 0 ? (
                <FormAlert tone="info">
                    Próxima ação sugerida: <strong>{nextActions[0].label}</strong>
                </FormAlert>
            ) : null}

            <ShowLayout
                aside={(
                    <>
                        <ShowSection title="Condições" icon="file-contract">
                            <ShowFieldGrid columns={1}>
                                <ShowDetailField label="Período" icon="calendar" value={`${formatDate(rental.start_date)} — ${formatDate(rental.end_date)}`} />
                                <ShowDetailField label="Vendedor" icon="user-tie" value={salespersonParty?.partner?.name} />
                                <ShowDetailField label="Canal" icon="shop" value={rental.sales_channel?.name ?? rental.salesChannel?.name} />
                                {rental.adjustment_index ? (
                                    <ShowDetailField
                                        label="Reajuste"
                                        icon="arrow-trend-up"
                                        value={[
                                            ADJUSTMENT_INDEX_LABELS[rental.adjustment_index] ?? rental.adjustment_index,
                                            rental.adjustment_index === 'fixed' && rental.adjustment_percent !== null
                                                ? `${Number(rental.adjustment_percent).toLocaleString('pt-BR')}%`
                                                : null,
                                            `a cada ${rental.adjustment_frequency_months || 12} meses`,
                                            rental.last_adjusted_at ? `último em ${formatDate(rental.last_adjusted_at)}` : null,
                                        ].filter(Boolean).join(' · ')}
                                    />
                                ) : null}
                                {rental.early_termination_penalty_percent ? (
                                    <ShowDetailField
                                        label="Multa rescisória"
                                        icon="scale-balanced"
                                        value={`${Number(rental.early_termination_penalty_percent).toLocaleString('pt-BR')}% sobre o valor restante`}
                                    />
                                ) : null}
                                {rental.late_return_daily_fee ? (
                                    <ShowDetailField label="Multa por atraso" icon="clock" value={`${formatMoney(rental.late_return_daily_fee)} por dia`} />
                                ) : null}
                            </ShowFieldGrid>
                        </ShowSection>

                        <ShowSection title="Locais e opções" icon="location-dot">
                            <ShowFieldGrid columns={1}>
                                <ShowDetailField label="Uso" icon="helmet-safety" value={metadata.usage_location} />
                                <ShowDetailField label="Entrega" icon="truck" value={metadata.delivery_address} />
                                <ShowDetailField label="Retorno" icon="rotate-left" value={metadata.return_location} />
                            </ShowFieldGrid>
                            {(metadata.requires_approval || metadata.generate_contract) && (
                                <div className="mt-4 flex flex-wrap gap-1.5">
                                    {metadata.requires_approval && (
                                        <span className="rounded-md bg-amber-50 px-2 py-1 text-[11px] font-medium text-amber-800 ring-1 ring-inset ring-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:ring-amber-900">
                                            Exige aprovação interna
                                        </span>
                                    )}
                                    {metadata.generate_contract && (
                                        <span className="rounded-md bg-gray-50 px-2 py-1 text-[11px] font-medium text-gray-700 ring-1 ring-inset ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700">
                                            Gera contrato após confirmação
                                        </span>
                                    )}
                                </div>
                            )}
                        </ShowSection>
                    </>
                )}
            >
                <OperationalTrail progress={operationalProgress} />

                {canAssignAssets ? (
                    <RentalAssignAssetsPanel rental={rental} onClose={onClose} />
                ) : null}

                {canRenew && renewing ? (
                    <RentalRenewalPanel
                        rental={rental}
                        renewalMode={renewalMode}
                        onClose={onClose}
                        onCancel={() => setRenewing(false)}
                        onDone={() => {
                            setRenewing(false);
                            reloadRental();
                        }}
                    />
                ) : null}

                {canDefineBillingSchedule ? (
                    <RentalBillingSchedulePanel rental={rental} onClose={onClose} />
                ) : null}

                <ShowSection title="Itens" icon="boxes-stacked" count={rental.items?.length ?? 0} flush>
                    <ShowTable
                        rows={rental.items ?? []}
                        empty="Nenhum item."
                        columns={[
                            { key: 'product', label: 'Produto', render: (item) => <span className="font-medium">{item.product?.name ?? item.description ?? '—'}</span> },
                            { key: 'quantity', label: 'Qtd', align: 'end', render: (item) => formatQty(item.quantity) },
                            { key: 'unit_price', label: 'Unitário', align: 'end', render: (item) => formatMoney(item.unit_price) },
                            { key: 'total', label: 'Total', align: 'end', render: (item) => <span className="font-semibold">{formatMoney(item.total)}</span> },
                        ]}
                    />
                </ShowSection>

                {rental.notes && (
                    <ShowSection title="Observações" icon="note-sticky">
                        <p className="whitespace-pre-wrap text-sm leading-relaxed text-gray-700 dark:text-gray-200">{rental.notes}</p>
                    </ShowSection>
                )}
            </ShowLayout>
        </div>
    );
}
