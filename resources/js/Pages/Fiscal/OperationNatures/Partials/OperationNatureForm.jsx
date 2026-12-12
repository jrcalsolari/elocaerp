import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import { operationNatureDirectionOptions, operationNaturePatternOptions } from '@/config/constants';
import { codedOptionLabel } from '@/config/formClasses';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

const PATTERN_OPTIONS = operationNaturePatternOptions;
const DIRECTION_OPTIONS = operationNatureDirectionOptions;

function withCurrentOption(options, current) {
    if (!current || options.some((option) => option.value === current)) {
        return options;
    }

    return [...options, { value: current, label: current }];
}

export default function OperationNatureForm({ taxGroups, cfopCodes = [], record = null, relationKey = 'operationNature', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        pattern: '',
        direction: '',
        tax_group_id: null,
        cfop_internal: '',
        cfop_interstate: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            pattern: record?.pattern ?? '',
            direction: record?.direction ?? '',
            tax_group_id: record?.tax_group_id ?? null,
            cfop_internal: record?.cfop_internal ?? '',
            cfop_interstate: record?.cfop_interstate ?? '',
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const patternOptions = useMemo(
        () => withCurrentOption(PATTERN_OPTIONS, form.data.pattern),
        [form.data.pattern],
    );
    const directionOptions = useMemo(
        () => withCurrentOption(DIRECTION_OPTIONS, form.data.direction),
        [form.data.direction],
    );

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('fiscal.operation-natures.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('fiscal.operation-natures.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id="operation-nature-form" onSubmit={submit} className="space-y-5">
            <FormSection
                title="Identificação"
                icon="tag"
                description="Nome, padrão operacional e grupo tributário usados na emissão."
                collapsible={false}
            >
                <FormGrid>
                    <FormField label="Nome" required span={6} error={getFieldError(form.errors, 'name')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                        />
                    </FormField>
                    <FormField label="Grupo tributário" span={6} error={getFieldError(form.errors, 'tax_group_id')}>
                        <EntityRelationField
                            relationKey="taxGroup"
                            value={form.data.tax_group_id ?? ''}
                            onChange={(val) => form.setData('tax_group_id', val || null)}
                            options={taxGroups}
                            allowEmpty
                            hasError={Boolean(getFieldError(form.errors, 'tax_group_id'))}
                        />
                    </FormField>
                    <FormField label="Padrão" span={6} error={getFieldError(form.errors, 'pattern')}>
                        <Select
                            value={form.data.pattern ?? ''}
                            onChange={(e) => form.setData('pattern', e.target.value)}
                            className="block w-full"
                            allowEmpty
                            emptyLabel="Selecione"
                            hasError={Boolean(getFieldError(form.errors, 'pattern'))}
                        >
                            {patternOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Direção" span={6} error={getFieldError(form.errors, 'direction')}>
                        <Select
                            value={form.data.direction ?? ''}
                            onChange={(e) => form.setData('direction', e.target.value)}
                            className="block w-full"
                            allowEmpty
                            emptyLabel="Selecione"
                            hasError={Boolean(getFieldError(form.errors, 'direction'))}
                        >
                            {directionOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                </FormGrid>
            </FormSection>

            <FormSection
                title="CFOP"
                icon="file-invoice"
                description="Códigos usados pelo motor fiscal conforme a UF de origem e destino."
                collapsible={false}
            >
                <FormAlert tone="info" className="mb-4">
                    CFOP interno vale para operação na mesma UF; o interestadual, quando a UF do destinatário é distinta.
                </FormAlert>
                <FormGrid>
                    <FormField label="CFOP interno (mesma UF)" span={6} error={getFieldError(form.errors, 'cfop_internal')}>
                        <Select
                            value={form.data.cfop_internal ?? ''}
                            onChange={(e) => form.setData('cfop_internal', e.target.value)}
                            className="block w-full"
                            allowEmpty
                            emptyLabel="Selecione"
                            hasError={Boolean(getFieldError(form.errors, 'cfop_internal'))}
                        >
                            {cfopCodes.map((item) => (
                                <option key={item.code} value={item.code}>
                                    {codedOptionLabel(item.code, item.description)}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="CFOP interestadual" span={6} error={getFieldError(form.errors, 'cfop_interstate')}>
                        <Select
                            value={form.data.cfop_interstate ?? ''}
                            onChange={(e) => form.setData('cfop_interstate', e.target.value)}
                            className="block w-full"
                            allowEmpty
                            emptyLabel="Selecione"
                            hasError={Boolean(getFieldError(form.errors, 'cfop_interstate'))}
                        >
                            {cfopCodes.map((item) => (
                                <option key={`inter-${item.code}`} value={item.code}>
                                    {codedOptionLabel(item.code, item.description)}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                </FormGrid>
            </FormSection>

            <ToggleGroup title="Situação" description="Naturezas inativas deixam de aparecer nas operações novas.">
                <ToggleOption
                    label="Ativo"
                    description="Disponível para seleção na emissão e no simulador."
                    checked={form.data.active}
                    onChange={(checked) => form.setData('active', checked)}
                />
            </ToggleGroup>

            <FormActions formId="operation-nature-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
