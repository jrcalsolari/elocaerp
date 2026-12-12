import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import ListSummaryChips from '@/Components/ListSummaryChips';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import ActivationProposalDiff from '@/Pages/Platform/Activation/Partials/ActivationProposalDiff';
import ActivationTaxProposalSummary from '@/Pages/Platform/Activation/Partials/ActivationTaxProposalSummary';
import {
    FISCAL_PROPOSAL_KINDS,
    PROPOSAL_KIND_GROUPS,
    PROPOSAL_KIND_META,
    PROPOSAL_KIND_ORDER,
} from '@/Pages/Platform/Activation/activationConstants';
import { ICONS } from '@/config/icons';
import { useEffect, useMemo, useState } from 'react';

const MATCH_TONES = {
    new: 'green',
    match: 'indigo',
    conflict: 'red',
    merge: 'amber',
};

function proposalLine(proposal) {
    if (proposal.kind === 'commercial_document') {
        const type = proposal.commercial_type_label ?? proposal.payload?.commercial_type ?? '';

        return `${type} · NF ${proposal.payload?.number ?? '—'}`;
    }

    if (FISCAL_PROPOSAL_KINDS.includes(proposal.kind)) {
        return proposal.payload?.title ?? proposal.payload?.tax_group_name ?? proposal.payload?.name ?? proposal.kind_label;
    }

    return proposal.payload?.name ?? '—';
}

export default function ActivationProposalsTab({
    proposals,
    pendingByKind = {},
    proposalFilters = null,
    permissions,
    onApprove,
    onReject,
    onBulkKind,
    onBulkAll,
    onKindChange,
    onPageChange,
    onPerPageChange,
    fiscalGate = null,
    deferErpCommit = true,
    readOnly = false,
    busyProposalId = null,
    bulkBusy = false,
    onRenderStatus = null,
    onRenderFooterActions = null,
}) {
    const acceptVerb = deferErpCommit ? 'Aceitar' : 'Aprovar';
    const paginator = proposals?.data ? proposals : null;
    const rows = paginator?.data ?? [];

    const counts = useMemo(() => {
        const map = Object.fromEntries(PROPOSAL_KIND_ORDER.map((k) => [k, 0]));

        PROPOSAL_KIND_ORDER.forEach((kind) => {
            map[kind] = pendingByKind[kind] ?? 0;
        });

        return map;
    }, [pendingByKind]);

    const kindsWithItems = useMemo(
        () => PROPOSAL_KIND_ORDER.filter((kind) => counts[kind] > 0),
        [counts],
    );

    const defaultGroup =
        PROPOSAL_KIND_GROUPS.find((group) => group.kinds.some((kind) => counts[kind] > 0))?.id ?? 'cadastros';
    const [groupId, setGroupId] = useState(defaultGroup);

    useEffect(() => {
        setGroupId(defaultGroup);
    }, [defaultGroup]);

    const activeGroup = PROPOSAL_KIND_GROUPS.find((group) => group.id === groupId) ?? PROPOSAL_KIND_GROUPS[0];

    const kindsInGroup = useMemo(
        () => activeGroup.kinds.filter((kind) => kindsWithItems.includes(kind)),
        [activeGroup.kinds, kindsWithItems],
    );

    const filteredEffectiveKind = proposalFilters?.kind;
    const effectiveKind =
        filteredEffectiveKind && activeGroup.kinds.includes(filteredEffectiveKind)
            ? filteredEffectiveKind
            : kindsInGroup[0] ?? filteredEffectiveKind ?? kindsWithItems[0] ?? 'partner';

    const pendingTotal = kindsWithItems.reduce((sum, kind) => sum + counts[kind], 0);
    const structuralKindActive = !FISCAL_PROPOSAL_KINDS.includes(effectiveKind);
    const structuralBlocked =
        structuralKindActive && fiscalGate && !fiscalGate.can_approve_structural && !FISCAL_PROPOSAL_KINDS.includes(effectiveKind);
    const importWaveBlocked = fiscalGate && !fiscalGate.can_approve_import_wave;
    const bulkAllTitle = importWaveBlocked
        ? 'Aceita o que está liberado agora; documentos comerciais ficam de fora até resolver os ajustes tributários pendentes.'
        : undefined;
    const meta = PROPOSAL_KIND_META[effectiveKind];
    const kindTotal = counts[effectiveKind] ?? 0;
    const approvableOnPage = rows.filter((p) => p.match_status !== 'conflict').length;
    const framed = Boolean(onRenderStatus || onRenderFooterActions);
    const blockLine =
        fiscalGate?.block_reason && (structuralKindActive ? !fiscalGate?.can_approve_structural : importWaveBlocked)
            ? fiscalGate.block_reason
            : null;

    const groupChips = useMemo(
        () =>
            PROPOSAL_KIND_GROUPS.map((group) => ({
                key: group.id,
                label: group.title,
                value: group.kinds.reduce((sum, kind) => sum + (counts[kind] ?? 0), 0),
                count: group.kinds.reduce((sum, kind) => sum + (counts[kind] ?? 0), 0),
                tone: groupId === group.id ? 'indigo' : 'gray',
                active: groupId === group.id,
                onClick: () => {
                    setGroupId(group.id);
                    const first = group.kinds.find((kind) => counts[kind] > 0) ?? group.kinds[0];
                    if (first) {
                        onKindChange?.(first);
                    }
                },
            })),
        [counts, groupId, onKindChange],
    );

    const kindChips = useMemo(
        () =>
            kindsInGroup.map((kind) => ({
                key: kind,
                label: PROPOSAL_KIND_META[kind].title,
                value: counts[kind],
                count: counts[kind],
                tone: effectiveKind === kind ? 'indigo' : 'gray',
                active: effectiveKind === kind,
                onClick: () => onKindChange?.(kind),
            })),
        [counts, effectiveKind, kindsInGroup, onKindChange],
    );

    useEffect(() => {
        if (!onRenderStatus) {
            return undefined;
        }

        if (pendingTotal === 0) {
            onRenderStatus(null);

            return undefined;
        }

        onRenderStatus(
            <div className="space-y-2">
                <ListSummaryChips items={groupChips} className="mb-0" />
                {kindsInGroup.length > 0 && <ListSummaryChips items={kindChips} className="mb-0" />}
            </div>,
        );

        return () => onRenderStatus(null);
    }, [groupChips, kindChips, kindsInGroup.length, onRenderStatus, pendingTotal]);

    useEffect(() => {
        if (!onRenderFooterActions) {
            return undefined;
        }

        if (pendingTotal === 0 || !permissions?.approve || readOnly || kindTotal === 0 || approvableOnPage === 0) {
            onRenderFooterActions(null);

            return undefined;
        }

        onRenderFooterActions(
            <>
                <PrimaryButton
                    type="button"
                    icon={ICONS.apply}
                    onClick={() => onBulkKind(effectiveKind)}
                    disabled={structuralBlocked || bulkBusy || Boolean(busyProposalId)}
                >
                    {meta?.bulkLabel}
                </PrimaryButton>
                <SecondaryButton
                    type="button"
                    icon={ICONS.layers}
                    onClick={onBulkAll}
                    disabled={pendingTotal === 0 || bulkBusy || Boolean(busyProposalId)}
                    title={bulkAllTitle}
                >
                    {deferErpCommit ? 'Aceitar tudo (sem conflito)' : 'Aprovar tudo (sem conflito)'}
                </SecondaryButton>
            </>,
        );

        return () => onRenderFooterActions(null);
    }, [
        approvableOnPage,
        bulkAllTitle,
        bulkBusy,
        busyProposalId,
        deferErpCommit,
        effectiveKind,
        kindTotal,
        meta?.bulkLabel,
        onBulkAll,
        onBulkKind,
        onRenderFooterActions,
        pendingTotal,
        permissions?.approve,
        readOnly,
        structuralBlocked,
    ]);

    const columns = useMemo(() => {
        const cols = [
            {
                key: 'label',
                label: 'Sugestão',
                sortable: false,
                render: (proposal) => (
                    <div className="min-w-0 py-0.5">
                        <p className="truncate font-medium text-gray-900 dark:text-gray-100">
                            {proposalLine(proposal)}
                        </p>
                        <ActivationTaxProposalSummary proposal={proposal} />
                        <ActivationProposalDiff payload={proposal.payload} snapshot={proposal.current_snapshot} />
                    </div>
                ),
            },
            {
                key: 'match_status',
                label: 'Conciliação',
                sortable: false,
                render: (proposal) => (
                    <StatusBadge
                        value={proposal.match_status}
                        labels={{ [proposal.match_status]: proposal.match_status_label }}
                        tones={MATCH_TONES}
                    />
                ),
            },
        ];

        if (permissions?.approve && !readOnly) {
            cols.push({
                key: 'actions',
                label: 'Ações',
                sortable: false,
                render: (proposal) => {
                    const conflict = proposal.match_status === 'conflict';

                    return (
                        <div className="flex flex-wrap justify-end gap-2">
                            <PrimaryButton
                                type="button"
                                icon={ICONS.apply}
                                className="!px-2.5 !py-1 !text-xs"
                                disabled={conflict || busyProposalId === proposal.id || bulkBusy}
                                onClick={() => onApprove(proposal.id)}
                            >
                                {proposal.kind === 'fiscal_finding' ? 'Ciência' : acceptVerb}
                            </PrimaryButton>
                            <SecondaryButton
                                type="button"
                                icon={ICONS.cancel}
                                className="!px-2.5 !py-1 !text-xs"
                                disabled={busyProposalId === proposal.id || bulkBusy}
                                onClick={() => onReject(proposal.id)}
                            >
                                Rejeitar
                            </SecondaryButton>
                        </div>
                    );
                },
            });
        }

        return cols;
    }, [acceptVerb, bulkBusy, busyProposalId, onApprove, onReject, permissions?.approve, readOnly]);

    if (pendingTotal === 0) {
        return (
            <EmptyState
                icon="list-check"
                title="Nenhuma sugestão pendente"
                message="Importe notas válidas para gerar cadastros sugeridos."
            />
        );
    }

    return (
        <div className="flex min-h-0 flex-col gap-4">
            {blockLine && (
                <p
                    className={
                        framed
                            ? 'text-xs text-amber-800 dark:text-amber-200'
                            : 'rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100'
                    }
                >
                    {blockLine}
                </p>
            )}

            {!framed && <ListSummaryChips items={groupChips} className="mb-0" />}
            {!framed && kindsInGroup.length > 0 && <ListSummaryChips items={kindChips} className="mb-0" />}

            {!framed && permissions?.approve && !readOnly && kindTotal > 0 && approvableOnPage > 0 && (
                <div className="flex flex-wrap items-center gap-2">
                    <PrimaryButton
                        type="button"
                        icon={ICONS.apply}
                        onClick={() => onBulkKind(effectiveKind)}
                        disabled={structuralBlocked || bulkBusy || Boolean(busyProposalId)}
                    >
                        {meta?.bulkLabel}
                    </PrimaryButton>
                    <SecondaryButton
                        type="button"
                        icon={ICONS.layers}
                        onClick={onBulkAll}
                        disabled={pendingTotal === 0 || bulkBusy || Boolean(busyProposalId)}
                        title={bulkAllTitle}
                    >
                        {deferErpCommit ? 'Aceitar tudo (sem conflito)' : 'Aprovar tudo (sem conflito)'}
                    </SecondaryButton>
                </div>
            )}

            <p className="text-xs text-gray-500 dark:text-gray-400">
                {meta?.subtitle}
                {kindTotal > 0 && (
                    <span className="text-gray-400 dark:text-gray-500">
                        {' '}
                        · {kindTotal.toLocaleString('pt-BR')} pendente{kindTotal === 1 ? '' : 's'}
                    </span>
                )}
            </p>

            <DataTable
                columns={columns}
                paginator={paginator ?? undefined}
                rows={paginator ? undefined : rows}
                scrollBody
                pageQueryKey="proposals_page"
                onPageChange={onPageChange}
                onPerPageChange={onPerPageChange}
            />
        </div>
    );
}