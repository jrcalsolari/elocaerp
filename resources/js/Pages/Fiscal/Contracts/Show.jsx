import FormModalLayout from '@/Layouts/FormModalLayout';
import ContractShowPanel from '@/Pages/Fiscal/Contracts/Partials/ContractShowPanel';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import StatusBadge from '@/Components/StatusBadge';
import { commercialDocumentTypeLabels } from '@/config/constants';
import { Head } from '@inertiajs/react';

export default function Show({ contract, template, generatedStub, templates }) {
    return (
        <>
            <Head title={contract.number || `Contrato #${contract.id}`} />
            <FormModalLayout
                cancelHref={route('fiscal.contracts.index')}
                tourOverlay="show"
                header={
                    <div className="min-w-0 flex-1">
                        <h1 className="text-lg font-semibold text-gray-900 dark:text-gray-100 sm:text-xl">
                            {contract.number || `Contrato #${contract.id}`}
                        </h1>
                        <p className="mt-0.5 flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                            <span>{commercialDocumentTypeLabels[contract.type] ?? 'Contrato'}</span>
                            {contract.status && <StatusBadge entityType="rental" value={contract.status} />}
                        </p>
                    </div>
                }
            >
                <ContractShowPanel
                    contract={contract}
                    template={template}
                    generatedStub={generatedStub}
                    templates={templates}
                />
            </FormModalLayout>
            <CommercialDocumentListAssistant route="fiscal.contracts.show" recordId={contract.id} />
        </>
    );
}
