import Icon from '@/Components/Icon';
import StatusTransitionDialog from '@/Components/Status/StatusTransitionDialog';
import { transitionNeedsDialog, useStatusPanel } from '@/Components/Status/useStatusPanel';
import { useCallback, useEffect, useState } from 'react';

/**
 * Arrastar card no kanban = transição de situação pelo motor (com diálogo quando a transição exige).
 * Só liga quando as colunas vêm de situações (KanbanListBuilder::statusesFor → situation_id).
 */
export function useKanbanStatusMove({ columns = [], onMoved }) {
    const [pending, setPending] = useState(null);
    const [dialogOption, setDialogOption] = useState(null);
    const [errors, setErrors] = useState({});
    const [notice, setNotice] = useState(null);
    const { panel, load, transition, submitting } = useStatusPanel(pending?.entityType, pending?.recordId);
    const enabled = columns.some((column) => column.situation_id && column.entity_type);

    const onCardMove = useCallback((row, fromKey, toKey) => {
        const target = columns.find((column) => column.key === toKey);

        if (!target?.situation_id || !target.entity_type) {
            return;
        }

        setNotice(null);
        setPending({ entityType: target.entity_type, recordId: row.id, target, requested: Date.now() });
    }, [columns]);

    useEffect(() => {
        if (pending) {
            load();
        }
    }, [pending?.requested]);

    const finish = () => {
        setPending(null);
        setDialogOption(null);
        setErrors({});
        onMoved?.();
    };

    const fail = (bag) => {
        const message = Object.values(bag ?? {}).find((value) => typeof value === 'string');

        if (dialogOption) {
            setErrors(bag);

            return;
        }

        setNotice(message ?? 'Não foi possível mudar a situação.');
        setPending(null);
    };

    useEffect(() => {
        if (!pending || !panel) {
            return;
        }

        const option = (panel.options ?? []).find((item) => item.to.id === pending.target.situation_id);

        if (!option) {
            setNotice(panel.can_transition
                ? `Não é possível mover para “${pending.target.label}” a partir de “${panel.current?.label ?? 'situação atual'}”.`
                : 'Você não tem permissão para mudar a situação.');
            setPending(null);

            return;
        }

        if (transitionNeedsDialog(option)) {
            setDialogOption(option);

            return;
        }

        transition(option, {}, { onSuccess: finish, onError: fail });
    }, [panel, pending?.requested]);

    useEffect(() => {
        if (!notice) {
            return undefined;
        }

        const timer = window.setTimeout(() => setNotice(null), 5000);

        return () => window.clearTimeout(timer);
    }, [notice]);

    const element = (
        <>
            <StatusTransitionDialog
                show={Boolean(dialogOption)}
                option={dialogOption}
                current={panel?.current}
                processing={submitting}
                errors={errors}
                onClose={() => {
                    setDialogOption(null);
                    setPending(null);
                }}
                onConfirm={(payload) => transition(dialogOption, payload, { onSuccess: finish, onError: fail })}
            />
            {notice && (
                <div role="alert" className="fixed bottom-6 left-1/2 z-[270] flex -translate-x-1/2 items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 shadow-lg dark:border-rose-900 dark:bg-rose-950/90 dark:text-rose-100">
                    <Icon name="circle-exclamation" /> {notice}
                </div>
            )}
        </>
    );

    return { onCardMove: enabled ? onCardMove : undefined, element };
}
