import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';
import RelationModalStack from '@/Components/RelationModalStack';
import { resolveEntityRelation, getOptionValue } from '@/config/entityRelations';

const RelationModalContext = createContext(null);

export function RelationModalProvider({ children }) {
    const [stack, setStack] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const closeTop = useCallback(() => {
        setStack((current) => current.slice(0, -1));
        setError(null);
    }, []);

    const closeAll = useCallback(() => {
        setStack([]);
        setError(null);
    }, []);

    useEffect(() => {
        return router.on('before', (event) => {
            const visit = event.detail?.visit;

            if (!visit || visit.errorBag) {
                return;
            }

            const data = visit.data;
            const flagged = data instanceof FormData
                ? data.get('_relation_modal')
                : data?._relation_modal;

            if (flagged) {
                visit.errorBag = 'relation_modal';
            }
        });
    }, []);

    useEffect(() => {
        if (stack.length === 0) {
            return undefined;
        }

        const handleEscape = (event) => {
            if (event.key === 'Escape') {
                event.stopImmediatePropagation();
                closeTop();
            }
        };

        window.addEventListener('keydown', handleEscape, true);

        return () => window.removeEventListener('keydown', handleEscape, true);
    }, [stack.length, closeTop]);

    const handleSuccess = useCallback((entry, record) => {
        const relation = resolveEntityRelation(entry.relationKey);
        const optionsProp = entry.optionsProp ?? relation.optionsProp;

        const applyRecord = () => {
            if (record && entry.onSaved) {
                const value = getOptionValue(record, relation);
                entry.onSaved(value, record);
            }
        };

        if (optionsProp) {
            router.reload({
                only: [optionsProp],
                preserveState: true,
                preserveScroll: true,
                preserveUrl: true,
                onSuccess: () => {
                    applyRecord();
                    closeTop();
                },
                onError: () => {
                    applyRecord();
                    closeTop();
                },
            });
            return;
        }

        applyRecord();
        closeTop();
    }, [closeTop]);

    const openModal = useCallback(async (relationKey, modalType, { recordId = null, optionsProp = null, onSaved = null } = {}) => {
        setLoading(true);
        setError(null);

        try {
            const { data } = await axios.get(route('relation-modal.show', relationKey), {
                params: {
                    _modal: modalType,
                    _record: recordId,
                },
            });

            setStack((current) => [
                ...current,
                {
                    id: `${relationKey}-${modalType}-${Date.now()}`,
                    relationKey,
                    modalType,
                    optionsProp,
                    onSaved,
                    payload: data,
                },
            ]);
        } catch (err) {
            console.error('[RelationModal] Falha ao abrir modal:', err);
            setError(err?.response?.data?.message ?? 'Não foi possível abrir o formulário.');
        } finally {
            setLoading(false);
        }
    }, []);

    const openCreate = useCallback((relationKey, options = {}) => {
        openModal(relationKey, 'create', options);
    }, [openModal]);

    const openEdit = useCallback((relationKey, recordId, options = {}) => {
        if (!recordId) {
            return;
        }
        openModal(relationKey, 'edit', { ...options, recordId });
    }, [openModal]);

    const value = useMemo(
        () => ({
            openCreate,
            openEdit,
            closeTop,
            closeAll,
            loading,
            error,
            isOpen: stack.length > 0,
        }),
        [openCreate, openEdit, closeTop, closeAll, loading, error, stack.length],
    );

    return (
        <RelationModalContext.Provider value={value}>
            {children}
            {loading && (
                <div
                    className="fixed inset-0 flex items-center justify-center bg-black/20"
                    style={{ zIndex: 209 }}
                    aria-live="polite"
                    aria-busy="true"
                >
                    <div className="rounded-lg bg-white px-4 py-3 shadow-lg dark:bg-gray-900">
                        <i className="fa-solid fa-spinner fa-spin mr-2" />
                        Carregando formulário...
                    </div>
                </div>
            )}
            {error && !loading && (
                <div
                    className="fixed inset-0 flex items-center justify-center bg-black/20 px-4"
                    style={{ zIndex: 209 }}
                    role="alertdialog"
                >
                    <div className="max-w-sm rounded-lg bg-white p-4 shadow-lg dark:bg-gray-900">
                        <p className="text-sm text-red-600 dark:text-red-400">{error}</p>
                        <button
                            type="button"
                            className="mt-3 rounded-md bg-gray-100 px-3 py-1.5 text-sm dark:bg-gray-800"
                            onClick={() => setError(null)}
                        >
                            Fechar
                        </button>
                    </div>
                </div>
            )}
            <RelationModalStack
                stack={stack}
                onClose={closeTop}
                onSuccess={handleSuccess}
            />
        </RelationModalContext.Provider>
    );
}

export function useRelationModal() {
    const context = useContext(RelationModalContext);
    if (!context) {
        throw new Error('useRelationModal must be used within RelationModalProvider');
    }
    return context;
}
