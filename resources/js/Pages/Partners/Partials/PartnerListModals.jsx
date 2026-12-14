import FormModalLayout from '@/Layouts/FormModalLayout';
import ModalLoadingState from '@/Components/ModalLoadingState';
import { PartnerCreateForm } from '@/Pages/Partners/Partials/PartnerCreateForm';
import { PartnerEditForm } from '@/Pages/Partners/Partials/PartnerEditForm';
import { PartnerShowPanel } from '@/Pages/Partners/Partials/PartnerShowPanel';
import { modalRecordReady, useStickyModalProps } from '@/hooks/useWorkspaceModal';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';

export default function PartnerListModals({
    modal,
    modalProps: incomingModalProps,
    partnerRole = null,
    onClose,
    onOpenModal,
    onSuccess,
    relationKey = null,
    zIndex = 200,
}) {
    // QA2-X-003: 422 no salvar não deixa o overlay preso em "Carregando dados...".
    const modalProps = useStickyModalProps(modal, incomingModalProps, 'partner');

    if (!modal?.type) {
        return null;
    }

    const { type } = modal;
    const singular = partnerRole?.labelSingular?.toLowerCase() ?? 'parceiro';
    const titles = {
        create: partnerRole ? resolveNewEntityLabel(partnerRole.labelSingular) : 'Novo parceiro',
        edit: partnerRole ? `Editar ${singular}` : 'Editar parceiro',
        show: partnerRole ? singular : 'Parceiro',
    };

    const ready = modalRecordReady(modal, modalProps, 'partner');

    if (!ready) {
        if (type === 'create') {
            return null;
        }

        return (
            <ModalLoadingState
                title={titles[type] ?? 'Carregando...'}
                onClose={onClose}
                zIndex={zIndex}
                tourOverlay={type}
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

    if (type === 'create') {
        return (
            <FormModalLayout title={titles.create} onClose={onClose} zIndex={zIndex} tourOverlay={type}>
                <PartnerCreateForm {...formProps} partnerRole={partnerRole} />
            </FormModalLayout>
        );
    }

    if (type === 'edit') {
        return (
            <FormModalLayout title={titles.edit} onClose={onClose} zIndex={zIndex} tourOverlay={type}>
                <PartnerEditForm {...formProps} partnerRole={partnerRole} />
            </FormModalLayout>
        );
    }

    if (type === 'show') {
        return (
            <FormModalLayout onClose={onClose} zIndex={zIndex} tourOverlay={type}>
                <PartnerShowPanel
                    {...modalProps}
                    onEdit={(id) => onOpenModal('edit', id)}
                    onOpenPartner={(id) => onOpenModal('show', id)}
                />
            </FormModalLayout>
        );
    }

    return null;
}
