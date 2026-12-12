import FormModalLayout from '@/Layouts/FormModalLayout';
import RecordShowPanel from '@/Components/RecordShowPanel';
import RentalShowPanel from '@/Pages/Commercial/Documents/Partials/RentalShowPanel';
import SaleShowPanel from '@/Pages/Operation/Sales/Partials/SaleShowPanel';
import QuotationShowPanel from '@/Pages/Commercial/Documents/Partials/QuotationShowPanel';
import TicketShowPanel from '@/Pages/Operation/Tickets/Partials/TicketShowPanel';
import InspectionShowPanel from '@/Pages/Operation/Inspections/Partials/InspectionShowPanel';
import FinancialTitleShowPanel from '@/Pages/Financial/Titles/Partials/FinancialTitleShowPanel';
import AssetShowPanel from '@/Pages/Assets/Partials/AssetShowPanel';
import { billingCycleStatusLabels, maintenanceStatusLabels, maintenanceTypeLabels, returnStatusLabels, shipmentStatusLabels } from '@/config/constants';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { useStatusCatalog } from '@/Components/StatusBadge';
import { router } from '@inertiajs/react';

const movementStatusLabels = { ...returnStatusLabels, ...shipmentStatusLabels };

function statusLabel(labels, value) {
    if (!value) {
        return '—';
    }

    return labels[value] ?? value;
}

function OperationalMovementShow({ record }) {
    const catalog = useStatusCatalog(record.type === 'rental_return' ? 'stock_return' : 'shipment');
    const labels = { ...movementStatusLabels, ...(catalog.labels ?? {}) };
    const fields = [
        { label: 'Situação', value: statusLabel(labels, record.status) },
        { label: 'Documento', value: record.origin_document?.number ?? record.document?.number ?? '—' },
        { label: 'Depósito', value: record.warehouse?.name ?? '—' },
        { label: 'Transportadora', value: record.carrier?.name ?? record.carrier_party?.partner?.name ?? '—' },
        { label: 'Previsto', value: formatDate(record.scheduled_date) },
        { label: 'Efetivado', value: formatDateTime(record.occurred_at) },
    ];

    return <RecordShowPanel title="Movimento operacional" eyebrow="Operação" eyebrowIcon="truck" status={statusLabel(labels, record.status)} fields={fields} />;
}

function BillingCycleShow({ cycle }) {
    const catalog = useStatusCatalog('billing_cycle');
    const labels = { ...billingCycleStatusLabels, ...(catalog.labels ?? {}) };
    const fields = [
        { label: 'Ciclo', value: cycle.cycle_number },
        { label: 'Locação', value: cycle.commercial_document?.number ?? '—' },
        {
            label: 'Período',
            value: `${formatDate(cycle.period_start)} — ${formatDate(cycle.period_end)}`,
        },
        { label: 'Vencimento', value: formatDate(cycle.due_date) },
        { label: 'Valor', value: formatMoney(cycle.amount) },
        { label: 'Situação', value: statusLabel(labels, cycle.status) },
    ];

    return <RecordShowPanel title={`Ciclo ${cycle.cycle_number ?? ''}`} eyebrow="Faturamento" eyebrowIcon="calendar-days" status={statusLabel(labels, cycle.status)} amount={formatMoney(cycle.amount)} amountLabel="Valor" fields={fields} />;
}

import FiscalDocumentShowPanel from '@/Pages/Fiscal/Documents/Partials/FiscalDocumentShowPanel';

function MaintenanceShow({ maintenance }) {
    const fields = [
        { label: 'Descrição', value: maintenance.description ?? '—' },
        { label: 'Tipo', value: statusLabel(maintenanceTypeLabels, maintenance.type) },
        { label: 'Situação', value: statusLabel(maintenanceStatusLabels, maintenance.status) },
        { label: 'Bem', value: maintenance.asset?.serial_number ?? '—' },
        { label: 'Custo', value: formatMoney(maintenance.cost) },
    ];

    return <RecordShowPanel title="Manutenção" eyebrow="Manutenção" eyebrowIcon="screwdriver-wrench" status={statusLabel(maintenanceStatusLabels, maintenance.status)} fields={fields} />;
}

export default function RelatedRecordShowModal({ relatedModalProps, onClose, zIndex = 280 }) {
    if (!relatedModalProps) {
        return null;
    }

    if (relatedModalProps.mode === 'navigate' && relatedModalProps.url) {
        router.visit(relatedModalProps.url);
        onClose?.();
        return null;
    }

    const panel = relatedModalProps.panel;
    const props = relatedModalProps.props ?? {};

    let content = null;

    switch (panel) {
        case 'rental':
            content = (
                <RentalShowPanel
                    rental={props.rental}
                    cancelAssessment={props.cancelAssessment}
                />
            );
            break;
        case 'sale':
            content = (
                <SaleShowPanel
                    sale={props.sale}
                    transitions={props.transitions}
                    hasFinancialPosting={props.hasFinancialPosting}
                    canCancel={props.canCancel}
                />
            );
            break;
        case 'quotation':
            content = (
                <QuotationShowPanel
                    quotation={props.quotation}
                    canEdit={props.canEdit}
                    canCancel={props.canCancel}
                    conversion={props.conversion}
                />
            );
            break;
        case 'ticket':
            content = <TicketShowPanel ticket={props.ticket} />;
            break;
        case 'financial_title':
            content = <FinancialTitleShowPanel title={props.title} />;
            break;
        case 'inspection':
            content = <InspectionShowPanel inspection={props.inspection} />;
            break;
        case 'asset':
            content = <AssetShowPanel record={props.record} product={props.product} />;
            break;
        case 'operational_movement':
            content = <OperationalMovementShow record={props.record} />;
            break;
        case 'billing_cycle':
            content = <BillingCycleShow cycle={props.cycle} />;
            break;
        case 'fiscal_document':
            content = <FiscalDocumentShowPanel fiscalDocument={props.document} />;
            break;
        case 'maintenance':
            content = <MaintenanceShow maintenance={props.maintenance} />;
            break;
        default:
            content = <RecordShowPanel title={relatedModalProps.title ?? 'Detalhe'} fields={[]} />;
    }

    return (
        <FormModalLayout title={relatedModalProps.title ?? 'Detalhe'} onClose={onClose} zIndex={zIndex} tourOverlay="show">
            {content}
        </FormModalLayout>
    );
}
