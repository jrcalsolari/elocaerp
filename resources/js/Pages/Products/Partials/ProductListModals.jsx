import FormModalLayout from '@/Layouts/FormModalLayout';
import ModalLoadingState from '@/Components/ModalLoadingState';
import { ProductCreateForm } from '@/Pages/Products/Partials/ProductCreateForm';
import { ProductEditForm } from '@/Pages/Products/Partials/ProductEditForm';
import { modalRecordReady, useStickyModalProps } from '@/hooks/useWorkspaceModal';

export default function ProductListModals({
    modal,
    modalProps: incomingModalProps,
    onClose,
    onSuccess,
    relationKey = null,
    createTitle = 'Novo produto',
    editTitle = 'Editar produto',
    zIndex = 200,
    assets = null,
    assetFilters = {},
    assetTqlSchema = null,
    assetFieldLabels = {},
    assetWarehouses = [],
    assetBranches = [],
    assetTypes = [],
    assetRequiredFields = [],
    assetCustomFieldDefinitions = [],
    assetStatusCatalog = [],
    assetModalProps = null,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    pageRelatedTabProps = {},
    relatedModalProps = null,
    assetRelatedTabs = [],
    assetInitialTab = null,
}) {
    // QA2-X-003: 422 no salvar não deixa o overlay preso em "Carregando dados...".
    const modalProps = useStickyModalProps(modal, incomingModalProps, 'product');

    if (!modal?.type) {
        return null;
    }

    const ready = modalRecordReady(modal, modalProps, 'product');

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
    const {
        errors: _pageErrors,
        ...relatedPageProps
    } = pageRelatedTabProps ?? {};
    const formProps = {
        ...relatedPageProps,
        ...modalProps,
        relationKey,
        onCancel: onClose,
        onSuccess: handleSuccess,
        relatedModalProps: modalProps?.relatedModalProps ?? relatedModalProps,
        assetRelatedTabs,
        assetInitialTab,
        assets,
        assetFilters,
        assetTqlSchema,
        assetFieldLabels,
        assetWarehouses,
        assetBranches,
        assetTypes,
        assetRequiredFields,
        assetCustomFieldDefinitions,
        assetStatusCatalog,
        assetModalProps,
        productLabels,
        printConfigs,
        labelFieldCatalog,
        assetListReloadExtras: modal?.type === 'edit' && modalProps?.product?.id
            ? { _modal: 'edit', _record: modalProps.product.id }
            : {},
    };

    if (modal.type === 'create') {
        return (
            <FormModalLayout title={createTitle} onClose={onClose} zIndex={zIndex} tourOverlay="create">
                <ProductCreateForm {...formProps} />
            </FormModalLayout>
        );
    }

    if (modal.type === 'edit') {
        return (
            <FormModalLayout title={editTitle} onClose={onClose} zIndex={zIndex} tourOverlay="edit">
                <ProductEditForm {...formProps} />
            </FormModalLayout>
        );
    }

    return null;
}
