import FormModalLayout from '@/Layouts/FormModalLayout';
import ModalLoadingState from '@/Components/ModalLoadingState';
import RecordShowPanel from '@/Components/RecordShowPanel';
import RentalShowPanel from '@/Pages/Commercial/Documents/Partials/RentalShowPanel';
import SaleShowPanel from '@/Pages/Operation/Sales/Partials/SaleShowPanel';
import {
    maintenanceStatusLabels,
    maintenanceTypeLabels,
} from '@/config/constants';

function OriginPanel({ panel, props, onClose }) {
    switch (panel) {
        case 'sale':
            return <SaleShowPanel {...props} onClose={onClose} />;
        case 'rental':
            return <RentalShowPanel {...props} onClose={onClose} />;
        case 'service-order':
            return (
                <RecordShowPanel
                    title={props.record?.number || 'Ordem de serviço'}
                    eyebrow="O.S."
                    eyebrowIcon="screwdriver-wrench"
                    status={props.record?.status}
                    fields={[
                        {
                            label: 'Situação',
                            value: maintenanceStatusLabels[props.record?.status] ?? props.record?.status,
                        },
                        {
                            label: 'Tipo',
                            value: maintenanceTypeLabels[props.record?.type] ?? props.record?.type,
                        },
                        {
                            label: 'Bem',
                            value: props.record?.asset?.serial_number ?? props.record?.asset?.asset_tag,
                        },
                        { label: 'Descrição', value: props.record?.description, span: 2 },
                        { label: 'Observações', value: props.record?.notes, span: 2 },
                    ]}
                />
            );
        default:
            return <p className="text-sm text-gray-500">Visualização não disponível.</p>;
    }
}

export default function CommercialDocumentOriginModal({ state, onClose }) {
    if (!state) {
        return null;
    }

    if (state.loading) {
        return <ModalLoadingState title={state.title ?? 'Carregando documento...'} onClose={onClose} tourOverlay="show" />;
    }

    if (state.error) {
        return (
            <FormModalLayout title="Documento de origem" onClose={onClose} tourOverlay="show">
                <p className="text-sm text-red-600 dark:text-red-400">{state.error}</p>
            </FormModalLayout>
        );
    }

    return (
        <FormModalLayout title={state.title ?? 'Documento de origem'} onClose={onClose} tourOverlay="show">
            <OriginPanel panel={state.panel} props={state.props} onClose={onClose} />
        </FormModalLayout>
    );
}
