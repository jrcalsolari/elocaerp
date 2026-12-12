import FormModalLayout from '@/Layouts/FormModalLayout';
import SimulatorForm from '@/Pages/Fiscal/Simulator/Partials/SimulatorForm';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { Head } from '@inertiajs/react';

export default function Index({
    taxGroups,
    operationNatures,
    products,
    brazilianStates,
    branches = [],
    defaultTaxGroupId = '',
    scenarios = [],
}) {
    return (
        <>
            <Head title="Simulador fiscal" />
            <FormModalLayout
                title="Simulador fiscal"
                subtitle="Calcule ICMS, IPI, PIS, COFINS e IBS/CBS sobre um valor base."
                icon="calculator"
                cancelHref={route('fiscal.tax-groups.index')}
            >
                <SimulatorForm
                    taxGroups={taxGroups}
                    operationNatures={operationNatures}
                    products={products}
                    brazilianStates={brazilianStates}
                    branches={branches}
                    defaultTaxGroupId={defaultTaxGroupId}
                    scenarios={scenarios}
                />
            </FormModalLayout>
            <SpecListAssistant
                route="fiscal.simulator.index"
                entityType="tax_group"
                title="Assistente fiscal"
                subtitle="Simule e compare impostos com o motor fiscal real"
                suggestions={['Quanto de imposto em uma locação de R$ 5.000 para SP?', 'Compare o grupo padrão com o Simples Nacional para R$ 10.000', 'Qual a diferença de imposto na remessa para MG?']}
                emptyHint="Descreva a operação (valor, grupo, UF de destino); eu simulo com o mesmo motor das notas e explico o resultado."
            />
        </>
    );
}
