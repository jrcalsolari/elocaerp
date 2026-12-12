import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import FullscreenModal from '@/Components/FullscreenModal';
import { useWorkspaceTabScope } from '@/contexts/WorkspaceTabScopeContext';
import { createPortal } from 'react-dom';

/** Acima do FullscreenModal do Construtor de telas (z-220). */
const CONSTRUTOR_STUDIO_MODAL_Z_INDEX = 240;

function resolvePortalZIndex(requested) {
    if (typeof document === 'undefined') {
        return requested;
    }

    if (document.querySelector('[data-construtor-studio]')) {
        return Math.max(requested, CONSTRUTOR_STUDIO_MODAL_Z_INDEX);
    }

    return requested;
}

export default function Modal({
    children,
    show = false,
    maxWidth = '2xl',
    closeable = true,
    onClose = () => {},
    zIndex = 50,
    usePortal = false,
}) {
    const { isActive: tabIsActive, tabKey } = useWorkspaceTabScope();
    const visible = Boolean(show) && tabIsActive !== false;
    const construtorPageRoot = tabKey === 'construtor.index'
        || tabKey === 'construtor.studio.show'
        || (typeof tabKey === 'string' && tabKey.startsWith('construtor.page.'));
    const portalZIndex = usePortal ? resolvePortalZIndex(zIndex) : zIndex;

    const close = () => {
        if (closeable) {
            onClose();
        }
    };

    const maxWidthClass = {
        sm: 'sm:max-w-sm',
        md: 'sm:max-w-md',
        lg: 'sm:max-w-lg',
        xl: 'sm:max-w-xl',
        '2xl': 'sm:max-w-2xl',
        '4xl': 'sm:max-w-4xl',
        '5xl': 'sm:max-w-5xl',
        fullscreen: 'h-full w-full max-w-none rounded-none',
    }[maxWidth];

    if (maxWidth === 'fullscreen') {
        return (
            <FullscreenModal show={visible} onClose={onClose} closeable={closeable} zIndex={portalZIndex}>
                {children}
            </FullscreenModal>
        );
    }

    const dialog = (
        <Transition show={visible} leave="duration-200">
            <Dialog
                as="div"
                id={usePortal ? 'construtor-form-modal' : 'modal'}
                data-construtor-form-modal={usePortal && visible ? 'true' : undefined}
                {...(construtorPageRoot ? { 'data-construtor-page-root': '' } : {})}
                className="fixed inset-0 flex transform items-center overflow-y-auto px-4 py-6 transition-all sm:px-0"
                style={{ zIndex: portalZIndex }}
                onClose={close}
            >
                <TransitionChild
                    enter="ease-out duration-300"
                    enterFrom="opacity-0"
                    enterTo="opacity-100"
                    leave="ease-in duration-200"
                    leaveFrom="opacity-100"
                    leaveTo="opacity-0"
                >
                    <div className="absolute inset-0 bg-gray-500/75" />
                </TransitionChild>

                <TransitionChild
                    enter="ease-out duration-300"
                    enterFrom="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    enterTo="opacity-100 translate-y-0 sm:scale-100"
                    leave="ease-in duration-200"
                    leaveFrom="opacity-100 translate-y-0 sm:scale-100"
                    leaveTo="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                >
                    <DialogPanel
                        className={`relative mb-6 transform overflow-hidden rounded-lg bg-white shadow-xl transition-all dark:bg-gray-900 sm:mx-auto sm:w-full ${maxWidthClass}`}
                        onMouseDown={(event) => event.stopPropagation()}
                        onClick={(event) => event.stopPropagation()}
                    >
                        {children}
                    </DialogPanel>
                </TransitionChild>
            </Dialog>
        </Transition>
    );

    if (usePortal && typeof document !== 'undefined') {
        return createPortal(dialog, document.body);
    }

    return dialog;
}
