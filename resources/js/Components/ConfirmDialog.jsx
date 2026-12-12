import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { ICONS } from '@/config/icons';
import { textareaClasses } from '@/config/formClasses';
import { createContext, useCallback, useContext, useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

const ConfirmContext = createContext(null);

export function ConfirmProvider({ children }) {
    const [state, setState] = useState(null);
    const [promptValue, setPromptValue] = useState('');
    const promptRef = useRef(null);
    const promptId = useId();

    const confirm = useCallback(
        ({
            title,
            message,
            confirmLabel = 'Confirmar',
            cancelLabel = 'Voltar',
            variant = 'danger',
            prompt = null,
            alert = false,
        }) =>
            new Promise((resolve) => {
                setPromptValue(typeof prompt?.defaultValue === 'string' ? prompt.defaultValue : '');
                setState({
                    title,
                    message,
                    confirmLabel,
                    cancelLabel,
                    variant,
                    prompt,
                    alert,
                    resolve,
                });
            }),
        [],
    );

    const close = useCallback((result) => {
        setState((current) => {
            current?.resolve(result);
            return null;
        });
        setPromptValue('');
    }, []);

    useEffect(() => {
        if (state?.prompt) {
            promptRef.current?.focus();
        }
    }, [state]);

    useEffect(() => {
        if (!state) {
            return undefined;
        }

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close(false);
                return;
            }

            if (event.key !== 'Enter' || event.shiftKey) {
                return;
            }

            if (state.prompt && document.activeElement === promptRef.current) {
                return;
            }

            event.preventDefault();
            if (!state.prompt || promptValue.trim().length >= (state.prompt.minLength ?? 0)) {
                close(state.prompt ? promptValue.trim() : true);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [close, promptValue, state]);

    const minLength = state?.prompt?.minLength ?? 0;
    const promptReady = !state?.prompt || promptValue.trim().length >= minLength;

    const accept = () => {
        if (!promptReady) {
            return;
        }

        close(state.prompt ? promptValue.trim() : true);
    };

    return (
        <ConfirmContext.Provider value={confirm}>
            {children}
            {state && createPortal(
                <div className="fixed inset-0 z-[300] flex items-center justify-center p-4">
                    <div
                        className="absolute inset-0 bg-black/50"
                        onClick={() => {
                            if (state.variant === 'danger' && !state.alert) {
                                return;
                            }

                            close(state.alert ? true : false);
                        }}
                        aria-hidden
                    />
                    <div
                        role="alertdialog"
                        aria-modal="true"
                        aria-labelledby="confirm-dialog-title"
                        aria-describedby="confirm-dialog-message"
                        data-tour-surface="confirm"
                        className="relative z-10 w-full max-w-md rounded-lg bg-white p-6 shadow-xl dark:bg-gray-900"
                    >
                        <h2
                            id="confirm-dialog-title"
                            className="text-lg font-semibold text-gray-900 dark:text-gray-100"
                        >
                            {state.title}
                        </h2>
                        {state.message && (
                            <div
                                id="confirm-dialog-message"
                                className="mt-2 whitespace-pre-line text-sm text-gray-600 dark:text-gray-400"
                            >
                                {state.message}
                            </div>
                        )}
                        {state.prompt && (
                            <div className="mt-4">
                                <label
                                    htmlFor={promptId}
                                    className="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300"
                                >
                                    {state.prompt.label}
                                </label>
                                <textarea
                                    ref={promptRef}
                                    id={promptId}
                                    rows={3}
                                    value={promptValue}
                                    placeholder={state.prompt.placeholder ?? ''}
                                    onChange={(event) => setPromptValue(event.target.value)}
                                    className={textareaClasses}
                                />
                                {minLength > 0 && (
                                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {promptValue.trim().length}/{minLength} caracteres mínimos
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="mt-6 flex justify-end gap-3">
                            {!state.alert && (
                                <SecondaryButton type="button" icon={ICONS.cancel} onClick={() => close(false)}>
                                    {state.cancelLabel}
                                </SecondaryButton>
                            )}
                            {state.variant === 'danger' ? (
                                <DangerButton type="button" icon={ICONS.delete} disabled={!promptReady} onClick={accept}>
                                    {state.confirmLabel}
                                </DangerButton>
                            ) : (
                                <PrimaryButton type="button" disabled={!promptReady} onClick={accept}>
                                    {state.confirmLabel}
                                </PrimaryButton>
                            )}
                        </div>
                    </div>
                </div>,
                document.body,
            )}
        </ConfirmContext.Provider>
    );
}

export function useConfirm() {
    const confirm = useContext(ConfirmContext);

    if (!confirm) {
        throw new Error('useConfirm must be used within ConfirmProvider');
    }

    return confirm;
}
