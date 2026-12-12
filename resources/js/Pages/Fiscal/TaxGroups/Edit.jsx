import FormModalLayout from '@/Layouts/FormModalLayout';
import TaxGroupRulesForm from '@/Pages/Fiscal/TaxGroups/Partials/TaxGroupRulesForm';
import { Head } from '@inertiajs/react';

export default function Edit(props) {
    const taxGroup = props.taxGroup ?? props.record;

    return (
        <>
            <Head title={`Tributação — ${taxGroup?.name ?? ''}`} />
            <FormModalLayout
                title={taxGroup?.name ?? 'Editar tributação'}
                cancelHref={route('fiscal.tax-groups.index')}
                tourOverlay="edit"
            >
                <TaxGroupRulesForm {...props} />
            </FormModalLayout>
        </>
    );
}
