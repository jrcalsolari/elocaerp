import {
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import Modal from '@/Components/Modal';
import CashOperationsPanel from '@/Pages/Platform/Pdv/Partials/CashOperationsPanel';
import SessionShowPanel from '@/Pages/Platform/Pdv/Partials/SessionShowPanel';
import TerminalPanel, { SHORTCUTS } from '@/Pages/Platform/Pdv/Partials/TerminalPanel';
import { dispatchPdvTerminalShortcut } from '@/Pages/Platform/Pdv/pdvTerminalShortcuts';
import { PDV_TERMINAL_Z_INDEX } from '@/Pages/Platform/Pdv/pdvZIndex';
import PdvShell from '@/Layouts/PdvShell';
import { useCallback, useState } from 'react';
import { formatMoney } from '@/utils/money';

export default function PdvTerminalWorkspace({
    openSession,
    sessionSummary,
    paymentMethods = [],
    partners = [],
    salespeople = [],
    defaultConsumerPartner = null,
    currentOperator = null,
    emitNfceMode = '0',
    requireSalesperson = false,
    requirePartner = false,
    completedSale = null,
    openSale = null,
    modalProps = null,
    onCloseTerminal = null,
}) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps', 'terminal']);
    const [shortcutsOpen, setShortcutsOpen] = useState(false);

    const cashOpsProps = {
        openSession: modalProps?.openSession ?? openSession,
        sessionSummary: modalProps?.sessionSummary ?? sessionSummary,
    };
    const showSessionProps = modal?.type === 'show-session' ? modalProps : null;

    const subtitle = [
        openSession?.branch?.name,
        openSession?.register?.name,
        `Dinheiro ${formatMoney(sessionSummary?.expected_cash_balance)}`,
    ].filter(Boolean).join(' · ');

    const runFooterAction = useCallback((action) => {
        if (action === 'shortcuts') {
            setShortcutsOpen(true);
            return;
        }

        if (action === 'cash-ops') {
            openModal('cash-ops', null, { skipReload: true });
            return;
        }

        dispatchPdvTerminalShortcut(action);
    }, [openModal]);

    return (
        <>
            <PdvShell
                title={openSession?.register?.name ?? 'Terminal PDV'}
                subtitle={subtitle}
                onExit={onCloseTerminal}
                exitLabel="Voltar aos caixas"
                headerActions={(
                    <button
                        type="button"
                        onClick={() => setShortcutsOpen(true)}
                        className="inline-flex items-center gap-2 rounded border border-white/30 bg-white/10 px-3 py-1.5 text-xs font-bold uppercase tracking-wide hover:bg-white/20"
                    >
                        Atalhos
                    </button>
                )}
                footer={(
                    <ul className="flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs">
                        {SHORTCUTS.map((item) => (
                            <li key={item.keys}>
                                <button
                                    type="button"
                                    onClick={() => runFooterAction(item.action)}
                                    className="inline-flex items-center gap-1.5 rounded px-1 py-0.5 transition hover:bg-white/10"
                                    title={item.label}
                                >
                                    <kbd className="rounded bg-slate-700 px-1.5 py-0.5 font-mono text-[10px] text-white">{item.keys}</kbd>
                                    <span>{item.label}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            >
                <TerminalPanel
                    openSession={openSession}
                    sessionSummary={sessionSummary}
                    paymentMethods={paymentMethods}
                    partners={partners}
                    salespeople={salespeople}
                    defaultConsumerPartner={defaultConsumerPartner}
                    currentOperator={currentOperator}
                    emitNfceMode={emitNfceMode}
                    requireSalesperson={requireSalesperson}
                    requirePartner={requirePartner}
                    completedSale={completedSale}
                    openSale={openSale}
                    onOpenCashOps={() => openModal('cash-ops', null, { skipReload: true })}
                    onShowShortcuts={() => setShortcutsOpen(true)}
                    shortcutsBlocked={shortcutsOpen || modal?.type === 'cash-ops'}
                    reloadKeys={['terminal', 'modalProps']}
                />
            </PdvShell>

            <Modal
                show={shortcutsOpen}
                onClose={() => setShortcutsOpen(false)}
                maxWidth="md"
                usePortal
                zIndex={PDV_TERMINAL_Z_INDEX + 1}
            >
                <div className="p-6">
                    <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Atalhos do PDV</h2>
                    <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        Use as teclas <strong>F2–F9</strong>. F1 abre a ajuda do navegador; F5 recarrega a página.
                        Também é possível clicar nos atalhos do rodapé.
                    </p>
                    <ul className="mt-4 space-y-2 text-sm">
                        {SHORTCUTS.map((item) => (
                            <li key={item.keys} className="flex justify-between gap-4 border-b border-gray-100 py-2 dark:border-gray-800">
                                <span>{item.label}</span>
                                <kbd className="font-mono text-gray-600 dark:text-gray-300">{item.keys}</kbd>
                            </li>
                        ))}
                    </ul>
                </div>
            </Modal>

            <ListModalOverlay
                modal={modal?.type === 'cash-ops' ? modal : null}
                modalProps={cashOpsProps}
                when="cash-ops"
                title="Operações de caixa"
                size="fullscreen"
                zIndex={9998}
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <CashOperationsPanel {...props} onCancel={onClose} />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show-session' ? modal : null}
                modalProps={showSessionProps}
                when="show-session"
                title="Visualizar turno"
                recordKey="session"
                size="fullscreen"
                zIndex={9998}
                onClose={closeModal}
            >
                {(props) => (
                    <SessionShowPanel
                        {...props}
                        isActiveSession={props.session?.id === openSession?.id}
                        onOpenCashOps={() => {
                            closeModal();
                            openModal('cash-ops', null, { skipReload: true });
                        }}
                    />
                )}
            </ListModalOverlay>
        </>
    );
}
