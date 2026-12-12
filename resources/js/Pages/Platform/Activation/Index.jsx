import AppShell from '@/Layouts/AppShell';
import CompactFormModal from '@/Components/CompactFormModal';
import Icon from '@/Components/Icon';
import FileDropField from '@/Components/FileDropField';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import ListSummaryChips from '@/Components/ListSummaryChips';
import ListPageHeader from '@/Components/ListPageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import { useConfirm } from '@/Components/ConfirmDialog';
import ActivationListAssistant from '@/Components/Ai/ActivationListAssistant';
import ActivationDiagnosticsTab from '@/Pages/Platform/Activation/Partials/ActivationDiagnosticsTab';
import ActivationFileList from '@/Pages/Platform/Activation/Partials/ActivationFileList';
import ActivationHistoryTab from '@/Pages/Platform/Activation/Partials/ActivationHistoryTab';
import ActivationProjectAside from '@/Pages/Platform/Activation/Partials/ActivationProjectAside';
import ActivationProjectTab from '@/Pages/Platform/Activation/Partials/ActivationProjectTab';
import ActivationProposalsTab from '@/Pages/Platform/Activation/Partials/ActivationProposalsTab';
import ActivationReadinessTab from '@/Pages/Platform/Activation/Partials/ActivationReadinessTab';
import ActivationConfirmationTab from '@/Pages/Platform/Activation/Partials/ActivationConfirmationTab';
import ActivationFileStatusStrip from '@/Pages/Platform/Activation/Partials/ActivationFileStatusStrip';
import ActivationJourneyStepper from '@/Pages/Platform/Activation/Partials/ActivationJourneyStepper';
import ActivationStepFrame from '@/Pages/Platform/Activation/Partials/ActivationStepFrame';
import {
    ActivationDiagnosisSpecialistStrip,
    useActivationSpecialistSelection,
} from '@/Pages/Platform/Activation/Partials/ActivationDiagnosisSpecialists';
import { FISCAL_REVIEW_STATUS_LABELS } from '@/Pages/Platform/Activation/activationDiagnosticLabels';
import { ShowSection } from '@/Components/RecordShow/ShowPrimitives';
import {
    ACTIVATION_FILE_LIST_RELOAD_ONLY,
    ACTIVATION_PROJECT_RELOAD_ONLY,
    IMPLANTER_AGENT_NAME,
} from '@/Pages/Platform/Activation/activationConstants';
import { useActivationProposalMutations } from '@/Pages/Platform/Activation/useActivationProposalMutations';
import { uploadActivationXmlBatches } from '@/Pages/Platform/Activation/uploadActivationXmlBatches';
import { ICONS } from '@/config/icons';
import { filterActivationXmlUploadFiles } from '@/utils/files';
import { postJsonToUrl } from '@/utils/postFormDataToUrl';
import { presignUpload } from '@/utils/presignedUpload';
import { inertiaWorkspaceVisit } from '@/utils/workspacePartialVisit';
import { compactListQuery, stripWorkspaceAddressQuery } from '@/utils/workspaceTabUrl';
import { captureWorkspaceScroll, restoreWorkspaceScroll, useActivationProjectRealtime } from '@/hooks/useActivationProjectRealtime';
import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const FISCAL_REVIEW_STATUS_TONES = {
    pending: 'gray',
    scheduled: 'indigo',
    running: 'amber',
    awaiting_cadastros: 'amber',
    completed: 'green',
    failed: 'red',
    waived: 'gray',
};

export default function ActivationIndex({
    projects,
    selectedProject,
    files,
    fileFilters = null,
    proposals,
    proposalsPendingByKind = {},
    proposalFilters = null,
    proposalHistory,
    proposalHistoryFilters = null,
    readiness,
    insights,
    advisor,
    fiscalAnalysisReport,
    fiscalPendingByKind,
    fiscalGate = null,
    journey = null,
    deferErpCommit = true,
    entityDiscovery = null,
    diagnosticDashboard = null,
    diagnosticFilters = null,
    diagnosticSlice = null,
    longRunningTask = null,
    permissions,
}) {
    const confirm = useConfirm();
    const listQueryRef = useRef({});
    listQueryRef.current = compactListQuery({
        project: selectedProject?.id,
        files_page: fileFilters?.page,
        files_per_page: fileFilters?.per_page,
        files_state: fileFilters?.state,
        diagnostic_slice: diagnosticFilters?.slice,
        diagnostic_page: diagnosticFilters?.page,
        diagnostic_per_page: diagnosticFilters?.per_page,
        diagnostic_search: diagnosticFilters?.search,
    });
    const proposalRealtimePatchRef = useRef(null);
    const { mergedInsights, isProcessing } = useActivationProjectRealtime(
        selectedProject?.id ?? null,
        insights,
        listQueryRef,
        {
            onPatch: (patch) => proposalRealtimePatchRef.current?.(patch),
        },
    );
    const [activeTab, setActiveTab] = useState('files');
    const [journeyTabTouched, setJourneyTabTouched] = useState(false);
    const [showCreate, setShowCreate] = useState(false);
    const [showProjectSummary, setShowProjectSummary] = useState(false);
    const projectForm = useForm({
        name: '',
        objective: '',
        segment: '',
        responsible_name: '',
        period_start: '',
        period_end: '',
    });

    const [xmlFiles, setXmlFiles] = useState([]);
    const [uploadProgress, setUploadProgress] = useState(null);
    const [uploadError, setUploadError] = useState(null);
    const [uploadSkipped, setUploadSkipped] = useState(null);
    const uploadAbortRef = useRef(false);

    useEffect(() => {
        stripWorkspaceAddressQuery();

        return router.on('finish', () => {
            if (window.location.pathname.includes('/platform/activation')) {
                stripWorkspaceAddressQuery();
            }
        });
    }, []);

    const syncedJourneyStepRef = useRef(null);

    useEffect(() => {
        syncedJourneyStepRef.current = null;
    }, [selectedProject?.id]);

    useEffect(() => {
        if (!selectedProject?.id || journeyTabTouched || !journey?.current_step) {
            return;
        }

        if (syncedJourneyStepRef.current === journey.current_step) {
            return;
        }

        syncedJourneyStepRef.current = journey.current_step;

        const current = journey.steps?.find((step) => step.id === journey.current_step);
        if (current?.tab) {
            setActiveTab(current.tab);
        }
    }, [journey?.current_step, journey?.steps, journeyTabTouched, selectedProject?.id]);

    const openProject = (id) => {
        inertiaWorkspaceVisit({ project: id }, ACTIVATION_PROJECT_RELOAD_ONLY, {
            onFinish: () => stripWorkspaceAddressQuery(),
        });
    };

    const visitFileList = useCallback(
        (overrides = {}) => {
            if (!selectedProject?.id) {
                return;
            }

            const scrollTop = captureWorkspaceScroll();

            inertiaWorkspaceVisit(
                compactListQuery({
                    project: selectedProject.id,
                    files_page: overrides.page ?? fileFilters?.page ?? 1,
                    files_per_page: overrides.per_page ?? fileFilters?.per_page ?? undefined,
                    files_state: overrides.state ?? fileFilters?.state ?? undefined,
                }),
                ACTIVATION_FILE_LIST_RELOAD_ONLY,
                {
                    onFinish: () => {
                        stripWorkspaceAddressQuery();
                        restoreWorkspaceScroll(scrollTop);
                    },
                },
            );
        },
        [fileFilters?.page, fileFilters?.per_page, fileFilters?.state, selectedProject?.id],
    );

    const changeFileState = useCallback(
        (state) => {
            visitFileList({ state, page: 1 });
        },
        [visitFileList],
    );

    const visitDiagnosticSlice = useCallback(
        (overrides = {}) => {
            if (!selectedProject?.id) {
                return;
            }

            inertiaWorkspaceVisit(
                compactListQuery({
                    project: selectedProject.id,
                    files_page: fileFilters?.page ?? undefined,
                    files_per_page: fileFilters?.per_page ?? undefined,
                    files_state: fileFilters?.state ?? undefined,
                    diagnostic_slice: overrides.slice ?? diagnosticFilters?.slice ?? undefined,
                    diagnostic_page: overrides.page ?? diagnosticFilters?.page ?? undefined,
                    diagnostic_per_page: overrides.per_page ?? diagnosticFilters?.per_page ?? undefined,
                    diagnostic_search: overrides.search ?? diagnosticFilters?.search ?? undefined,
                }),
                ACTIVATION_PROJECT_RELOAD_ONLY,
                { onFinish: () => stripWorkspaceAddressQuery() },
            );
        },
        [
            diagnosticFilters?.page,
            diagnosticFilters?.per_page,
            diagnosticFilters?.search,
            diagnosticFilters?.slice,
            fileFilters?.page,
            fileFilters?.per_page,
            fileFilters?.state,
            selectedProject?.id,
        ],
    );

    const showOnlyFileErrors = useCallback(() => {
        setActiveTab('files');
        visitFileList({ state: 'error', page: 1 });
    }, [visitFileList]);

    const goToFilesPage = useCallback(
        (page) => {
            visitFileList({ page });
        },
        [visitFileList],
    );

    const setFilesPerPage = useCallback(
        (perPage) => {
            visitFileList({ per_page: Number(perPage), page: 1 });
        },
        [visitFileList],
    );

    const visitProposalList = useCallback(
        (overrides = {}) => {
            if (!selectedProject?.id) {
                return;
            }

            inertiaWorkspaceVisit(
                compactListQuery({
                    project: selectedProject.id,
                    files_page: fileFilters?.page ?? undefined,
                    files_per_page: fileFilters?.per_page ?? undefined,
                    files_state: fileFilters?.state ?? undefined,
                    proposals_kind: overrides.kind ?? proposalFilters?.kind ?? undefined,
                    proposals_page: overrides.page ?? proposalFilters?.page ?? undefined,
                    proposals_per_page: overrides.per_page ?? proposalFilters?.per_page ?? undefined,
                }),
                ACTIVATION_PROJECT_RELOAD_ONLY,
                { onFinish: () => stripWorkspaceAddressQuery() },
            );
        },
        [
            fileFilters?.page,
            fileFilters?.per_page,
            fileFilters?.state,
            proposalFilters?.kind,
            proposalFilters?.page,
            proposalFilters?.per_page,
            selectedProject?.id,
        ],
    );

    const goToProposalsPage = useCallback(
        (page) => {
            visitProposalList({ page });
        },
        [visitProposalList],
    );

    const setProposalsPerPage = useCallback(
        (perPage) => {
            visitProposalList({ per_page: Number(perPage), page: 1 });
        },
        [visitProposalList],
    );

    const changeProposalKind = useCallback(
        (kind) => {
            visitProposalList({ kind, page: 1 });
        },
        [visitProposalList],
    );

    const visitProposalHistory = useCallback(
        (overrides = {}) => {
            if (!selectedProject?.id) {
                return;
            }

            inertiaWorkspaceVisit(
                compactListQuery({
                    project: selectedProject.id,
                    proposals_history_page: overrides.page ?? proposalHistoryFilters?.page ?? undefined,
                    proposals_history_per_page:
                        overrides.per_page ?? proposalHistoryFilters?.per_page ?? undefined,
                }),
                ACTIVATION_PROJECT_RELOAD_ONLY,
                { onFinish: () => stripWorkspaceAddressQuery() },
            );
        },
        [proposalHistoryFilters?.page, proposalHistoryFilters?.per_page, selectedProject?.id],
    );

    const goToHistoryPage = useCallback(
        (page) => {
            visitProposalHistory({ page });
        },
        [visitProposalHistory],
    );

    const setHistoryPerPage = useCallback(
        (perPage) => {
            visitProposalHistory({ per_page: Number(perPage), page: 1 });
        },
        [visitProposalHistory],
    );

    const uploadPercent = uploadProgress
        ? Math.min(100, Math.round((uploadProgress.done / Math.max(1, uploadProgress.total)) * 100))
        : 0;

    const fileCount =
        selectedProject?.files_count ?? mergedInsights?.files_total ?? files?.total ?? files?.data?.length ?? 0;

    const submitProject = (event) => {
        event.preventDefault();
        projectForm.post(route('platform.activation.projects.store'), {
            onSuccess: () => {
                setShowCreate(false);
                projectForm.reset();
            },
        });
    };

    const reloadAfterUpload = (reloadOnly) =>
        new Promise((resolve) => {
            router.reload({
                only: reloadOnly,
                preserveScroll: true,
                preserveState: true,
                onFinish: () => resolve(),
            });
        });

    const submitUpload = async (event) => {
        event.preventDefault();
        if (readOnly || !selectedProject?.id || uploadProgress) {
            return;
        }

        const snapshot = [...xmlFiles];
        if (snapshot.length === 0) {
            return;
        }

        const uploadUrl = route('platform.activation.files.store', selectedProject.id);
        const reloadOnly = [...ACTIVATION_PROJECT_RELOAD_ONLY, 'projects', 'flash'];
        const isZip =
            snapshot.length === 1 && (snapshot[0].name ?? '').toLowerCase().endsWith('.zip');

        uploadAbortRef.current = false;
        setUploadError(null);
        setUploadProgress({ done: 0, total: isZip ? 1 : snapshot.length });

        try {
            if (isZip) {
                const uploaded = await presignUpload(snapshot[0]);

                await postJsonToUrl(uploadUrl, {
                    temporary_uploads: [{ key: uploaded.key, name: uploaded.name }],
                    upload_files_total: snapshot.length,
                });
                setUploadProgress({ done: 1, total: 1 });
            } else {
                await uploadActivationXmlBatches({
                    uploadUrl,
                    files: snapshot,
                    onProgress: (progress) => {
                        if (!uploadAbortRef.current) {
                            setUploadProgress(progress);
                        }
                    },
                });
            }

            setXmlFiles([]);
            await reloadAfterUpload(reloadOnly);
        } catch (error) {
            setUploadError(
                error?.message ??
                    'O envio foi interrompido. As notas já importadas permanecem no projeto — você pode enviar o restante.',
            );
            await reloadAfterUpload(reloadOnly);
        } finally {
            setUploadProgress(null);
        }
    };

    const proposalWorkspace = useActivationProposalMutations({
        selectedProject,
        proposals,
        proposalsPendingByKind,
        proposalFilters,
        journey,
        fiscalGate,
        longRunningTask,
        readOnly: Boolean(journey?.read_only),
    });

    useEffect(() => {
        proposalRealtimePatchRef.current = proposalWorkspace.patchFromRealtime;
    }, [proposalWorkspace.patchFromRealtime]);

    const journeySource = proposalWorkspace.journey ?? journey;
    const displaySelectedProject = proposalWorkspace.selectedProjectView ?? selectedProject;
    const isImportedProject = Boolean(displaySelectedProject?.is_imported || displaySelectedProject?.import_committed_at);
    const readOnly = Boolean(journeySource?.read_only);

    useEffect(() => {
        if (!isImportedProject || journeySource?.current_step !== 'resultado') {
            return;
        }

        if (activeTab === 'confirmation') {
            setJourneyTabTouched(true);
            setActiveTab('readiness');
        }
    }, [activeTab, isImportedProject, journeySource?.current_step]);

    const tabToJourneyStep = useMemo(
        () => ({
            files: 'collect',
            diagnostics: 'diagnostico',
            proposals: 'propostas',
            confirmation: 'confirmacao',
            history: 'historico',
            readiness: 'resultado',
        }),
        [],
    );

    const tabForJourneyStep = useMemo(
        () => ({
            collect: 'files',
            diagnostico: 'diagnostics',
            propostas: 'proposals',
            confirmacao: 'confirmation',
            historico: 'history',
            resultado: 'readiness',
        }),
        [],
    );

    const currentStepIndex = useMemo(() => {
        const steps = journeySource?.steps ?? [];

        return Math.max(0, steps.findIndex((step) => step.status === 'current'));
    }, [journeySource?.steps]);

    const activeJourneyStepId = tabToJourneyStep[activeTab] ?? journeySource?.current_step ?? 'collect';

    const stepIndex = useCallback(
        (stepId) => journeySource?.steps?.findIndex((step) => step.id === stepId) ?? -1,
        [journeySource?.steps],
    );

    const canVisitJourneyStep = useCallback(
        (stepId) => {
            if (!stepId || readOnly) {
                return true;
            }

            const idx = stepIndex(stepId);

            return idx >= 0 && idx <= currentStepIndex;
        },
        [currentStepIndex, readOnly, stepIndex],
    );

    const guardedGoToTab = useCallback(
        (tab) => {
            const stepId = tabToJourneyStep[tab];

            if (stepId && !canVisitJourneyStep(stepId)) {
                return;
            }

            setJourneyTabTouched(true);
            setActiveTab(tab);
        },
        [canVisitJourneyStep, tabToJourneyStep],
    );

    const stepNav = useCallback(
        (direction) => {
            const steps = journeySource?.steps ?? [];
            const activeIndex = steps.findIndex((step) => step.id === activeJourneyStepId);
            const index = activeIndex >= 0 ? activeIndex : currentStepIndex;
            const targetIndex = direction === 'prev' ? index - 1 : index + 1;
            const target = steps[targetIndex];

            if (!target?.id) {
                return;
            }

            if (!readOnly) {
                if (uploadProgress) {
                    return;
                }

                const advancing = direction === 'next' && targetIndex === currentStepIndex + 1;

                if (advancing && !journeySource?.nav?.can_go_next) {
                    return;
                }

                if (!advancing && stepIndex(target.id) > currentStepIndex) {
                    return;
                }
            }

            const tab = tabForJourneyStep[target.id];
            if (!tab) {
                return;
            }

            const reviewStatus = fiscalGate?.review_status;
            const shouldStartDiagnosis =
                direction === 'next' &&
                journeySource?.current_step === 'collect' &&
                target.id === 'diagnostico' &&
                selectedProject?.id &&
                (reviewStatus === 'pending' || !reviewStatus);

            if (shouldStartDiagnosis) {
                router.post(route('platform.activation.projects.fiscal-analysis', selectedProject.id), {}, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => {
                        setJourneyTabTouched(true);
                        setActiveTab(tab);
                    },
                });

                return;
            }

            guardedGoToTab(tab);
        },
        [
            activeJourneyStepId,
            currentStepIndex,
            guardedGoToTab,
            fiscalGate?.review_status,
            journeySource?.current_step,
            journeySource?.nav?.can_go_next,
            journeySource?.steps,
            readOnly,
            selectedProject?.id,
            stepIndex,
            tabForJourneyStep,
            uploadProgress,
        ],
    );

    const canGoPrev = useMemo(() => {
        const steps = journeySource?.steps ?? [];
        const index = steps.findIndex((step) => step.id === activeJourneyStepId);

        return index > 0;
    }, [activeJourneyStepId, journeySource?.steps]);

    const canGoNext = useMemo(() => {
        const steps = journeySource?.steps ?? [];
        const index = steps.findIndex((step) => step.id === activeJourneyStepId);

        if (uploadProgress) {
            return false;
        }

        if (index < 0 || index >= steps.length - 1) {
            return false;
        }

        const nextIndex = index + 1;

        if (!readOnly) {
            if (nextIndex > currentStepIndex + 1) {
                return false;
            }

            if (nextIndex === currentStepIndex + 1) {
                return Boolean(journeySource?.nav?.can_go_next);
            }
        }

        return nextIndex <= currentStepIndex || readOnly;
    }, [activeJourneyStepId, currentStepIndex, journeySource?.nav?.can_go_next, journeySource?.steps, readOnly, uploadProgress]);

    useEffect(() => {
        if (readOnly || !journeySource?.steps?.length) {
            return;
        }

        const stepId = tabToJourneyStep[activeTab];
        if (!stepId || canVisitJourneyStep(stepId)) {
            return;
        }

        const fallbackTab = tabForJourneyStep[journeySource.current_step];
        if (fallbackTab) {
            setActiveTab(fallbackTab);
        }
    }, [activeTab, canVisitJourneyStep, journeySource?.current_step, journeySource?.steps?.length, readOnly, tabForJourneyStep, tabToJourneyStep]);

    const journeyForBanner = useMemo(
        () =>
            journeySource
                ? {
                      ...journeySource,
                      nav: {
                          ...journeySource.nav,
                          can_go_prev: canGoPrev,
                          can_go_next: canGoNext,
                      },
                  }
                : null,
        [canGoNext, canGoPrev, journeySource],
    );

    const fileListPayload = useCallback(
        () => ({
            files_state: fileFilters?.state && fileFilters.state !== 'all' ? fileFilters.state : undefined,
            files_page: fileFilters?.page > 1 ? fileFilters.page : undefined,
            files_per_page: fileFilters?.per_page,
        }),
        [fileFilters?.page, fileFilters?.per_page, fileFilters?.state],
    );

    const postKeepingFileList = useCallback(
        (url, data = {}) => {
            const scrollTop = captureWorkspaceScroll();

            router.post(url, { ...fileListPayload(), ...data }, {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    stripWorkspaceAddressQuery();
                    restoreWorkspaceScroll(scrollTop);
                },
            });
        },
        [fileListPayload],
    );

    const dismissFile = async (fileId) => {
        if (readOnly) {
            return;
        }

        const ok = await confirm({
            title: 'Ignorar arquivo com erro',
            message: 'Este XML não entrará na matriz tributária nem bloqueará a jornada. Continuar?',
            confirmLabel: 'Ignorar',
        });

        if (ok) {
            postKeepingFileList(route('platform.activation.files.dismiss', fileId));
        }
    };

    const reprocessFile = (fileId) => {
        if (readOnly) {
            return;
        }

        postKeepingFileList(route('platform.activation.files.reprocess', fileId));
    };

    const failedFilesCount = mergedInsights?.files_by_state?.error ?? 0;
    const filesByState = mergedInsights?.files_by_state ?? {};
    const effectiveFileState = fileFilters?.state ?? 'all';

    const fileStateChips = useMemo(() => {
        const processing =
            (filesByState.received ?? 0) +
            (filesByState.interpreted ?? 0) +
            (filesByState.validated ?? 0);
        const success = (filesByState.staged ?? 0) + (filesByState.effected ?? 0);
        const specs = [
            { key: 'all', label: 'Todos', value: selectedProject?.files_count ?? 0, tone: 'gray' },
            { key: 'processing', label: 'Em processamento', value: processing, tone: 'blue' },
            { key: 'success', label: 'Sucesso', value: success, tone: 'green' },
            { key: 'error', label: 'Erro', value: filesByState.error ?? 0, tone: 'red' },
            { key: 'skipped', label: 'Ignorados', value: filesByState.skipped ?? 0, tone: 'slate' },
        ];

        return specs.map((spec) => ({
            ...spec,
            active: effectiveFileState === spec.key,
            tone: effectiveFileState === spec.key ? 'indigo' : spec.tone,
            onClick: () => changeFileState(spec.key),
        }));
    }, [changeFileState, effectiveFileState, filesByState, selectedProject?.files_count]);

    const reprocessAllFailed = async () => {
        if (readOnly || !selectedProject?.id || failedFilesCount === 0 || !permissions.upload) {
            return;
        }

        const ok = await confirm({
            title: 'Reprocessar notas com falha',
            message: `Enviar ${failedFilesCount} nota(s) em erro para processamento novamente?`,
            confirmLabel: 'Reprocessar todas',
        });

        if (!ok) {
            return;
        }

        postKeepingFileList(route('platform.activation.files.reprocess-errors', selectedProject.id));
    };

    const dismissAllFileErrors = async () => {
        if (readOnly || !selectedProject?.id || failedFilesCount === 0 || !permissions.upload) {
            return;
        }

        const ok = await confirm({
            title: 'Ignorar todos os erros',
            message: `Marcar ${failedFilesCount} nota(s) em erro como ignoradas? Elas não bloquearão a jornada.`,
            confirmLabel: 'Ignorar todos',
            tone: 'danger',
        });

        if (!ok) {
            return;
        }

        postKeepingFileList(route('platform.activation.files.dismiss-errors', selectedProject.id));
    };

    const confirmRental = () => {
        if (!selectedProject?.id) {
            return;
        }

        router.post(route('platform.activation.projects.rental-confirm', selectedProject.id));
    };

    const waiveFiscalReview = async () => {
        if (readOnly || !selectedProject?.id || !permissions.manage) {
            return;
        }

        const ok = await confirm({
            title: 'Dispensar revisão fiscal',
            message:
                'Libera a aprovação de cadastros e documentos sem aguardar análise fiscal. Use apenas se os tributos já estiverem conferidos.',
            confirmLabel: 'Dispensar',
            tone: 'danger',
        });

        if (!ok) {
            return;
        }

        router.post(route('platform.activation.projects.fiscal-review.waive', selectedProject.id));
    };

    const deleteProject = async () => {
        if (!selectedProject?.id || !selectedProject?.can_delete) {
            return;
        }

        const warning =
            selectedProject.delete_block_reason != null
                ? `\n\n${selectedProject.delete_block_reason}`
                : '';

        const ok = await confirm({
            title: 'Excluir projeto de implantação',
            message: `Excluir permanentemente "${selectedProject.name}"? Propostas pendentes ou rejeitadas e arquivos do ${IMPLANTER_AGENT_NAME} serão removidos.${warning}`,
            confirmLabel: 'Excluir',
            tone: 'danger',
        });

        if (!ok) {
            return;
        }

        router.delete(route('platform.activation.projects.destroy', selectedProject.id));
    };

    const pendingProposalsCount = proposalWorkspace.pendingProposalsCount;
    const displayLongRunningTask = proposalWorkspace.longRunningTask ?? longRunningTask;

    const openProposalKind = useCallback(
        (kind) => {
            if (kind && kind !== 'auxiliares') {
                changeProposalKind(kind);
            }
            guardedGoToTab('proposals');
        },
        [changeProposalKind, guardedGoToTab],
    );

    const activeJourneyStep = useMemo(() => {
        const stepId = tabToJourneyStep[activeTab];

        return journeyForBanner?.steps?.find((step) => step.id === stepId);
    }, [activeTab, journeyForBanner?.steps, tabToJourneyStep]);

    const specialistSelection = useActivationSpecialistSelection(fiscalAnalysisReport?.specialist_reviews);
    const specialistReviews = fiscalAnalysisReport?.specialist_reviews;
    const hasSpecialistPanel = (specialistReviews?.specialists?.length ?? 0) > 0;
    const reviewStatus = fiscalGate?.review_status;
    const isAnalyzing = fiscalAnalysisReport?.status === 'running' || reviewStatus === 'running';

    const [tabStatusSlot, setTabStatusSlot] = useState(null);
    const [tabFooterSlot, setTabFooterSlot] = useState(null);

    const reprocessDiagnosis = useCallback(() => {
        if (!selectedProject?.id || readOnly) {
            return;
        }

        router.post(route('platform.activation.projects.fiscal-analysis', selectedProject.id), {}, { preserveScroll: true });
    }, [readOnly, selectedProject?.id]);

    const commitImport = useCallback(() => {
        if (readOnly || !selectedProject?.id || !permissions?.approve) {
            return;
        }

        router.post(route('platform.activation.projects.import-commit', selectedProject.id), {}, { preserveScroll: true });
    }, [permissions?.approve, readOnly, selectedProject?.id]);

    const dismissImportTask = useCallback(() => {
        if (readOnly || !selectedProject?.id || !permissions?.approve) {
            return;
        }

        router.post(route('platform.activation.projects.dismiss-long-running-task', selectedProject.id), {}, {
            preserveScroll: true,
        });
    }, [permissions?.approve, readOnly, selectedProject?.id]);

    const stepPhrase = useMemo(() => {
        if (activeTab === 'diagnostics') {
            if (hasSpecialistPanel && specialistReviews?.headline) {
                return specialistReviews.headline;
            }

            if (['pending', 'scheduled', 'running'].includes(reviewStatus ?? '')) {
                return reviewStatus === 'failed'
                    ? 'O diagnóstico fiscal falhou. Reprocesse para tentar de novo.'
                    : 'Diagnóstico em andamento — os especialistas atualizam quando a análise terminar.';
            }

            return activeJourneyStep?.description ?? '';
        }

        if (activeTab === 'readiness' && readiness) {
            const pending = (readiness.items ?? []).filter((item) => {
                if ((item.key === 'rental' || item.key === 'stock') && !item.required) {
                    return false;
                }

                return !item.done;
            });

            if (readiness.ready) {
                return 'A implantação histórica está liberada. Confira o checklist abaixo.';
            }

            if (pending.length > 0) {
                return `Faltam ${pending.length} item(ns) para concluir a prontidão.`;
            }

            return 'Revise o checklist de prontidão.';
        }

        return activeJourneyStep?.description ?? '';
    }, [
        activeJourneyStep?.description,
        activeTab,
        hasSpecialistPanel,
        readiness,
        reviewStatus,
        specialistReviews?.headline,
    ]);

    const stepStatus = useMemo(() => {
        if (activeTab === 'files') {
            return (
                <ActivationFileStatusStrip
                    filesByState={filesByState}
                    totalCount={selectedProject?.files_count ?? 0}
                    processingQueue={mergedInsights?.processing_queue_count ?? 0}
                />
            );
        }

        if (activeTab === 'diagnostics') {
            const bits = [];

            if (fiscalGate?.block_reason && !fiscalGate?.can_approve_import_wave) {
                bits.push(
                    <p key="gate" className="text-xs text-amber-800 dark:text-amber-200">
                        {fiscalGate.block_reason}
                    </p>,
                );
            }

            if (hasSpecialistPanel) {
                bits.push(
                    <ActivationDiagnosisSpecialistStrip
                        key="strip"
                        specialists={specialistSelection.specialists}
                        selectedKey={specialistSelection.selectedKey}
                        onSelect={specialistSelection.setSelectedKey}
                    />,
                );
            } else if (reviewStatus) {
                bits.push(
                    <div key="meta" className="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                        <StatusBadge
                            value={reviewStatus}
                            labels={FISCAL_REVIEW_STATUS_LABELS}
                            tones={FISCAL_REVIEW_STATUS_TONES}
                        />
                    </div>,
                );
            }

            return bits.length > 0 ? <div className="space-y-2">{bits}</div> : null;
        }

        return tabStatusSlot;
    }, [
        activeTab,
        filesByState,
        fiscalGate?.block_reason,
        fiscalGate?.can_approve_import_wave,
        hasSpecialistPanel,
        mergedInsights?.processing_queue_count,
        reviewStatus,
        selectedProject?.files_count,
        specialistSelection.selectedKey,
        specialistSelection.setSelectedKey,
        specialistSelection.specialists,
        tabStatusSlot,
    ]);

    const journeyNextBlockers = useMemo(() => {
        if (readOnly || activeJourneyStepId !== journeySource?.current_step) {
            return [];
        }

        return journeyForBanner?.nav?.next_blockers ?? [];
    }, [activeJourneyStepId, journeyForBanner?.nav?.next_blockers, journeySource?.current_step, readOnly]);

    const taskRunning = useMemo(() => {
        const task = displayLongRunningTask;

        if (!task || task.status !== 'running') {
            return false;
        }

        if (task.type === 'import_commit' || task.type === 'bulk_approve_proposals') {
            return true;
        }

        return !task.type && task.label === 'Confirmando importação';
    }, [displayLongRunningTask]);
    const importCommitFailed =
        displayLongRunningTask?.type === 'import_commit' && displayLongRunningTask?.status === 'failed';

    const stepFooterActions = useMemo(() => {
        if (tabFooterSlot) {
            return tabFooterSlot;
        }

        if (activeTab === 'files' && failedFilesCount > 0 && permissions.upload && !readOnly) {
            return (
                <SecondaryButton type="button" icon={ICONS.filter} className="!text-xs" onClick={showOnlyFileErrors}>
                    Ver só erros
                </SecondaryButton>
            );
        }

        if (activeTab === 'diagnostics' && !readOnly && selectedProject?.id) {
            return (
                <SecondaryButton
                    type="button"
                    icon={ICONS.search}
                    className="!text-xs"
                    onClick={reprocessDiagnosis}
                    disabled={isAnalyzing}
                >
                    {isAnalyzing ? 'Analisando…' : 'Reprocessar'}
                </SecondaryButton>
            );
        }

        if (activeTab === 'confirmation' && permissions?.approve && !readOnly) {
            return (
                <>
                    <PrimaryButton type="button" icon={ICONS.check} onClick={commitImport} disabled={taskRunning}>
                        {importCommitFailed ? 'Tentar confirmar' : 'Confirmar importação'}
                    </PrimaryButton>
                    <SecondaryButton type="button" icon={ICONS.list} onClick={() => guardedGoToTab('proposals')}>
                        Voltar às propostas
                    </SecondaryButton>
                </>
            );
        }

        if (
            activeTab === 'readiness' &&
            permissions?.manage &&
            readiness?.items?.some((item) => item.key === 'rental' && item.required)
        ) {
            return (
                <PrimaryButton type="button" icon={ICONS.apply} onClick={confirmRental}>
                    Confirmar locação manual
                </PrimaryButton>
            );
        }

        return null;
    }, [
        activeTab,
        commitImport,
        confirmRental,
        importCommitFailed,
        failedFilesCount,
        guardedGoToTab,
        isAnalyzing,
        permissions?.approve,
        permissions?.manage,
        permissions.upload,
        readOnly,
        readiness?.items,
        reprocessDiagnosis,
        selectedProject?.id,
        showOnlyFileErrors,
        tabFooterSlot,
        taskRunning,
    ]);

    const headerLeading = (
        <div className="flex min-w-0 items-center gap-3">
            <span className="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 via-violet-500 to-fuchsia-500 text-white shadow-md shadow-indigo-500/30">
                <Icon name="robot" />
                {(isProcessing || taskRunning || isAnalyzing) && (
                    <span className="absolute -right-0.5 -top-0.5 flex h-3 w-3">
                        <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" />
                        <span className="relative inline-flex h-3 w-3 rounded-full border-2 border-white bg-emerald-500 dark:border-gray-900" />
                    </span>
                )}
            </span>
            <div className="min-w-0">
                <div className="flex items-center gap-2">
                    <h1 className="truncate text-lg font-semibold tracking-tight text-gray-900 dark:text-gray-100">
                        {IMPLANTER_AGENT_NAME}
                    </h1>
                    <span className="hidden shrink-0 rounded-md bg-gradient-to-r from-indigo-500 to-violet-500 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white sm:inline">
                        IA
                    </span>
                </div>
                <p className="mt-0.5 flex min-w-0 items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400">
                    {selectedProject ? (
                        <>
                            <Icon name="folder-open" className="shrink-0 text-xs text-gray-400" />
                            <span className="truncate font-medium text-gray-700 dark:text-gray-200">{selectedProject.name}</span>
                            {selectedProject.status_label && !isImportedProject && (
                                <span className="hidden shrink-0 text-gray-400 sm:inline">· {selectedProject.status_label}</span>
                            )}
                        </>
                    ) : (
                        <span className="truncate">Implantação histórica a partir de XML de NF-e e NFC-e</span>
                    )}
                </p>
            </div>
        </div>
    );

    return (
        <AppShell fillMain header={<ListPageHeader showSearch={false} leading={headerLeading} />}>
            <Head title={IMPLANTER_AGENT_NAME} />

            <div className="grid min-h-0 min-w-0 flex-1 gap-4 lg:grid-cols-[minmax(240px,300px)_1fr]">
                <ActivationProjectAside
                    projects={projects}
                    selectedId={selectedProject?.id}
                    onSelect={openProject}
                    onCreate={() => setShowCreate(true)}
                    canManage={permissions.manage}
                />

                <section className="flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-gray-200/70 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
                    {!selectedProject ? (
                        <ActivationWelcome
                            canManage={permissions.manage}
                            hasProjects={(projects?.length ?? 0) > 0}
                            onCreate={() => setShowCreate(true)}
                        />
                    ) : (
                        <div className="flex min-h-0 flex-1 flex-col overflow-hidden px-4 pt-4">
                            <ActivationJourneyStepper
                                journey={journeyForBanner}
                                longRunningTask={displayLongRunningTask}
                                activeTab={activeTab}
                                readOnly={readOnly}
                                isImported={isImportedProject}
                                pendingProposalsCount={pendingProposalsCount}
                                canVisitStep={canVisitJourneyStep}
                                onGoToTab={guardedGoToTab}
                                onOpenProjectSummary={() => setShowProjectSummary(true)}
                            />

                            <ActivationStepFrame
                                phrase={stepPhrase}
                                readOnly={readOnly}
                                canGoPrev={canGoPrev}
                                canGoNext={canGoNext}
                                nextBlockers={journeyNextBlockers}
                                onStepNav={stepNav}
                                footerActions={stepFooterActions}
                                status={stepStatus}
                            >
                            {activeTab === 'files' && (
                                <div className="space-y-4">
                                    {permissions.upload && !readOnly && (
                                        <div
                                            data-tour="activation-upload"
                                            className="overflow-hidden rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50/70 via-white to-violet-50/40 p-4 dark:border-indigo-900/40 dark:from-indigo-950/30 dark:via-gray-900 dark:to-violet-950/20"
                                        >
                                            <div className="mb-3 flex items-start gap-3">
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm shadow-indigo-500/30">
                                                    <Icon name="cloud-arrow-up" className="text-sm" />
                                                </span>
                                                <div className="min-w-0">
                                                    <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Enviar XML</h3>
                                                    <p className="text-xs text-gray-500 dark:text-gray-400">
                                                        NF-e e NFC-e, avulsos ou em .zip. O {IMPLANTER_AGENT_NAME} lê, classifica e prepara os cadastros.
                                                    </p>
                                                </div>
                                            </div>
                                            <form onSubmit={submitUpload} className="space-y-3">
                                                <FileDropField
                                                    accept={{
                                                        'application/xml': ['.xml'],
                                                        'application/zip': ['.zip'],
                                                    }}
                                                    multiple
                                                    file={xmlFiles}
                                                    onChange={(picked) => {
                                                        const raw = Array.isArray(picked) ? picked : [picked];
                                                        const filtered = filterActivationXmlUploadFiles(raw);
                                                        setUploadSkipped(
                                                            filtered.length < raw.length
                                                                ? `${raw.length - filtered.length} arquivo(s) não são XML e foram ignorados.`
                                                                : null,
                                                        );
                                                        setXmlFiles(filtered);
                                                    }}
                                                    hint="Arraste os XML das notas ou um arquivo .zip com várias notas."
                                                    caption={null}
                                                    disabled={Boolean(uploadProgress)}
                                                />
                                                {uploadProgress && (
                                                    <div className="rounded-xl border border-indigo-200 bg-white/80 px-3 py-2.5 dark:border-indigo-900 dark:bg-gray-900/60">
                                                        <div className="mb-1.5 flex items-center justify-between gap-3 text-xs text-indigo-800 dark:text-indigo-200">
                                                            <span className="flex items-center gap-2 font-medium">
                                                                <Icon name="spinner" className="animate-spin" />
                                                                Enviando {uploadProgress.done.toLocaleString('pt-BR')} de{' '}
                                                                {uploadProgress.total.toLocaleString('pt-BR')}{' '}
                                                                {uploadProgress.total === 1 ? 'nota' : 'notas'}…
                                                            </span>
                                                            <span className="font-semibold tabular-nums">{uploadPercent}%</span>
                                                        </div>
                                                        <div className="h-1.5 overflow-hidden rounded-full bg-indigo-100 dark:bg-indigo-900/40">
                                                            <div
                                                                className="h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500 transition-all duration-300"
                                                                style={{ width: `${uploadPercent}%` }}
                                                            />
                                                        </div>
                                                    </div>
                                                )}
                                                {uploadSkipped && (
                                                    <p className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/80 px-3 py-2 text-sm text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200">
                                                        <Icon name="circle-info" className="mt-0.5 text-xs" />
                                                        {uploadSkipped}
                                                    </p>
                                                )}
                                                {uploadError && (
                                                    <p className="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50/80 px-3 py-2 text-sm text-rose-700 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-300">
                                                        <Icon name="triangle-exclamation" className="mt-0.5 text-xs" />
                                                        {uploadError}
                                                    </p>
                                                )}
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="text-xs text-gray-500 dark:text-gray-400">
                                                        {xmlFiles.length > 0
                                                            ? `${xmlFiles.length.toLocaleString('pt-BR')} arquivo(s) prontos para envio.`
                                                            : 'Nenhum arquivo selecionado.'}
                                                    </p>
                                                    <PrimaryButton
                                                        type="submit"
                                                        icon={ICONS.import}
                                                        disabled={
                                                            Boolean(uploadProgress) ||
                                                            xmlFiles.length === 0
                                                        }
                                                    >
                                                        Enviar e processar
                                                    </PrimaryButton>
                                                </div>
                                            </form>
                                        </div>
                                    )}
                                    <ShowSection title="Notas do projeto" icon="file-lines">
                                        <ListSummaryChips items={fileStateChips} className="mb-3" />
                                        {permissions.upload && !readOnly && failedFilesCount > 0 && (
                                            <div className="mb-3 flex flex-wrap items-center justify-end gap-2">
                                                {effectiveFileState === 'error' && (
                                                    <SecondaryButton
                                                        type="button"
                                                        icon={ICONS.cancel}
                                                        onClick={dismissAllFileErrors}
                                                    >
                                                        Ignorar todos os erros ({failedFilesCount})
                                                    </SecondaryButton>
                                                )}
                                                <SecondaryButton
                                                    type="button"
                                                    icon={ICONS.sync}
                                                    onClick={reprocessAllFailed}
                                                >
                                                    Reprocessar todas com falha ({failedFilesCount})
                                                </SecondaryButton>
                                            </div>
                                        )}
                                        <ActivationFileList
                                            files={files}
                                            permissions={permissions}
                                            readOnly={readOnly}
                                            onReprocess={reprocessFile}
                                            onDismiss={dismissFile}
                                            onPageChange={goToFilesPage}
                                            onPerPageChange={setFilesPerPage}
                                        />
                                    </ShowSection>
                                </div>
                            )}

                            {activeTab === 'diagnostics' && (
                                <ActivationDiagnosticsTab
                                    fiscalAnalysisReport={fiscalAnalysisReport}
                                    diagnosticDashboard={diagnosticDashboard}
                                    diagnosticSlice={diagnosticSlice}
                                    diagnosticFilters={diagnosticFilters}
                                    onDiagnosticSliceChange={visitDiagnosticSlice}
                                    specialistSelection={hasSpecialistPanel ? specialistSelection : null}
                                />
                            )}

                            {activeTab === 'proposals' && (
                                <ActivationProposalsTab
                                    proposals={proposalWorkspace.proposals}
                                    pendingByKind={proposalWorkspace.proposalsPendingByKind}
                                    proposalFilters={proposalWorkspace.proposalFilters}
                                    fiscalGate={proposalWorkspace.fiscalGate ?? fiscalGate}
                                    permissions={permissions}
                                    deferErpCommit={deferErpCommit}
                                    readOnly={readOnly}
                                    busyProposalId={proposalWorkspace.busyProposalId}
                                    bulkBusy={proposalWorkspace.proposalsLocked}
                                    onApprove={proposalWorkspace.approve}
                                    onReject={proposalWorkspace.reject}
                                    onBulkKind={proposalWorkspace.bulkApprove}
                                    onBulkAll={() => proposalWorkspace.bulkApprove()}
                                    onKindChange={changeProposalKind}
                                    onPageChange={goToProposalsPage}
                                    onPerPageChange={setProposalsPerPage}
                                    onRenderStatus={setTabStatusSlot}
                                    onRenderFooterActions={setTabFooterSlot}
                                />
                            )}

                            {activeTab === 'confirmation' && (
                                <ActivationConfirmationTab
                                    selectedProject={displaySelectedProject}
                                    entityDiscovery={entityDiscovery}
                                    longRunningTask={displayLongRunningTask}
                                    permissions={permissions}
                                    readOnly={readOnly}
                                    onGoToProposals={() => guardedGoToTab('proposals')}
                                    onDismissTask={dismissImportTask}
                                    hideActions
                                />
                            )}

                            {activeTab === 'history' && (
                                <ActivationHistoryTab
                                    proposalHistory={proposalHistory}
                                    onPageChange={goToHistoryPage}
                                    onPerPageChange={setHistoryPerPage}
                                    onRenderStatus={setTabStatusSlot}
                                />
                            )}

                            {activeTab === 'readiness' && <ActivationReadinessTab readiness={readiness} />}
                            </ActivationStepFrame>
                        </div>
                    )}
                </section>
            </div>

            <CompactFormModal
                show={showCreate}
                title="Novo projeto de implantação"
                onClose={() => setShowCreate(false)}
                maxWidth="lg"
            >
                <form onSubmit={submitProject} className="space-y-4">
                    <div>
                        <InputLabel htmlFor="activation-project-name" value="Nome" />
                        <TextInput
                            id="activation-project-name"
                            className="mt-1 block w-full"
                            value={projectForm.data.name}
                            onChange={(e) => projectForm.setData('name', e.target.value)}
                            required
                        />
                        <InputError message={projectForm.errors.name} className="mt-1" />
                    </div>
                    <div>
                        <InputLabel htmlFor="activation-project-objective" value="Objetivo" />
                        <textarea
                            id="activation-project-objective"
                            className="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800"
                            value={projectForm.data.objective}
                            onChange={(e) => projectForm.setData('objective', e.target.value)}
                            rows={3}
                        />
                        <InputError message={projectForm.errors.objective} className="mt-1" />
                    </div>
                    <PrimaryButton type="submit" icon={ICONS.create} disabled={projectForm.processing}>
                        Criar projeto
                    </PrimaryButton>
                </form>
            </CompactFormModal>

            <CompactFormModal
                show={showProjectSummary && Boolean(selectedProject)}
                title="Resumo do projeto"
                onClose={() => setShowProjectSummary(false)}
                maxWidth="lg"
            >
                {selectedProject && (
                    <ActivationProjectTab
                        selectedProject={selectedProject}
                        insights={mergedInsights}
                        pendingCount={pendingProposalsCount}
                        fileCount={fileCount}
                        canManage={permissions.manage}
                        onDelete={() => {
                            setShowProjectSummary(false);
                            deleteProject();
                        }}
                    />
                )}
            </CompactFormModal>

            <ActivationListAssistant selectedProjectId={selectedProject?.id ?? null} />
        </AppShell>
    );
}

const WELCOME_STEPS = [
    {
        icon: 'cloud-arrow-up',
        title: 'Envie os XML',
        text: 'NF-e e NFC-e do período, avulsos ou em .zip.',
    },
    {
        icon: 'stethoscope',
        title: 'Diagnóstico fiscal',
        text: 'Especialistas de IA analisam tributos, produtos e parceiros.',
    },
    {
        icon: 'list-check',
        title: 'Revise as propostas',
        text: 'Aceite cadastros e ajustes sugeridos antes de gravar.',
    },
    {
        icon: 'flag-checkered',
        title: 'Importe no ERP',
        text: 'Confirme e acompanhe o checklist de prontidão.',
    },
];

function ActivationWelcome({ canManage, hasProjects, onCreate }) {
    return (
        <div className="flex min-h-0 flex-1 items-center justify-center overflow-y-auto p-6 sm:p-10">
            <div className="w-full max-w-3xl">
                <div className="relative overflow-hidden rounded-3xl border border-indigo-100 bg-gradient-to-br from-indigo-50 via-white to-violet-50 px-6 py-10 text-center dark:border-indigo-900/50 dark:from-indigo-950/50 dark:via-gray-900 dark:to-violet-950/30 sm:px-10">
                    <div
                        aria-hidden
                        className="pointer-events-none absolute -right-16 -top-16 h-48 w-48 rounded-full bg-violet-300/30 blur-3xl dark:bg-violet-700/20"
                    />
                    <div
                        aria-hidden
                        className="pointer-events-none absolute -bottom-20 -left-16 h-48 w-48 rounded-full bg-indigo-300/30 blur-3xl dark:bg-indigo-700/20"
                    />
                    <span className="relative mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 via-violet-500 to-fuchsia-500 text-2xl text-white shadow-lg shadow-indigo-500/30">
                        <Icon name="robot" />
                    </span>
                    <h2 className="relative mt-5 text-xl font-semibold tracking-tight text-gray-900 dark:text-gray-50">
                        {hasProjects ? 'Selecione um projeto para continuar' : `Comece sua implantação com o ${IMPLANTER_AGENT_NAME}`}
                    </h2>
                    <p className="relative mx-auto mt-2 max-w-lg text-sm text-gray-600 dark:text-gray-300">
                        Transforme o histórico de notas fiscais em cadastros, tributação e documentos prontos no ERP — com
                        revisão humana em cada etapa.
                    </p>
                    {canManage && (
                        <div className="relative mt-6 flex justify-center">
                            <PrimaryButton type="button" icon={ICONS.create} onClick={onCreate}>
                                Novo projeto de implantação
                            </PrimaryButton>
                        </div>
                    )}
                </div>

                <ol className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {WELCOME_STEPS.map((step, index) => (
                        <li
                            key={step.title}
                            className="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900"
                        >
                            <div className="flex items-center justify-between">
                                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">
                                    <Icon name={step.icon} className="text-sm" />
                                </span>
                                <span className="text-[11px] font-semibold tabular-nums text-gray-300 dark:text-gray-600">
                                    {String(index + 1).padStart(2, '0')}
                                </span>
                            </div>
                            <p className="mt-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{step.title}</p>
                            <p className="mt-1 text-xs leading-relaxed text-gray-500 dark:text-gray-400">{step.text}</p>
                        </li>
                    ))}
                </ol>
            </div>
        </div>
    );
}
