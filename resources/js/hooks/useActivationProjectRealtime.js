import {
    ACTIVATION_FILES_SYNC_RELOAD_ONLY,
    ACTIVATION_PROPOSALS_SYNC_RELOAD_ONLY,
    ACTIVATION_PROGRESS_RELOAD_ONLY,
} from '@/Pages/Platform/Activation/activationConstants';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { inertiaWorkspaceVisit } from '@/utils/workspacePartialVisit';
import { stripWorkspaceAddressQuery } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const FILES_RELOAD_DEBOUNCE_MS = 2000;
const PROPOSALS_RELOAD_DEBOUNCE_MS = 800;

const PATCH_ONLY_REASONS = new Set([
    'bulk_approve_started',
    'bulk_approve_progress',
    'bulk_approve_failed',
    'import_commit_started',
    'import_commit_progress',
    'import_commit_failed',
    'import_commit_dismissed',
    'post_collection_progress',
    'fiscal_analysis_started',
]);

const PROPOSALS_RELOAD_REASONS = new Set(['bulk_approve_completed']);

const IMPORT_COMPLETE_RELOAD_ONLY = [
    'selectedProject',
    'journey',
    'longRunningTask',
    'readiness',
    'insights',
    'projects',
    'proposals',
    'proposalsPendingByKind',
    'proposalHistory',
];

const JOURNEY_RELOAD_REASONS = new Set([
    'import_commit_completed',
    'import_commit_failed',
    'import_commit_dismissed',
]);

const FILE_RELOAD_REASONS = new Set(['file_processed', 'file_queued']);

/** Fim do diagnóstico: além da jornada, traz o parecer dos especialistas e as propostas corrigidas. */
const DIAGNOSIS_RELOAD_REASONS = new Set(['post_collection_completed', 'post_collection_failed', 'fiscal_analysis_completed']);

const DIAGNOSIS_RELOAD_ONLY = [
    ...ACTIVATION_PROGRESS_RELOAD_ONLY,
    'fiscalAnalysisReport',
    'fiscalPendingByKind',
    'proposals',
    'proposalsPendingByKind',
    'readiness',
    'advisor',
];

function workspaceScroller() {
    const regions = [...document.querySelectorAll('[scroll-region]')];
    const scrolling = regions.filter((node) => node.scrollHeight > node.clientHeight + 1);
    const moved = scrolling.find((node) => node.scrollTop > 0);

    return moved
        ?? scrolling[0]
        ?? regions[0]
        ?? document.querySelector('main.min-h-0.flex-1.overflow-y-auto');
}

export function captureWorkspaceScroll() {
    const main = workspaceScroller();

    return main ? main.scrollTop : window.scrollY;
}

export function restoreWorkspaceScroll(value) {
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            const main = workspaceScroller();

            if (main) {
                main.scrollTop = value;

                return;
            }

            window.scrollTo(0, value);
        });
    });
}

function patchFromProgressPayload(payload) {
    const patch = {};

    if (payload.long_running_task !== undefined) {
        patch.longRunningTask = payload.long_running_task;
    }

    if (payload.proposals_pending_by_kind != null) {
        patch.proposalsPendingByKind = payload.proposals_pending_by_kind;
    }

    if (payload.pending_proposals_count != null) {
        patch.selectedProject = {
            pending_proposals_count: payload.pending_proposals_count,
        };
    }

    if (payload.import_committed_at !== undefined) {
        patch.selectedProject = {
            ...(patch.selectedProject ?? {}),
            import_committed_at: payload.import_committed_at,
        };
    }

    if (payload.implantation_phase != null) {
        patch.selectedProject = {
            ...(patch.selectedProject ?? {}),
            implantation_phase: payload.implantation_phase,
        };
    }

    if (payload.selectedProject != null) {
        patch.selectedProject = {
            ...(patch.selectedProject ?? {}),
            ...payload.selectedProject,
        };
    }

    if (payload.journey != null) {
        patch.journey = payload.journey;
    }

    return Object.keys(patch).length > 0 ? patch : null;
}

/**
 * Progresso ao vivo via WebSocket, com recargas Inertia mínimas para não pular scroll nem remontar a tela.
 */
export function useActivationProjectRealtime(selectedProjectId, insights, listQueryRef, options = {}) {
    const { onPatch = null } = options;
    const onPatchRef = useRef(onPatch);

    useEffect(() => {
        onPatchRef.current = onPatch;
    }, [onPatch]);

    const [liveMetrics, setLiveMetrics] = useState(null);
    const reloadTimersRef = useRef({ files: null, proposals: null, legacy: null });
    const inFlightRef = useRef({ files: false, proposals: false, legacy: false });
    const pendingRef = useRef({ files: false, proposals: false, legacy: false });

    useEffect(() => {
        setLiveMetrics(null);
    }, [selectedProjectId]);

    useEffect(
        () => () => {
            Object.values(reloadTimersRef.current).forEach((timer) => {
                if (timer) {
                    clearTimeout(timer);
                }
            });
        },
        [],
    );

    const runReload = useCallback(
        (key, onlyProps) => {
            if (inFlightRef.current[key]) {
                pendingRef.current[key] = true;

                return;
            }

            inFlightRef.current[key] = true;
            const scrollTop = captureWorkspaceScroll();
            const data = {
                ...(listQueryRef?.current ?? {}),
                project: listQueryRef?.current?.project ?? selectedProjectId,
            };

            const finish = () => {
                stripWorkspaceAddressQuery();
                restoreWorkspaceScroll(scrollTop);
                inFlightRef.current[key] = false;

                if (pendingRef.current[key]) {
                    pendingRef.current[key] = false;
                    const debounce = key === 'files' ? FILES_RELOAD_DEBOUNCE_MS : PROPOSALS_RELOAD_DEBOUNCE_MS;
                    reloadTimersRef.current[key] = setTimeout(() => runReload(key, onlyProps), debounce);
                }
            };

            const visited = inertiaWorkspaceVisit(data, onlyProps, {
                onFinish: finish,
            });

            if (!visited) {
                router.reload({
                    only: onlyProps,
                    preserveScroll: true,
                    preserveState: true,
                    preserveUrl: true,
                    onFinish: finish,
                });
            }
        },
        [listQueryRef, selectedProjectId],
    );

    const scheduleReload = useCallback(
        (key, onlyProps, debounceMs) => {
            if (inFlightRef.current[key]) {
                pendingRef.current[key] = true;

                return;
            }

            if (reloadTimersRef.current[key]) {
                clearTimeout(reloadTimersRef.current[key]);
            }

            reloadTimersRef.current[key] = setTimeout(() => runReload(key, onlyProps), debounceMs);
        },
        [runReload],
    );

    const applyLivePatch = useCallback((payload) => {
        const patch = patchFromProgressPayload(payload);

        if (patch && onPatchRef.current) {
            onPatchRef.current(patch);
        }
    }, []);

    const handleProgress = useCallback(
        (payload) => {
            if (!selectedProjectId || payload?.activation_project_id !== selectedProjectId) {
                return;
            }

            const reason = payload?.reason ?? 'updated';

            setLiveMetrics({
                processing_queue_count: payload.processing_queue_count,
                files_by_state: payload.files_by_state,
                files_total: payload.files_total,
                fiscal_review_status: payload.fiscal_review_status,
            });

            applyLivePatch(payload);

            if (PATCH_ONLY_REASONS.has(reason)) {
                return;
            }

            if (PROPOSALS_RELOAD_REASONS.has(reason)) {
                scheduleReload('proposals', ACTIVATION_PROPOSALS_SYNC_RELOAD_ONLY, PROPOSALS_RELOAD_DEBOUNCE_MS);

                return;
            }

            if (reason === 'import_commit_completed') {
                scheduleReload('legacy', IMPORT_COMPLETE_RELOAD_ONLY, PROPOSALS_RELOAD_DEBOUNCE_MS);

                return;
            }

            if (DIAGNOSIS_RELOAD_REASONS.has(reason)) {
                scheduleReload('legacy', DIAGNOSIS_RELOAD_ONLY, PROPOSALS_RELOAD_DEBOUNCE_MS);

                return;
            }

            if (JOURNEY_RELOAD_REASONS.has(reason)) {
                scheduleReload('legacy', ACTIVATION_PROGRESS_RELOAD_ONLY, PROPOSALS_RELOAD_DEBOUNCE_MS);

                return;
            }

            if (FILE_RELOAD_REASONS.has(reason)) {
                scheduleReload('files', ACTIVATION_FILES_SYNC_RELOAD_ONLY, FILES_RELOAD_DEBOUNCE_MS);

                if (Number(payload.processing_queue_count ?? 1) === 0) {
                    // Fila zerada: a jornada muda (libera o diagnóstico), não só a lista de notas.
                    scheduleReload('legacy', ACTIVATION_PROGRESS_RELOAD_ONLY, FILES_RELOAD_DEBOUNCE_MS);
                }

                return;
            }

            scheduleReload('legacy', ACTIVATION_PROGRESS_RELOAD_ONLY, FILES_RELOAD_DEBOUNCE_MS);
        },
        [applyLivePatch, scheduleReload, selectedProjectId],
    );

    useTenantChannel(
        selectedProjectId ? `activation.${selectedProjectId}` : null,
        '.activation.project.progress',
        handleProgress,
    );

    const mergedInsights = liveMetrics
        ? {
              ...(insights ?? {}),
              processing_queue_count: liveMetrics.processing_queue_count ?? insights?.processing_queue_count,
              files_by_state: liveMetrics.files_by_state ?? insights?.files_by_state,
              files_total: liveMetrics.files_total ?? insights?.files_total,
              fiscal_review_status: liveMetrics.fiscal_review_status ?? insights?.fiscal_review_status,
          }
        : insights;

    const queueCount = mergedInsights?.processing_queue_count ?? 0;

    return {
        mergedInsights,
        queueCount,
        isProcessing: queueCount > 0,
    };
}