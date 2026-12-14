import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import StatusHistoryPanel from '@/Components/Status/StatusHistoryPanel';
import StatusTransitionDialog from '@/Components/Status/StatusTransitionDialog';
import Modal from '@/Components/Modal';
import { transitionNeedsDialog, useStatusPanel } from '@/Components/Status/useStatusPanel';
import { useEffect, useRef, useState } from 'react';

/**
 * Situação atual + menu "Mover para…" de qualquer registro com workflow de situações.
 * `onChanged` recarrega a tela/modal hospedeira depois da mudança.
 */
export default function StatusTransitionMenu({ entityType, recordId, current = null, fallback = null, onChanged, align = 'left' }) {
    const { panel, loading, submitting, load, transition } = useStatusPanel(entityType, recordId);
    const [open, setOpen] = useState(false);
    const [dialogOption, setDialogOption] = useState(null);
    const [errors, setErrors] = useState({});
    const [historyOpen, setHistoryOpen] = useState(false);
    const containerRef = useRef(null);
    const situation = panel?.current ?? current;
    const options = panel?.options ?? [];

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const close = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, [open]);

    const toggle = () => {
        const next = !open;
        setOpen(next);

        if (next) {
            load();
        }
    };

    const done = () => {
        setDialogOption(null);
        setErrors({});
        onChanged?.();
        load();
    };

    const run = (option, payload = {}) => {
        transition(option, payload, { onSuccess: done, onError: setErrors });
    };

    const choose = (option) => {
        setOpen(false);
        setErrors({});

        if (transitionNeedsDialog(option)) {
            setDialogOption(option);

            return;
        }

        run(option);
    };

    return (
        <div ref={containerRef} className="relative inline-flex">
            <button
                type="button"
                onClick={toggle}
                aria-haspopup="menu"
                aria-expanded={open}
                className="inline-flex items-center gap-1.5 rounded-full transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
                title={situation?.description ?? 'Mudar situação'}
            >
                {situation || !fallback
                    ? <StatusBadge label={situation?.label ?? '—'} color={situation?.color} icon={situation?.icon} size="lg" />
                    : fallback}
                <Icon name="chevron-down" className="text-[0.65rem] text-gray-400" />
            </button>

            {open && (
                <div role="menu" className={`absolute top-full z-40 mt-2 w-72 rounded-xl border border-gray-200 bg-white p-1.5 shadow-xl dark:border-gray-700 dark:bg-gray-900 ${align === 'right' ? 'right-0' : 'left-0'}`}>
                    <p className="px-2.5 py-1.5 text-[0.7rem] font-semibold uppercase tracking-wide text-gray-400">Mover para</p>
                    {loading && !panel && <p className="px-2.5 py-2 text-sm text-gray-500"><Icon name="spinner" className="fa-spin mr-1.5" />Carregando…</p>}
                    {panel && options.length === 0 && (
                        <p className="px-2.5 py-2 text-sm text-gray-500">
                            {panel.can_transition ? 'Nenhuma mudança disponível a partir desta situação.' : 'Você não tem permissão para mudar a situação.'}
                        </p>
                    )}
                    {options.map((option) => (
                        <button
                            key={`${option.id ?? 'free'}-${option.to.id}`}
                            type="button"
                            role="menuitem"
                            disabled={submitting}
                            onClick={() => choose(option)}
                            title={option.to.description ?? undefined}
                            className="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-sm text-gray-700 transition hover:bg-indigo-50 disabled:opacity-50 dark:text-gray-200 dark:hover:bg-indigo-950/40"
                        >
                            <StatusBadge label={option.to.label} color={option.to.color} icon={option.to.icon} />
                            {option.label !== option.to.label && <span className="truncate text-xs text-gray-500">{option.label}</span>}
                            <span className="ml-auto flex gap-1.5 text-[0.7rem] text-gray-400">
                                {option.requires_comment && <Icon name="comment" title="Pede comentário" />}
                                {option.missing_fields?.length > 0 && <Icon name="asterisk" title="Pede campos" />}
                            </span>
                        </button>
                    ))}
                    <div className="mt-1 border-t border-gray-100 pt-1 dark:border-gray-800">
                        <button
                            type="button"
                            role="menuitem"
                            onClick={() => {
                                setOpen(false);
                                setHistoryOpen(true);
                            }}
                            className="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-sm text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800"
                        >
                            <Icon name="clock-rotate-left" /> Histórico de situações
                        </button>
                    </div>
                </div>
            )}

            <Modal show={historyOpen} onClose={() => setHistoryOpen(false)} maxWidth="2xl" usePortal zIndex={260}>
                <div className="p-6">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Histórico de situações</h2>
                        <button type="button" onClick={() => setHistoryOpen(false)} className="text-gray-400 hover:text-gray-600" aria-label="Fechar">
                            <Icon name="xmark" />
                        </button>
                    </div>
                    {historyOpen && <StatusHistoryPanel entityType={entityType} recordId={recordId} />}
                </div>
            </Modal>

            <StatusTransitionDialog
                show={Boolean(dialogOption)}
                option={dialogOption}
                current={situation}
                processing={submitting}
                errors={errors}
                onClose={() => setDialogOption(null)}
                onConfirm={(payload) => run(dialogOption, payload)}
            />
        </div>
    );
}
