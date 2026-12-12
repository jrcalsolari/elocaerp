import { ListModalOverlay } from '@/Components/ListModalOverlay';
import {
    resolveEntityRelationModal,
    resolveRelationModalTitle,
} from '@/config/entityRelationModals';
import LookupForm from '@/Pages/Settings/Lookup/Partials/LookupForm';
import ProductCategoryForm from '@/Pages/Settings/ProductCategories/Partials/ProductCategoryForm';
import PaymentMethodForm from '@/Pages/Settings/PaymentMethods/Partials/PaymentMethodForm';
import TaxGroupForm from '@/Pages/Fiscal/TaxGroups/Partials/TaxGroupForm';
import ServiceActivityForm from '@/Pages/Fiscal/ServiceActivities/Partials/ServiceActivityForm';
import OperationNatureForm from '@/Pages/Fiscal/OperationNatures/Partials/OperationNatureForm';
import NcmForm from '@/Pages/Fiscal/Ncms/Partials/NcmForm';
import BranchForm from '@/Pages/Branches/Partials/BranchForm';
import WarehouseForm from '@/Pages/Settings/Warehouses/Partials/WarehouseForm';
import ChartOfAccountForm from '@/Pages/Settings/ChartOfAccounts/Partials/ChartOfAccountForm';
import FinancialAccountForm from '@/Pages/Settings/FinancialAccounts/Partials/FinancialAccountForm';
import UserForm from '@/Pages/Settings/Users/Partials/UserForm';
import PartnerListModals from '@/Pages/Partners/Partials/PartnerListModals';
import ProductListModals from '@/Pages/Products/Partials/ProductListModals';
import ServiceListModals from '@/Pages/Services/Partials/ServiceListModals';
import { QuotationCreateForm } from '@/Pages/Commercial/Documents/Partials/QuotationCreateForm';
import { ShipmentCreateForm } from '@/Pages/Operation/Shipments/Partials/ShipmentCreateForm';
import { RentalReturnCreateForm } from '@/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm';
import { InspectionCreateForm } from '@/Pages/Operation/Inspections/Partials/InspectionForm';
import { FinancialTitleCreateForm } from '@/Pages/Financial/Titles/Partials/FinancialTitleCreateForm';

function prepareModalProps(relationKey, modalType, payload) {
    const props = { ...payload.props };

    if (modalType === 'edit') {
        if (['partner', 'client', 'carrier', 'supplierPartner', 'representative'].includes(relationKey)) {
            props.partner = props.partner ?? props.record;
        } else if (relationKey === 'product') {
            props.product = props.product ?? props.record;
            props.productId = props.product?.id ?? props.record?.id;
        } else if (relationKey === 'serviceProduct') {
            props.service = props.service ?? props.record;
        }
    }

    return props;
}

function renderListOverlayForm(relationKey, modalType, props, handlers) {
    const { onClose, onSuccess, relationKey: rk } = handlers;
    const common = { ...props, relationKey: rk, onCancel: onClose, onSuccess };

    switch (relationKey) {
        case 'paymentMethod':
            return <PaymentMethodForm {...common} record={props.record} />;
        case 'productCategory':
            return <ProductCategoryForm {...common} record={props.record} />;
        case 'taxGroup':
            return (
                <TaxGroupForm
                    record={modalType === 'edit' ? props.record : null}
                    onCancel={onClose}
                    onSuccess={onSuccess}
                    relationKey={rk}
                />
            );
        case 'serviceActivity':
            return (
                <ServiceActivityForm
                    record={modalType === 'edit' ? props.record : null}
                    nbsCodes={props.nbsCodes ?? []}
                    onCancel={onClose}
                    onSuccess={onSuccess}
                    relationKey={rk}
                />
            );
        case 'operationNature':
            return (
                <OperationNatureForm
                    record={modalType === 'edit' ? props.record : null}
                    taxGroups={props.taxGroups ?? []}
                    cfopCodes={props.cfopCodes ?? []}
                    onCancel={onClose}
                    onSuccess={onSuccess}
                    relationKey={rk}
                />
            );
        case 'ncm':
            return (
                <NcmForm
                    record={modalType === 'edit' ? props.record : null}
                    onCancel={onClose}
                    onSuccess={onSuccess}
                    relationKey={rk}
                />
            );
        case 'branch':
            return (
                <BranchForm
                    record={modalType === 'edit' ? props.record : null}
                    onCancel={onClose}
                    onSuccess={onSuccess}
                    relationKey={rk}
                />
            );
        case 'warehouse':
            return <WarehouseForm {...common} />;
        case 'chartOfAccount':
            return <ChartOfAccountForm {...common} />;
        case 'financialAccount':
            return <FinancialAccountForm {...common} record={props.record} />;
        case 'commercialResponsible':
            return <UserForm {...common} />;
        case 'commercialDocument':
            return <QuotationCreateForm {...common} />;
        case 'shipment':
            return <ShipmentCreateForm {...common} />;
        case 'returnEntry':
            return <RentalReturnCreateForm {...common} />;
        case 'inspection':
            return <InspectionCreateForm {...common} />;
        case 'financialTitle':
            return <FinancialTitleCreateForm {...common} />;
        default:
            return null;
    }
}

export default function EntityRelationModalRenderer({
    relationKey,
    modalType,
    payload,
    onClose,
    onSuccess,
    zIndex,
}) {
    const config = resolveEntityRelationModal(relationKey);
    const modalProps = prepareModalProps(relationKey, modalType, payload);
    const title = resolveRelationModalTitle(relationKey, modalType);
    const modal = {
        type: config.modalType ?? modalType,
        recordId:
            modalProps?.partner?.id
            ?? modalProps?.product?.id
            ?? modalProps?.service?.id
            ?? modalProps?.record?.id
            ?? null,
    };
    const handlers = { onClose, onSuccess, relationKey };

    if (config.type === 'partnerListModals') {
        return (
            <PartnerListModals
                modal={modal}
                modalProps={modalProps}
                partnerRole={config.partnerRole ?? null}
                onClose={onClose}
                onSuccess={onSuccess}
                relationKey={relationKey}
                zIndex={zIndex}
            />
        );
    }

    if (config.type === 'productListModals') {
        return (
            <ProductListModals
                modal={modal}
                modalProps={modalProps}
                onClose={onClose}
                onSuccess={onSuccess}
                relationKey={relationKey}
                createTitle={config.createTitle}
                editTitle={config.editTitle}
                zIndex={zIndex}
            />
        );
    }

    if (config.type === 'serviceListModals') {
        return (
            <ServiceListModals
                modal={modal}
                modalProps={modalProps}
                onClose={onClose}
                onSuccess={onSuccess}
                relationKey={relationKey}
                createTitle={config.createTitle}
                editTitle={config.editTitle}
                zIndex={zIndex}
            />
        );
    }

    if (config.type === 'lookup') {
        const lookupProps =
            modalType === 'create'
                ? modalProps
                : { ...modalProps, record: modalProps.record };

        return (
            <ListModalOverlay
                modal={modal}
                modalProps={lookupProps}
                when={modal.type}
                title={title}
                size="md"
                routeName={config.indexRouteName}
                onClose={onClose}
                zIndex={zIndex}
            >
                {(_, close) => (
                    <LookupForm
                        {...lookupProps}
                        relationKey={relationKey}
                        onCancel={close}
                        onSuccess={onSuccess}
                    />
                )}
            </ListModalOverlay>
        );
    }

    const size = config.size ?? 'auto';

    return (
        <ListModalOverlay
            modal={modal}
            modalProps={modalProps}
            when={modal.type}
            title={title}
            size={size}
            routeName={config.indexRouteName}
            onClose={onClose}
            zIndex={zIndex}
        >
            {(_, close) =>
                renderListOverlayForm(relationKey, modalType, modalProps, {
                    onClose: close,
                    onSuccess,
                    relationKey,
                })
            }
        </ListModalOverlay>
    );
}
