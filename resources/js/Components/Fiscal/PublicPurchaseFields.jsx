import FormField from '@/Components/Form/FormField';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import FormGrid from '@/Components/Form/FormGrid';
import TextInput from '@/Components/TextInput';

export default function PublicPurchaseFields({ data, setData, errors = {}, prefix = '' }) {
    const field = (key) => (prefix ? `${prefix}.${key}` : key);

    return (
        <div className="space-y-4">
            <div className="rounded-md border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-950/30 dark:text-blue-200">
                Obrigatório para tomador público (RN-FAT-44): informe <strong>empenho</strong> ou <strong>processo administrativo</strong>.
            </div>
            <FormGrid>
                <FormField label="Nº empenho" span={4} error={errors[field('commitment_number')]}>
                    <TextInput
                        className="block w-full"
                        value={data.commitment_number ?? ''}
                        onChange={(e) => setData('commitment_number', e.target.value)}
                    />
                </FormField>
                <FormField label="Nº processo público" span={4} error={errors[field('public_process_number')]}>
                    <TextInput
                        className="block w-full"
                        value={data.public_process_number ?? ''}
                        onChange={(e) => setData('public_process_number', e.target.value)}
                    />
                </FormField>
                <FormField label="Nº contrato público" span={4} error={errors[field('public_contract_number')]}>
                    <TextInput
                        className="block w-full"
                        value={data.public_contract_number ?? ''}
                        onChange={(e) => setData('public_contract_number', e.target.value)}
                    />
                </FormField>
                <FormField label="Pedido / ordem compra" span={4} error={errors[field('purchase_order_number')]}>
                    <TextInput
                        className="block w-full"
                        value={data.purchase_order_number ?? ''}
                        onChange={(e) => setData('purchase_order_number', e.target.value)}
                    />
                </FormField>
                <FormField label="CIB copropriedade (imóvel)" span={4} error={errors[field('coproperty_cib')]}>
                    <TextInput
                        className="block w-full"
                        value={data.coproperty_cib ?? ''}
                        onChange={(e) => setData('coproperty_cib', e.target.value)}
                    />
                </FormField>
            </FormGrid>
            <ToggleGroup>
                <ToggleOption
                    label="Cessão de mão de obra"
                    checked={Boolean(data.labor_assignment)}
                    onChange={(checked) => setData('labor_assignment', checked)}
                />
                <ToggleOption
                    label="Dispensa de licitação presencial"
                    description="Lei 14.133"
                    checked={Boolean(data.presencial_dispensa_licitacao)}
                    onChange={(checked) => setData('presencial_dispensa_licitacao', checked)}
                />
            </ToggleGroup>
        </div>
    );
}
