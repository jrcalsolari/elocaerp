import CompactFormModal from '@/Components/CompactFormModal';
import ModalLoadingState from '@/Components/ModalLoadingState';
import FormModalLayout from '@/Layouts/FormModalLayout';
import PrimaryButton from '@/Components/PrimaryButton';
import { ICONS } from '@/config/icons';
import { resolveModalSize } from '@/config/entityPresentation';
import {
    modalRecordReady,
    reloadModalProps,
    reloadListData,
    useStickyModalProps,
    useWorkspaceModal,
} from '@/hooks/useWorkspaceModal';
import { resolveTourOverlayKind } from '@/tours/context';

export {
    modalRecordReady,
    reloadModalProps,
    reloadListData,
    useStickyModalProps,
    useWorkspaceModal,
} from '@/hooks/useWorkspaceModal';

function ModalShell({ size, title, onClose, children, zIndex, tourOverlay, mainClassName }) {
    if (size === 'fullscreen') {
        return (
            <FormModalLayout
                title={title}
                onClose={onClose}
                zIndex={zIndex}
                tourOverlay={tourOverlay}
                mainClassName={mainClassName}
            >
                {children}
            </FormModalLayout>
        );
    }

    return (
        <CompactFormModal title={title} maxWidth={size} onClose={onClose} zIndex={zIndex} tourOverlay={tourOverlay}>
            {children}
        </CompactFormModal>
    );
}

export function ListModalOverlay({
    modal,
    modalProps: incomingModalProps,
    when = 'create',
    title,
    onClose,
    size = 'fullscreen',
    routeName = null,
    recordKey = 'record',
    zIndex,
    mainClassName,
    children,
}) {
    const types = Array.isArray(when) ? when : [when];
    const resolvedSize = size === 'auto' && routeName ? resolveModalSize(routeName) : size;
    const isThisModal = Boolean(modal && types.includes(modal.type));
    const modalProps = useStickyModalProps(isThisModal ? modal : null, incomingModalProps, recordKey);

    if (!isThisModal) {
        return null;
    }

    const ready = modalRecordReady(modal, modalProps, recordKey);
    const tourKind = resolveTourOverlayKind(modal.type, title);

    if (!ready) {
        if (modal.type === 'create') {
            return null;
        }

        return (
            <ModalLoadingState
                title={title ?? 'Carregando...'}
                onClose={onClose}
                zIndex={zIndex}
                tourOverlay={tourKind}
            />
        );
    }

    return (
        <ModalShell
            size={resolvedSize}
            title={title}
            onClose={onClose}
            zIndex={zIndex}
            tourOverlay={tourKind}
            mainClassName={mainClassName}
        >
            {typeof children === 'function' ? children(modalProps, onClose) : children}
        </ModalShell>
    );
}

export function ListCreateModalOverlay(props) {
    return <ListModalOverlay {...props} when="create" />;
}

export function ListEditModalOverlay({ when = 'edit', ...props }) {
    return <ListModalOverlay {...props} when={when} />;
}

export function ListModalOpenButton({ onClick, children, icon = ICONS.create }) {
    return (
        <PrimaryButton type="button" icon={icon} onClick={onClick}>
            {children}
        </PrimaryButton>
    );
}

export function useIndexWorkspaceModal(reloadData = null) {
    const workspaceModal = useWorkspaceModal();

    const openCreate = () => {
        workspaceModal.openModal('create');
        reloadModalProps({ _modal: 'create' }, reloadData ?? ['modalProps']);
    };

    const openModal = (type, recordId = null, options = {}) => {
        workspaceModal.openModal(type, recordId);

        // Modais de criação que usam documentFormProps já carregado — reload perderia estado local.
        if ((type === 'quotation' || type === 'rental') && recordId == null) {
            return;
        }

        if (options.skipReload) {
            return;
        }

        if (type === 'create') {
            reloadModalProps({ _modal: 'create' }, reloadData ?? ['modalProps']);
            return;
        }

        reloadModalProps({ _modal: type, _record: recordId }, reloadData ?? ['modalProps']);
    };

    return { ...workspaceModal, openCreate, openModal };
}

/** @deprecated use useIndexWorkspaceModal */
export function useIndexListModal() {
    const { openModal, closeModal, modal } = useWorkspaceModal();

    return {
        openModal: (type, recordId = null) => {
            openModal(type, recordId);
            if (type !== 'create') {
                reloadModalProps({ _modal: type, _record: recordId });
            } else {
                reloadModalProps({ _modal: 'create' });
            }
        },
        closeModal,
        modal,
    };
}
