import { pushEphemeralFlash } from '@/utils/pushEphemeralFlash';
import { postJsonUrl } from '@/utils/postJsonUrl';
import { useCallback, useEffect, useMemo, useState } from 'react';

const BULK_TASK_TYPE = 'bulk_approve_proposals';
const IMPORT_COMMIT_TASK_TYPE = 'import_commit';

function isBulkApproveTaskRunning(task) {
    return task?.type === BULK_TASK_TYPE && task?.status === 'running';
}

function isImportCommitTaskRunning(task) {
    return task?.type === IMPORT_COMMIT_TASK_TYPE && task?.status === 'running';
}

export function useActivationProposalMutations({
    selectedProject,
    proposals: serverProposals,
    proposalsPendingByKind: serverPendingByKind,
    proposalFilters: serverProposalFilters,
    journey: serverJourney,
    fiscalGate: serverFiscalGate,
    longRunningTask: serverLongRunningTask = null,
    readOnly,
}) {
    const [proposals, setProposals] = useState(serverProposals);
    const [proposalsPendingByKind, setProposalsPendingByKind] = useState(serverPendingByKind ?? {});
    const [proposalFilters, setProposalFilters] = useState(serverProposalFilters);
    const [journey, setJourney] = useState(serverJourney);
    const [fiscalGate, setFiscalGate] = useState(serverFiscalGate);
    const [selectedProjectView, setSelectedProjectView] = useState(selectedProject);
    const [busyProposalId, setBusyProposalId] = useState(null);
    const [bulkBusy, setBulkBusy] = useState(false);
    const [longRunningTask, setLongRunningTask] = useState(serverLongRunningTask);

    const bulkTaskRunning = isBulkApproveTaskRunning(longRunningTask);
    const importCommitRunning = isImportCommitTaskRunning(longRunningTask);
    const proposalsLocked = bulkBusy || bulkTaskRunning || importCommitRunning || Boolean(busyProposalId);

    useEffect(() => {
        setLongRunningTask(serverLongRunningTask);
    }, [serverLongRunningTask]);

    useEffect(() => {
        if (!bulkTaskRunning) {
            setBulkBusy(false);
        }
    }, [bulkTaskRunning]);

    useEffect(() => {
        setProposals(serverProposals);
    }, [serverProposals]);

    useEffect(() => {
        setProposalsPendingByKind(serverPendingByKind ?? {});
    }, [serverPendingByKind]);

    useEffect(() => {
        setProposalFilters(serverProposalFilters);
    }, [serverProposalFilters]);

    useEffect(() => {
        setJourney(serverJourney);
    }, [serverJourney]);

    useEffect(() => {
        setFiscalGate(serverFiscalGate);
    }, [serverFiscalGate]);

    useEffect(() => {
        setSelectedProjectView(selectedProject);
    }, [selectedProject]);

    const proposalListContext = useCallback(() => {
        const kind = proposalFilters?.kind;
        const page = proposalFilters?.page;
        const perPage = proposalFilters?.per_page;

        return {
            ...(kind ? { proposals_kind: kind } : {}),
            ...(page ? { proposals_page: page } : {}),
            ...(perPage ? { proposals_per_page: perPage } : {}),
        };
    }, [proposalFilters?.kind, proposalFilters?.page, proposalFilters?.per_page]);

    const applyPayload = useCallback((payload) => {
        if (payload.proposals != null) {
            setProposals(payload.proposals);
        }

        if (payload.proposalsPendingByKind != null) {
            setProposalsPendingByKind(payload.proposalsPendingByKind);
        }

        if (payload.proposalFilters != null) {
            setProposalFilters((current) => ({
                ...(current ?? {}),
                ...payload.proposalFilters,
                kind: payload.proposalFilters.kind ?? current?.kind,
            }));
        }

        if (payload.journey != null) {
            setJourney(payload.journey);
        }

        if (payload.fiscalGate != null) {
            setFiscalGate(payload.fiscalGate);
        }

        if (payload.selectedProject != null) {
            setSelectedProjectView((current) => ({
                ...(current ?? {}),
                ...payload.selectedProject,
            }));
        }

        if (payload.longRunningTask !== undefined) {
            setLongRunningTask(payload.longRunningTask);
        }
    }, []);

    const approve = useCallback(
        async (proposalId) => {
            if (readOnly || proposalsLocked) {
                return;
            }

            setBusyProposalId(proposalId);

            try {
                const data = await postJsonUrl(
                    route('platform.activation.proposals.approve', proposalId),
                    proposalListContext(),
                );
                applyPayload(data);
                pushEphemeralFlash(data.message ?? 'Proposta aceita.');
            } catch (error) {
                pushEphemeralFlash(error.message, 'error');
            } finally {
                setBusyProposalId(null);
            }
        },
        [applyPayload, proposalListContext, proposalsLocked, readOnly],
    );

    const reject = useCallback(
        async (proposalId) => {
            if (readOnly || proposalsLocked) {
                return;
            }

            setBusyProposalId(proposalId);

            try {
                const data = await postJsonUrl(
                    route('platform.activation.proposals.reject', proposalId),
                    proposalListContext(),
                );
                applyPayload(data);
                pushEphemeralFlash(data.message ?? 'Proposta rejeitada.');
            } catch (error) {
                pushEphemeralFlash(error.message, 'error');
            } finally {
                setBusyProposalId(null);
            }
        },
        [applyPayload, proposalListContext, proposalsLocked, readOnly],
    );

    const bulkApprove = useCallback(
        async (kind = null) => {
            if (readOnly || !selectedProject?.id || proposalsLocked) {
                return;
            }

            setBulkBusy(true);
            let queuedAsync = false;

            try {
                const data = await postJsonUrl(route('platform.activation.proposals.bulk-approve', selectedProject.id), {
                    ...proposalListContext(),
                    ...(kind ? { kind } : {}),
                });

                if (data.async) {
                    queuedAsync = true;
                    applyPayload(data);
                    pushEphemeralFlash(data.message ?? 'Aprovação em massa enfileirada.');
                } else {
                    applyPayload(data);
                    pushEphemeralFlash(data.message ?? 'Propostas processadas.');
                }
            } catch (error) {
                pushEphemeralFlash(error.message, 'error');
            } finally {
                if (!queuedAsync) {
                    setBulkBusy(false);
                }
            }
        },
        [applyPayload, proposalListContext, proposalsLocked, readOnly, selectedProject?.id],
    );

    const patchFromRealtime = useCallback(
        (patch) => {
            applyPayload(patch);
        },
        [applyPayload],
    );

    const pendingProposalsCount = useMemo(() => {
        if (selectedProjectView?.pending_proposals_count != null) {
            return selectedProjectView.pending_proposals_count;
        }

        return Object.values(proposalsPendingByKind).reduce((sum, n) => sum + (Number(n) || 0), 0);
    }, [proposalsPendingByKind, selectedProjectView?.pending_proposals_count]);

    return {
        proposals,
        proposalsPendingByKind,
        proposalFilters,
        journey,
        fiscalGate,
        selectedProjectView,
        pendingProposalsCount,
        busyProposalId,
        bulkBusy,
        proposalsLocked,
        longRunningTask,
        approve,
        reject,
        bulkApprove,
        patchFromRealtime,
    };
}