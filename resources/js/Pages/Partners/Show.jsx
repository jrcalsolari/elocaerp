import FormModalLayout from '@/Layouts/FormModalLayout';
import PartnerListAssistantButton from '@/Components/Ai/PartnerListAssistantButton';
import { PartnerShowPanel } from '@/Pages/Partners/Partials/PartnerShowPanel';
import { Head, router } from '@inertiajs/react';

/**
 * Página própria do parceiro (acesso direto pela URL): mesmo painel do overlay da listagem.
 */
export default function Show({
    partner,
    duplicates = [],
    activities = [],
    focusDuplicates = false,
    canManageFieldLocations = false,
}) {
    return (
        <>
            <Head title={partner.name} />
            <FormModalLayout
                title="Parceiro"
                icon="user"
                cancelHref={route('partners.index')}
                tourOverlay="show"
            >
                <PartnerShowPanel
                    partner={partner}
                    duplicates={duplicates}
                    activities={activities}
                    focusDuplicates={focusDuplicates}
                    canManageFieldLocations={canManageFieldLocations}
                    onEdit={(id) => router.visit(route('partners.edit', id))}
                    onOpenPartner={(id) => router.visit(route('partners.show', id))}
                />
            </FormModalLayout>
            <PartnerListAssistantButton
                recordId={partner.id}
                onReloadList={() => router.reload({ preserveScroll: true })}
            />
        </>
    );
}
