import { Dialog, DialogPanel, Transition, TransitionChild } from '@headlessui/react';
import { useWorkspaceTabScope } from '@/contexts/WorkspaceTabScopeContext';
import { useEffect } from 'react';
import { createPortal } from 'react-dom';

export default function FullscreenModal({
    show = true,
    onClose,
    closeable = true,
    children,
    zIndexClass = 'z-[200]',
    zIndex = null,
}) {
    const { isActive: tabIsActive } = useWorkspaceTabScope();
    const visible = Boolean(show) && tabIsActive !== false;

    const close = () => {
        if (! closeable) {
            return;
        }

        // Formulários do preview codegen (CompactFormModal) ficam acima do shell do Studio.
        if (document.querySelector('[data-construtor-form-modal="true"]')) {
            return;
        }

        onClose();
    };

    const resolvedZIndex = zIndex ?? (zIndexClass === 'z-[200]' ? 200 : null);

    useEffect(() => {
        if (!visible) {
            return undefined;
        }

        const previous = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.body.style.overflow = previous;
        };
    }, [visible]);

    useEffect(() => {
        if (! visible) {
            return undefined;
        }

        const ignoreNestedFormModalClicks = (event) => {
            const nested = document.getElementById('construtor-form-modal');

            if (! nested || ! (event.target instanceof Node) || ! nested.contains(event.target)) {
                return;
            }

            // Bubble phase: handlers do modal (Cancelar, etc.) rodam antes; só bloqueia o shell do Studio.
            event.stopPropagation();
        };

        document.addEventListener('mousedown', ignoreNestedFormModalClicks);
        document.addEventListener('click', ignoreNestedFormModalClicks);

        return () => {
            document.removeEventListener('mousedown', ignoreNestedFormModalClicks);
            document.removeEventListener('click', ignoreNestedFormModalClicks);
        };
    }, [visible]);

    if (!visible) {
        return null;
    }

    const style = resolvedZIndex != null ? { zIndex: resolvedZIndex } : undefined;
    const className = resolvedZIndex != null ? 'relative' : `relative ${zIndexClass}`;

    return createPortal(
        <Transition show={visible}>
            <Dialog as="div" className={className} style={style} onClose={close}>
                <TransitionChild
                    enter="ease-out duration-200"
                    enterFrom="opacity-0"
                    enterTo="opacity-100"
                    leave="ease-in duration-150"
                    leaveFrom="opacity-100"
                    leaveTo="opacity-0"
                >
                    <div className="fixed inset-0 bg-gray-900/40 dark:bg-black/60" />
                </TransitionChild>

                <div className="fixed inset-0 overflow-hidden">
                    <TransitionChild
                        enter="ease-out duration-200"
                        enterFrom="opacity-0 translate-y-2"
                        enterTo="opacity-100 translate-y-0"
                        leave="ease-in duration-150"
                        leaveFrom="opacity-100 translate-y-0"
                        leaveTo="opacity-0 translate-y-2"
                    >
                        <DialogPanel className="flex h-screen min-h-0 w-screen max-w-none flex-col bg-white dark:bg-gray-950">
                            {children}
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </Dialog>
        </Transition>,
        document.body,
    );
}
