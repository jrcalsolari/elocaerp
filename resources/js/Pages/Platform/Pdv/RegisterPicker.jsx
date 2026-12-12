import AppShell from '@/Layouts/AppShell';
import FullscreenModal from '@/Components/FullscreenModal';
import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import ListPageHeader from '@/Components/ListPageHeader';
import {
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import OpenCashForm from '@/Pages/Platform/Pdv/Partials/OpenCashForm';
import PdvTerminalWorkspace from '@/Pages/Platform/Pdv/Partials/PdvTerminalWorkspace';
import SessionShowPanel from '@/Pages/Platform/Pdv/Partials/SessionShowPanel';
import SessionsHistoryPanel from '@/Pages/Platform/Pdv/Partials/SessionsHistoryPanel';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { Head, router } from '@inertiajs/react';
import { pluralizePt } from '@/utils/pluralizePt';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const TERMINAL_BLOCKING_MODALS = new Set(['terminal', 'sessions', 'show-session', 'open-cash', 'cash-ops']);

export default function RegisterPicker({
    registers = [],
    terminal = null,
    modalProps = null,
    sessionsHistory = null,
    openSessionsHistory = false,
    autoPostOpeningToFinancial = false,
}) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps', 'terminal', 'registers']);
    const [terminalDismissed, setTerminalDismissed] = useState(false);
    const openedHistoryFromFlash = useRef(false);

    const openTerminal = useCallback(() => {
        setTerminalDismissed(false);
        openModal('terminal', null, { skipReload: true });
    }, [openModal]);

    const closeTerminal = useCallback(() => {
        setTerminalDismissed(true);
        closeModal();
    }, [closeModal]);

    useEffect(() => {
        if (!terminal?.openSession && modal?.type === 'terminal') {
            closeModal();
        }
    }, [terminal?.openSession, modal?.type, closeModal]);

    useEffect(() => {
        if (
            terminal?.openSession
            && !terminalDismissed
            && !TERMINAL_BLOCKING_MODALS.has(modal?.type)
        ) {
            openModal('terminal', null, { skipReload: true });
        }
    }, [terminal?.openSession?.id, terminalDismissed, modal?.type, openModal]);

    const openHistory = useCallback(() => {
        setTerminalDismissed(true);
        openModal('sessions', null, { skipReload: true });
        reloadModalProps({ _modal: 'sessions' }, ['sessionsHistory']);
    }, [openModal]);

    const closeHistory = useCallback(() => {
        closeModal();
    }, [closeModal]);

    const handleShowSession = useCallback((row) => {
        openModal('show-session', row.id);
    }, [openModal]);

    const closeShowSession = useCallback(() => {
        openModal('sessions', null, { skipReload: true });
    }, [openModal]);

    useEffect(() => {
        if (!openSessionsHistory || openedHistoryFromFlash.current) {
            return;
        }

        openedHistoryFromFlash.current = true;
        openHistory();
    }, [openSessionsHistory, openHistory]);

    const selectedRegister = useMemo(() => {
        if (modal?.type !== 'open-cash' || !modal.recordId) {
            return null;
        }

        return registers.find((register) => String(register.id) === String(modal.recordId)) ?? null;
    }, [modal, registers]);

    const openCashProps = modal?.type === 'open-cash' && selectedRegister
        ? { register: selectedRegister }
        : null;

    const showTerminal = modal?.type === 'terminal' && terminal?.openSession;

    const openCount = registers.filter((r) => r.is_open).length;

    const handleRegisterClick = (register) => {
        if (register.is_open && register.opened_by_me) {
            openTerminal();
            return;
        }

        if (register.is_open) {
            return;
        }

        openModal('open-cash', register.id, { skipReload: true });
    };

    const handleOpenCashSuccess = () => {
        closeModal();
    };

    return (
        <>
            <Head title="PDV Balcão" />
            <AppShell
                header={
                    <ListPageHeader
                        showSearch={false}
                        leading={(
                            <div className="flex items-center gap-3">
                                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">
                                    <Icon name="cash-register" className="text-lg" />
                                </span>
                                <div>
                                    <h1 className="text-base font-semibold text-gray-900 dark:text-gray-100">PDV Balcão</h1>
                                    <p className="whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                                        {pluralizePt(registers.length, 'caixa')} · {pluralizePt(openCount, 'aberto', 'abertos')}
                                    </p>
                                </div>
                            </div>
                        )}
                        actions={(
                            <div className="flex flex-wrap gap-2">
                                {terminal?.openSession && (
                                    <PrimaryButton type="button" icon="play" onClick={openTerminal}>
                                        Continuar vendendo
                                    </PrimaryButton>
                                )}
                                <SecondaryButton type="button" icon="clock-rotate-left" onClick={openHistory}>
                                    Histórico de turnos
                                </SecondaryButton>
                                <SecondaryButton type="button" icon="sliders" onClick={() => router.visit(route('settings.pdv-settings.index'))}>
                                    Parametrização
                                </SecondaryButton>
                                <SecondaryButton type="button" icon="gear" onClick={() => router.visit(route('settings.pdv-registers.index'))}>
                                    Cadastro de caixas
                                </SecondaryButton>
                            </div>
                        )}
                    />
                }
            >
                <div className="w-full px-6 pt-4 sm:px-8 sm:pt-6 lg:px-10">
                    {registers.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-gray-300 bg-gray-50 px-8 py-16 text-center dark:border-gray-700 dark:bg-gray-900/50">
                            <span className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">
                                <Icon name="cash-register" className="text-2xl" />
                            </span>
                            <h2 className="mt-6 text-lg font-semibold text-gray-900 dark:text-gray-100">Nenhum caixa cadastrado</h2>
                            <p className="mx-auto mt-2 max-w-md text-sm text-gray-500 dark:text-gray-400">
                                Cadastre caixas PDV vinculando filial e conta financeira para iniciar vendas no balcão.
                            </p>
                            <PrimaryButton
                                type="button"
                                icon="plus"
                                className="mt-8"
                                onClick={() => router.visit(route('settings.pdv-registers.index'))}
                            >
                                Cadastrar primeiro caixa
                            </PrimaryButton>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                            {registers.map((register) => (
                                <RegisterCard
                                    key={register.id}
                                    register={register}
                                    onClick={() => handleRegisterClick(register)}
                                />
                            ))}
                        </div>
                    )}
                </div>
            </AppShell>

            <ListModalOverlay
                modal={modal?.type === 'open-cash' ? modal : null}
                modalProps={openCashProps}
                when="open-cash"
                title="Abrir caixa"
                size="lg"
                recordKey="register"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <OpenCashForm
                        {...props}
                        autoPostOpeningToFinancial={autoPostOpeningToFinancial}
                        onCancel={onClose}
                        onSuccess={handleOpenCashSuccess}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'sessions' || modal?.type === 'show-session' ? { type: 'sessions' } : null}
                modalProps={sessionsHistory ?? { sessions: null }}
                when="sessions"
                title="Histórico de turnos"
                size="fullscreen"
                onClose={closeHistory}
            >
                {(props) => (
                    <SessionsHistoryPanel {...props} onShowSession={handleShowSession} />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show-session' ? modal : null}
                modalProps={modal?.type === 'show-session' ? modalProps : null}
                when="show-session"
                title="Visualizar turno"
                recordKey="session"
                size="fullscreen"
                zIndex={210}
                onClose={closeShowSession}
            >
                {(props) => (
                    <SessionShowPanel
                        {...props}
                        isActiveSession={props.session?.id === terminal?.openSession?.id}
                        onOpenTerminal={() => {
                            closeModal();
                            openTerminal();
                        }}
                        onOpenCashOps={() => {
                            closeModal();
                            openTerminal();
                        }}
                    />
                )}
            </ListModalOverlay>

            <FullscreenModal show={Boolean(showTerminal)} onClose={closeTerminal} zIndex={9990}>
                {showTerminal && (
                    <div className="flex h-full min-h-0 flex-col" data-tour-surface="overlay" data-tour-overlay="show" data-pdv-terminal="true">
                    <PdvTerminalWorkspace
                        openSession={terminal.openSession}
                        sessionSummary={terminal.sessionSummary}
                        paymentMethods={terminal.paymentMethods}
                        partners={terminal.partners}
                        salespeople={terminal.salespeople}
                        defaultConsumerPartner={terminal.defaultConsumerPartner}
                        currentOperator={terminal.currentOperator}
                        emitNfceMode={terminal.emitNfceMode ?? '0'}
                        requireSalesperson={terminal.requireSalesperson}
                        requirePartner={terminal.requirePartner}
                        completedSale={terminal.completedSale}
                        openSale={terminal.openSale}
                        modalProps={modalProps}
                        onCloseTerminal={closeTerminal}
                    />
                    </div>
                )}
            </FullscreenModal>
        </>
    );
}

function RegisterCard({ register, onClick }) {
    const disabled = register.is_open && !register.opened_by_me;
    const isMine = register.is_open && register.opened_by_me;

    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onClick}
            className={`group relative overflow-hidden rounded-2xl border text-left shadow-sm transition ${
                disabled
                    ? 'cursor-not-allowed border-gray-200 bg-gray-50 opacity-60 dark:border-gray-700 dark:bg-gray-800'
                    : 'border-gray-200 bg-white hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-lg dark:border-gray-700 dark:bg-gray-900 dark:hover:border-indigo-500'
            }`}
        >
            <div className={`h-1.5 w-full ${register.is_open ? 'bg-emerald-500' : 'bg-gray-300 dark:bg-gray-600'}`} />

            <div className="p-5">
                <div className="flex items-start gap-4">
                    <span className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-xl ${
                        register.is_open
                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                            : 'bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300'
                    }`}
                    >
                        <Icon name="cash-register" className="text-xl" />
                    </span>

                    <div className="min-w-0 flex-1">
                        <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h3 className="truncate font-semibold text-gray-900 dark:text-gray-100">{register.name}</h3>
                                {register.code && (
                                    <p className="text-xs font-medium text-gray-400">{register.code}</p>
                                )}
                            </div>
                            <StatusPill open={register.is_open} />
                        </div>
                    </div>
                </div>

                <dl className="mt-5 space-y-2.5 border-t border-gray-100 pt-4 dark:border-gray-800">
                    <MetaRow icon="building" label="Filial" value={register.branch?.name ?? '—'} />
                    <MetaRow icon="wallet" label="Conta" value={register.financial_account?.name ?? '—'} />
                </dl>

                {isMine && (
                    <p className="mt-4 flex items-center gap-2 text-sm font-semibold text-indigo-600 dark:text-indigo-400">
                        <Icon name="play" className="text-xs" />
                        Continuar vendendo
                        <Icon name="arrow-right" className="ml-auto text-xs opacity-60 transition group-hover:translate-x-0.5" />
                    </p>
                )}
                {disabled && (
                    <p className="mt-4 flex items-center gap-2 text-sm text-amber-600 dark:text-amber-400">
                        <Icon name="lock" className="text-xs" />
                        Em uso por outro operador
                    </p>
                )}
                {!register.is_open && (
                    <p className="mt-4 flex items-center gap-2 text-sm font-medium text-gray-500 dark:text-gray-400">
                        <Icon name="lock-open" className="text-xs" />
                        Clique para abrir caixa
                    </p>
                )}
            </div>
        </button>
    );
}

function StatusPill({ open }) {
    return (
        <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide ${
            open
                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'
                : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'
        }`}
        >
            {open ? 'Aberto' : 'Fechado'}
        </span>
    );
}

function MetaRow({ icon, label, value }) {
    return (
        <div className="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
            <Icon name={icon} className="w-4 shrink-0 text-gray-400" />
            <dt className="text-gray-400">{label}:</dt>
            <dd className="truncate font-medium text-gray-700 dark:text-gray-200">{value}</dd>
        </div>
    );
}
