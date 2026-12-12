import FormModalLayout from '@/Layouts/FormModalLayout';
import TicketShowPanel from '@/Pages/Operation/Tickets/Partials/TicketShowPanel';
import StatusBadge from '@/Components/StatusBadge';
import { ticketStatusLabels, ticketStatusTones } from '@/config/constants';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { Head } from '@inertiajs/react';

export default function Show(props) {
    const { ticket } = props;

    return (
        <>
            <Head title={ticket?.number || 'Chamado'} />
            <FormModalLayout
                cancelHref={route('operation.tickets.index')}
                tourOverlay="show"
                header={
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-lg font-semibold text-gray-900 dark:text-gray-100 sm:text-xl">
                                {ticket?.number || 'Chamado'}
                            </h1>
                            {ticket?.status && (
                                <StatusBadge
                                    entityType="ticket"
                                    value={ticket.status}
                                    labels={ticketStatusLabels}
                                    tones={ticketStatusTones}
                                />
                            )}
                        </div>
                        <p className="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                            {ticket?.metadata?.subject ?? ticket?.branch?.name ?? 'Central de chamados'}
                        </p>
                    </div>
                }
            >
                <TicketShowPanel {...props} />
            </FormModalLayout>
            {ticket?.id && <CommercialDocumentListAssistant route="operation.tickets.show" recordId={ticket.id} />}
        </>
    );
}
