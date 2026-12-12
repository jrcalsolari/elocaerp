import FormActions from '@/Components/Form/FormActions';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { codedOptionLabel } from '@/config/formClasses';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

const EXIGIBILIDADE_ISS = [
    { value: '1', label: '1 - Exigível' },
    { value: '2', label: '2 - Não incidência' },
    { value: '3', label: '3 - Isenção' },
    { value: '4', label: '4 - Exportação' },
    { value: '5', label: '5 - Imunidade' },
    { value: '6', label: '6 - Suspensa judicial' },
    { value: '7', label: '7 - Suspensa administrativa' },
];

export default function ServiceActivityForm({ record = null, nbsCodes = [], relationKey = 'serviceActivity', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        service_code: '',
        description: '',
        iss_rate: '',
        iss_exigibility: '1',
        tp_imunidade: '',
        n_processo: '',
        incidence_ibge: '',
        taxation_code: '',
        nbs_code: '',
        pis_rate: '',
        cofins_rate: '',
        csll_rate: '',
        ir_rate: '',
        inss_rate: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            service_code: record?.service_code ?? '',
            description: record?.description ?? '',
            iss_rate: record?.iss_rate ?? '',
            iss_exigibility: record?.iss_exigibility ?? '1',
            tp_imunidade: record?.tp_imunidade ?? '',
            n_processo: record?.n_processo ?? '',
            incidence_ibge: record?.incidence_ibge ?? '',
            taxation_code: record?.taxation_code ?? '',
            nbs_code: record?.nbs_code ?? '',
            pis_rate: record?.pis_rate ?? '',
            cofins_rate: record?.cofins_rate ?? '',
            csll_rate: record?.csll_rate ?? '',
            ir_rate: record?.ir_rate ?? '',
            inss_rate: record?.inss_rate ?? '',
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('fiscal.service-activities.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('fiscal.service-activities.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id="service-activity-form" onSubmit={submit} className="space-y-4">
            <FormField label="Código LC 116" error={getFieldError(form.errors, 'service_code')}>
                <TextInput className="block w-full" value={form.data.service_code} onChange={(e) => form.setData('service_code', e.target.value)} />
            </FormField>
            <FormField label="Descrição" required error={getFieldError(form.errors, 'description')}>
                <TextInput
                    className="block w-full"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'description'))}
                />
            </FormField>
            <FormField label="Alíquota ISS (%)" error={getFieldError(form.errors, 'iss_rate')}>
                <TextInput type="number" step="0.01" min="0" max="100" className="block w-full" value={form.data.iss_rate} onChange={(e) => form.setData('iss_rate', e.target.value)} />
            </FormField>
            <FormField label="Exigibilidade ISS (exigISSQN)" error={getFieldError(form.errors, 'iss_exigibility')}>
                <Select value={form.data.iss_exigibility} onChange={(e) => form.setData('iss_exigibility', e.target.value)} className="block w-full">
                    {EXIGIBILIDADE_ISS.map((opt) => (
                        <option key={opt.value} value={opt.value}>{opt.label}</option>
                    ))}
                </Select>
            </FormField>
            <FormField label="IBGE incidência (cLocPrestacao)" error={getFieldError(form.errors, 'incidence_ibge')}>
                <TextInput className="block w-full" value={form.data.incidence_ibge} onChange={(e) => form.setData('incidence_ibge', e.target.value)} />
            </FormField>
            <FormField label="Código tributação municipal (cTribMun)" error={getFieldError(form.errors, 'taxation_code')}>
                <TextInput className="block w-full" value={form.data.taxation_code} onChange={(e) => form.setData('taxation_code', e.target.value)} />
            </FormField>
            <FormField label="NBS (cNBS)" error={getFieldError(form.errors, 'nbs_code')}>
                <Select className="block w-full" value={form.data.nbs_code} onChange={(e) => form.setData('nbs_code', e.target.value)} allowEmpty emptyLabel="Selecione">
                    {nbsCodes.map((item) => (
                        <option key={item.code} value={item.code}>{codedOptionLabel(item.code, item.description)}</option>
                    ))}
                </Select>
            </FormField>
            {form.data.iss_exigibility === '5' && (
                <FormField label="Tipo imunidade (tpImunidade)" error={getFieldError(form.errors, 'tp_imunidade')}>
                    <TextInput className="block w-full" value={form.data.tp_imunidade} onChange={(e) => form.setData('tp_imunidade', e.target.value)} />
                </FormField>
            )}
            {['6', '7'].includes(form.data.iss_exigibility) && (
                <FormField label="Nº processo (nProcesso)" error={getFieldError(form.errors, 'n_processo')}>
                    <TextInput className="block w-full" value={form.data.n_processo} onChange={(e) => form.setData('n_processo', e.target.value)} />
                </FormField>
            )}
            <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                Retenções federais (PIS/COFINS/CSLL/IR/INSS) vêm do catálogo central IN 1234 — não desta tela.
            </div>
            <ToggleSwitch
                label="Ativo"
                checked={Boolean(form.data.active)}
                onChange={(checked) => form.setData('active', checked)}
            />
            <FormActions formId="service-activity-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
