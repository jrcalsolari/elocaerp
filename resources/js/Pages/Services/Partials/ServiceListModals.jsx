import FormModalLayout from '@/Layouts/FormModalLayout';
import ModalLoadingState from '@/Components/ModalLoadingState';
import { ServiceCreateForm } from '@/Pages/Services/Partials/ServiceCreateForm';
import { ServiceEditForm } from '@/Pages/Services/Partials/ServiceEditForm';
import { modalRecordReady, useStickyModalProps } from '@/hooks/useWorkspaceModal';

export default function ServiceListModals({
    modal,
    modalProps: incomingModalProps,
    onClose,
    onSuccess,
    relationKey = null,
    createTitle = 'Novo serviço',
    editTitle = 'Editar serviço',
    zIndex = 200,
}) {
    // QA2-X-003: 422 no salvar não deixa o overlay preso em "Carregando dados...".
    const modalProps = useStickyModalProps(modal, incomingModalProps, 'service');

    if (!modal?.type) {
        return null;
    }

    const ready = modalRecordReady(modal, modalProps, 'service');

    if (!ready) {
        if (modal.type === 'create') {
            return null;
        }

        return (
            <ModalLoadingState
                title={modal.type === 'edit' ? editTitle : 'Carregando...'}
                onClose={onClose}
                zIndex={zIndex}
                tourOverlay={modal.type}
            />
        );
    }

    const handleSuccess = onSuccess ?? onClose;
    const formProps = {
        ...modalProps,
        relationKey,
        onCancel: onClose,
        onSuccess: handleSuccess,
    };

    if (modal.type === 'create') {
        return (
            <FormModalLayout title={createTitle} onClose={onClose} zIndex={zIndex} tourOverlay="create">
                <ServiceCreateForm {...formProps} />
            </FormModalLayout>
        );
    }

    if (modal.type === 'edit') {
        return (
            <FormModalLayout title={editTitle} onClose={onClose} zIndex={zIndex} tourOverlay="edit">
                <ServiceEditForm {...formProps} />
            </FormModalLayout>
        );
    }

    return null;
}
