import FormActions from '@/Components/Form/FormActions';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import FormAlert from '@/Components/Form/FormAlert';
import FormCollectionPanel from '@/Components/Form/FormCollectionPanel';
import FormField from '@/Components/Form/FormField';
import FormGrid, { fieldSpanClass } from '@/Components/Form/FormGrid';
import FormModalLayout from '@/Layouts/FormModalLayout';
import FormSection from '@/Components/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import SecondaryButton from '@/Components/SecondaryButton';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import SimulatorForm from '@/Pages/Fiscal/Simulator/Partials/SimulatorForm';
import TaxGroupScopedRulesPanel from '@/Pages/Fiscal/TaxGroups/Partials/TaxGroupScopedRulesPanel';
import TaxGroupScopeFields from '@/Pages/Fiscal/TaxGroups/Partials/TaxGroupScopeFields';
import { codedOptionLabel, textareaClasses } from '@/config/formClasses';
import { firstErrorTab, getFieldError, scrollToFirstError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo, useState } from 'react';

function RuleField({ label, value, onChange, type = 'text', step, error }) {
    return (
        <div data-field-error={error ? 'true' : undefined}>
            <InputLabel value={label} />
            <TextInput type={type} step={step} className="mt-1 block w-full" value={value ?? ''} onChange={(e) => onChange(e.target.value)} hasError={Boolean(error)} />
            <InputError className="mt-1" message={error} />
        </div>
    );
}

function ruleOptionValue(option) {
    return String(option.code ?? option.value ?? '');
}

function ruleOptionLabel(option) {
    return codedOptionLabel(ruleOptionValue(option), option.description ?? option.label ?? '');
}

function withCurrentOption(options, value) {
    const normalized = (options ?? []).filter((option) => ruleOptionValue(option) !== '');

    if (!value || normalized.some((option) => ruleOptionValue(option) === String(value))) {
        return normalized;
    }

    return [...normalized, { code: value, description: 'Valor atual (fora da tabela oficial)' }];
}

function usesUnitRate(calculationType) {
    return calculationType === 'valor' || calculationType === 'quantidade';
}

function RuleSelect({ label, value, onChange, options = [], error }) {
    const resolved = withCurrentOption(options, value);
    const groups = resolved.reduce((acc, option) => {
        const group = option.group || '';
        acc[group] = acc[group] || [];
        acc[group].push(option);

        return acc;
    }, {});
    const groupKeys = Object.keys(groups);
    const hasGroups = groupKeys.some((group) => group !== '') && groupKeys.length > 1;

    return (
        <div data-field-error={error ? 'true' : undefined}>
            <InputLabel value={label} />
            <Select value={value ?? ''} onChange={(e) => onChange(e.target.value)} className="mt-1" hasError={Boolean(error)} allowEmpty>
                {hasGroups
                    ? groupKeys.map((group) => (
                        <optgroup key={group || 'outros'} label={group || 'Outros'}>
                            {groups[group].map((option) => (
                                <option key={ruleOptionValue(option)} value={ruleOptionValue(option)}>
                                    {ruleOptionLabel(option)}
                                </option>
                            ))}
                        </optgroup>
                    ))
                    : resolved.map((option) => (
                        <option key={ruleOptionValue(option)} value={ruleOptionValue(option)}>
                            {ruleOptionLabel(option)}
                        </option>
                    ))}
            </Select>
            <InputError className="mt-1" message={error} />
        </div>
    );
}

const TABS = [
    { id: 'dados', label: 'Dados', icon: 'file-lines' },
    { id: 'icms', label: 'ICMS', icon: 'landmark' },
    { id: 'ipi', label: 'IPI', icon: 'industry' },
    { id: 'pis', label: 'PIS', icon: 'coins' },
    { id: 'cofins', label: 'COFINS', icon: 'piggy-bank' },
    { id: 'ibs_cbs', label: 'IBS/CBS', icon: 'scale-balanced' },
    { id: 'estados', label: 'Estados', icon: 'map' },
];

function classTribOptionsForCst(classTribCodes, cstCode) {
    const filtered = (classTribCodes || []).filter((item) => {
        if (cstCode && String(item.cst_code) !== String(cstCode)) {
            return false;
        }

        return item.ind_nfse || item.ind_nfe || item.ind_nfce;
    });

    return filtered.map((item) => ({
        code: item.code,
        description: [
            item.description,
            item.ibs_reduction_percent ? `red. IBS ${item.ibs_reduction_percent}%` : null,
            item.cbs_reduction_percent ? `red. CBS ${item.cbs_reduction_percent}%` : null,
            item.ind_nfse ? 'NFS-e' : null,
            item.ind_nfe ? 'NF-e' : null,
            item.ind_nfce ? 'NFC-e' : null,
        ].filter(Boolean).join(' · '),
        ...item,
    }));
}

function icmsShowsRate(cst) {
    return cst && !['40', '41', '50', '300', '400'].includes(String(cst));
}

function icmsShowsSt(cst) {
    return ['10', '201', '202', '500', '60'].includes(String(cst));
}

function icmsShowsDeferral(cst) {
    return String(cst) === '51' || String(cst) === '900';
}

function pisCofinsShowsRate(cst) {
    return cst && !['04', '05', '06', '07', '08', '09', '49'].includes(String(cst));
}

function ruleBlockWithNatures(block) {
    return {
        ...(block ?? {}),
        operation_nature_ids: block?.operation_nature_ids ?? [],
    };
}

function rulesFormData(rules) {
    return {
        icms: ruleBlockWithNatures(rules?.icms),
        icms_scoped_rules: rules?.icms_scoped_rules ?? [],
        ipi: ruleBlockWithNatures(rules?.ipi),
        ipi_scoped_rules: rules?.ipi_scoped_rules ?? [],
        pis: ruleBlockWithNatures(rules?.pis),
        pis_scoped_rules: rules?.pis_scoped_rules ?? [],
        cofins: ruleBlockWithNatures(rules?.cofins),
        cofins_scoped_rules: rules?.cofins_scoped_rules ?? [],
        ibs_cbs: ruleBlockWithNatures(rules?.ibs_cbs),
        ibs_cbs_scoped_rules: rules?.ibs_cbs_scoped_rules ?? [],
        state_rules: rules?.state_rules ?? [],
    };
}

function formDataFrom(group, rules) {
    return {
        name: group?.name ?? '',
        description: group?.description ?? '',
        is_default: group?.is_default ?? false,
        active: group?.active ?? true,
        ...rulesFormData(rules),
    };
}

export default function TaxGroupRulesForm({
    taxGroup,
    record = null,
    rules,
    brazilianStates = [],
    taxSituationCodes = {},
    classTribCodes = [],
    taxGroups = [],
    operationNatures = [],
    branches = [],
    products = [],
    onCancel = null,
}) {
    const group = taxGroup ?? record;
    const isEdit = Boolean(group?.id);
    const formId = useId();
    const [activeTab, setActiveTab] = useState('dados');
    const [simulatorOpen, setSimulatorOpen] = useState(false);

    const form = useForm(formDataFrom(group, rules));

    const classTribOptions = useMemo(
        () => classTribOptionsForCst(classTribCodes, form.data.ibs_cbs?.tax_classification),
        [classTribCodes, form.data.ibs_cbs?.tax_classification],
    );

    const classTribRegOptions = useMemo(
        () => classTribOptionsForCst(classTribCodes, form.data.ibs_cbs?.cst_reg),
        [classTribCodes, form.data.ibs_cbs?.cst_reg],
    );

    const selectedClassTrib = useMemo(
        () => (classTribCodes || []).find((item) => String(item.code) === String(form.data.ibs_cbs?.class_trib_code)),
        [classTribCodes, form.data.ibs_cbs?.class_trib_code],
    );

    const ibsIndicators = selectedClassTrib?.indicators ?? {};

    const tabFieldMap = useMemo(() => ({
        dados: ['name', 'description', 'is_default', 'active'],
        icms: ['icms', 'icms_scoped_rules'],
        ipi: ['ipi', 'ipi_scoped_rules'],
        pis: ['pis', 'pis_scoped_rules'],
        cofins: ['cofins', 'cofins_scoped_rules'],
        ibs_cbs: ['ibs_cbs', 'ibs_cbs_scoped_rules'],
        estados: ['state_rules'],
    }), []);

    useEffect(() => {
        form.setData(formDataFrom(group, rules));
        form.clearErrors();
        setActiveTab('dados');
        setSimulatorOpen(false);
    }, [group?.id]);

    useEffect(() => {
        const tab = firstErrorTab(form.errors, tabFieldMap);
        if (tab) {
            setActiveTab(tab);
            scrollToFirstError();
        }
    }, [form.errors, tabFieldMap]);

    const setNested = (section, field, value) => {
        form.setData(section, { ...form.data[section], [field]: value });
    };

    const setGeneralNatureIds = (block, ids) => {
        form.setData(block, { ...form.data[block], operation_nature_ids: ids });
    };

    const handleCstChange = (cst) => {
        form.setData('ibs_cbs', {
            ...form.data.ibs_cbs,
            tax_classification: cst,
            cst_code: cst,
            class_trib_code: '',
        });
    };

    const handleClassTribChange = (code) => {
        const match = (classTribCodes || []).find((item) => String(item.code) === String(code));
        const next = {
            ...form.data.ibs_cbs,
            class_trib_code: code,
            ...(match?.cst_code ? { tax_classification: match.cst_code, cst_code: match.cst_code } : {}),
        };
        const ind = match?.indicators ?? {};
        if ((ind.ind_gTribRegular ?? 0) !== 1) {
            next.cst_reg = '';
            next.class_trib_reg = '';
        }
        if ((ind.ind_gCredPresOper ?? 0) !== 1) {
            next.c_cred_pres = '';
        }
        form.setData('ibs_cbs', next);
    };

    const updateStateRule = (index, field, value) => {
        const next = [...form.data.state_rules];
        next[index] = { ...next[index], [field]: value };
        form.setData('state_rules', next);
    };

    const addStateRule = () => {
        form.setData('state_rules', [
            ...form.data.state_rules,
            {
                state_code: '',
                branch_id: '',
                operation_nature_ids: [],
                cst: '',
                rate_percent: '',
                bc_reduction_percent: '',
            },
        ]);
    };

    const renderIcmsFields = (data, index, setField, errorPrefix) => (
        <div className="grid gap-4 sm:grid-cols-2">
            <RuleSelect label="CST/CSOSN" value={data.cst} onChange={(v) => setField('cst', v)} options={taxSituationCodes.icms} error={getFieldError(form.errors, `${errorPrefix}.cst`)} />
            {icmsShowsRate(data.cst) && (
                <>
                    <RuleField label="Redução BC (%)" value={data.bc_reduction_percent} onChange={(v) => setField('bc_reduction_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.bc_reduction_percent`)} />
                    <RuleField label="Alíquota ICMS interna (%)" value={data.rate_percent} onChange={(v) => setField('rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.rate_percent`)} />
                    <RuleField label="FCP (%)" value={data.fcp_rate} onChange={(v) => setField('fcp_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.fcp_rate`)} />
                    <RuleSelect label="BC DIFAL" value={data.difal_bc_mode ?? 'unica'} onChange={(v) => setField('difal_bc_mode', v)} options={[{ value: 'unica', label: 'Base única' }, { value: 'dupla', label: 'Base dupla' }]} error={getFieldError(form.errors, `${errorPrefix}.difal_bc_mode`)} />
                </>
            )}
            {icmsShowsDeferral(data.cst) && (
                <RuleField label="Diferimento (%)" value={data.deferral_percent} onChange={(v) => setField('deferral_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.deferral_percent`)} />
            )}
            {icmsShowsSt(data.cst) && (
                <>
                    <RuleField label="MVA ST (%)" value={data.st_mva_percent} onChange={(v) => setField('st_mva_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.st_mva_percent`)} />
                    <RuleField label="Alíquota ST (%)" value={data.st_rate} onChange={(v) => setField('st_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.st_rate`)} />
                    <RuleField label="FCP ST (%)" value={data.fcp_st_rate} onChange={(v) => setField('fcp_st_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `${errorPrefix}.fcp_st_rate`)} />
                </>
            )}
        </div>
    );

    const submit = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onCancel ?? undefined,
        };

        if (isEdit) {
            form.put(route('fiscal.tax-groups.update', group.id), options);
            return;
        }

        form.post(route('fiscal.tax-groups.store'), options);
    };

    return (
        <>
            <form id={formId} onSubmit={submit}>
                {Object.keys(form.errors).length > 0 && (
                    <FormAlert>Corrija os campos destacados abaixo.</FormAlert>
                )}

                <ModuleTabsShell tabs={TABS} activeTab={activeTab} onTabChange={setActiveTab}>
                    {activeTab === 'dados' && (
                        <FormSection title="Identificação" icon="file-lines" description="Nome, descrição e situação do grupo tributário." collapsible={false}>
                            <FormGrid>
                                <FormField label="Nome" htmlFor="tax-group-name" required span={12} error={getFieldError(form.errors, 'name')}>
                                    <TextInput
                                        id="tax-group-name"
                                        className="block w-full"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        hasError={Boolean(getFieldError(form.errors, 'name'))}
                                    />
                                </FormField>
                                <div className={fieldSpanClass(12)}>
                                    <ToggleGroup>
                                        <ToggleOption
                                            label="Padrão"
                                            description="Usar como grupo tributário padrão"
                                            checked={Boolean(form.data.is_default)}
                                            onChange={(checked) => form.setData('is_default', checked)}
                                        />
                                        <ToggleOption
                                            label="Ativo"
                                            description="Disponível para produtos e naturezas"
                                            checked={form.data.active !== false}
                                            onChange={(checked) => form.setData('active', checked)}
                                        />
                                    </ToggleGroup>
                                </div>
                                <FormField label="Descrição" htmlFor="tax-group-description" span={12} error={getFieldError(form.errors, 'description')}>
                                    <textarea
                                        id="tax-group-description"
                                        rows={4}
                                        value={form.data.description ?? ''}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                        className={`${textareaClasses} ${getFieldError(form.errors, 'description') ? 'border-red-500' : ''}`}
                                    />
                                </FormField>
                            </FormGrid>
                        </FormSection>
                    )}

                    {activeTab === 'icms' && (
                        <div className="space-y-6">
                            <div className="rounded-md border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-950/30 dark:text-blue-200">
                                A <strong>alíquota interestadual</strong> (7%/12% CONFAZ) é resolvida automaticamente pelo par <strong>UF filial emitente × UF cliente</strong> — catálogo central, não parametrizável por grupo.
                            </div>
                            <FormSection title="Regra geral (todas as filiais)" icon="percent" collapsible={false}>
                                <TaxGroupScopeFields
                                    mode="general"
                                    operationNatures={operationNatures}
                                    operationNatureIds={form.data.icms.operation_nature_ids}
                                    onNaturesChange={(ids) => setGeneralNatureIds('icms', ids)}
                                    naturesError={getFieldError(form.errors, 'icms.operation_nature_ids')}
                                />
                                <div className="grid gap-4 rounded-lg bg-white p-4 shadow sm:grid-cols-2 dark:bg-gray-900">
                                    {renderIcmsFields(form.data.icms, 0, (field, value) => setNested('icms', field, value), 'icms')}
                                </div>
                            </FormSection>
                            <TaxGroupScopedRulesPanel
                                items={form.data.icms_scoped_rules}
                                onChange={(items) => form.setData('icms_scoped_rules', items)}
                                branches={branches}
                                operationNatures={operationNatures}
                                errorsPrefix="icms_scoped_rules"
                                getFieldError={(path) => getFieldError(form.errors, path)}
                                emptyMessage="Adicione variações por filial emitente e natureza de operação."
                                renderFields={(item, index, setField) => renderIcmsFields(item, index, setField, `icms_scoped_rules.${index}`)}
                            />
                        </div>
                    )}

                    {activeTab === 'ipi' && (
                        <div className="space-y-6">
                            <FormSection title="Regra geral (todas as filiais)" icon="percent" collapsible={false}>
                                <TaxGroupScopeFields
                                    mode="general"
                                    operationNatures={operationNatures}
                                    operationNatureIds={form.data.ipi.operation_nature_ids}
                                    onNaturesChange={(ids) => setGeneralNatureIds('ipi', ids)}
                                    naturesError={getFieldError(form.errors, 'ipi.operation_nature_ids')}
                                />
                                <div className="grid gap-4 rounded-lg bg-white p-4 shadow sm:grid-cols-2 dark:bg-gray-900">
                                    <RuleSelect label="CST" value={form.data.ipi.cst} onChange={(v) => setNested('ipi', 'cst', v)} options={taxSituationCodes.ipi} error={getFieldError(form.errors, 'ipi.cst')} />
                                    <RuleField label="Código enquadramento" value={form.data.ipi.classification_code} onChange={(v) => setNested('ipi', 'classification_code', v)} error={getFieldError(form.errors, 'ipi.classification_code')} />
                                    <RuleSelect label="Tipo de cálculo" value={form.data.ipi.calculation_type} onChange={(v) => setNested('ipi', 'calculation_type', v)} options={taxSituationCodes.calculation_type} error={getFieldError(form.errors, 'ipi.calculation_type')} />
                                    {usesUnitRate(form.data.ipi.calculation_type) ? (
                                        <RuleField label="Valor por unidade (R$)" value={form.data.ipi.rate_amount} onChange={(v) => setNested('ipi', 'rate_amount', v)} type="number" step="0.0001" error={getFieldError(form.errors, 'ipi.rate_amount')} />
                                    ) : (
                                        <RuleField label="Alíquota (%)" value={form.data.ipi.rate_percent} onChange={(v) => setNested('ipi', 'rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, 'ipi.rate_percent')} />
                                    )}
                                </div>
                            </FormSection>
                            <TaxGroupScopedRulesPanel
                                items={form.data.ipi_scoped_rules}
                                onChange={(items) => form.setData('ipi_scoped_rules', items)}
                                branches={branches}
                                operationNatures={operationNatures}
                                errorsPrefix="ipi_scoped_rules"
                                getFieldError={(path) => getFieldError(form.errors, path)}
                                emptyMessage="Ex.: IPI 5% para uma filial e naturezas específicas."
                                renderFields={(item, index, setField) => (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <RuleSelect label="CST" value={item.cst} onChange={(v) => setField('cst', v)} options={taxSituationCodes.ipi} error={getFieldError(form.errors, `ipi_scoped_rules.${index}.cst`)} />
                                        <RuleField label="Código enquadramento" value={item.classification_code} onChange={(v) => setField('classification_code', v)} error={getFieldError(form.errors, `ipi_scoped_rules.${index}.classification_code`)} />
                                        <RuleSelect label="Tipo de cálculo" value={item.calculation_type} onChange={(v) => setField('calculation_type', v)} options={taxSituationCodes.calculation_type} error={getFieldError(form.errors, `ipi_scoped_rules.${index}.calculation_type`)} />
                                        {usesUnitRate(item.calculation_type) ? (
                                            <RuleField label="Valor por unidade (R$)" value={item.rate_amount} onChange={(v) => setField('rate_amount', v)} type="number" step="0.0001" error={getFieldError(form.errors, `ipi_scoped_rules.${index}.rate_amount`)} />
                                        ) : (
                                            <RuleField label="Alíquota (%)" value={item.rate_percent} onChange={(v) => setField('rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `ipi_scoped_rules.${index}.rate_percent`)} />
                                        )}
                                    </div>
                                )}
                            />
                        </div>
                    )}

                    {activeTab === 'pis' && (
                        <div className="space-y-6">
                            <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                Para <strong>locação de bens próprios</strong>, PIS/COFINS segue a filial (<code>rental_pis_mode</code>) — não estes campos.
                            </div>
                            <FormSection title="Regra geral (todas as filiais)" icon="percent" collapsible={false}>
                                <TaxGroupScopeFields
                                    mode="general"
                                    operationNatures={operationNatures}
                                    operationNatureIds={form.data.pis.operation_nature_ids}
                                    onNaturesChange={(ids) => setGeneralNatureIds('pis', ids)}
                                    naturesError={getFieldError(form.errors, 'pis.operation_nature_ids')}
                                />
                        <div className="grid gap-4 rounded-lg bg-white p-4 shadow sm:grid-cols-2 dark:bg-gray-900">
                            <RuleSelect label="CST" value={form.data.pis.cst} onChange={(v) => setNested('pis', 'cst', v)} options={taxSituationCodes.pis} error={getFieldError(form.errors, 'pis.cst')} />
                            {pisCofinsShowsRate(form.data.pis.cst) && (
                                <>
                                    <RuleSelect label="Tipo de cálculo" value={form.data.pis.calculation_type} onChange={(v) => setNested('pis', 'calculation_type', v)} options={taxSituationCodes.calculation_type} error={getFieldError(form.errors, 'pis.calculation_type')} />
                                    {usesUnitRate(form.data.pis.calculation_type) ? (
                                        <RuleField label="Valor por unidade (R$)" value={form.data.pis.rate_amount} onChange={(v) => setNested('pis', 'rate_amount', v)} type="number" step="0.0001" error={getFieldError(form.errors, 'pis.rate_amount')} />
                                    ) : (
                                        <RuleField label="Alíquota (%)" value={form.data.pis.rate_percent} onChange={(v) => setNested('pis', 'rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, 'pis.rate_percent')} />
                                    )}
                                </>
                            )}
                        </div>
                            </FormSection>
                            <TaxGroupScopedRulesPanel
                                items={form.data.pis_scoped_rules}
                                onChange={(items) => form.setData('pis_scoped_rules', items)}
                                branches={branches}
                                operationNatures={operationNatures}
                                errorsPrefix="pis_scoped_rules"
                                getFieldError={(path) => getFieldError(form.errors, path)}
                                renderFields={(item, index, setField) => (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <RuleSelect label="CST" value={item.cst} onChange={(v) => setField('cst', v)} options={taxSituationCodes.pis} error={getFieldError(form.errors, `pis_scoped_rules.${index}.cst`)} />
                                        {pisCofinsShowsRate(item.cst) && (
                                            <>
                                                <RuleSelect label="Tipo de cálculo" value={item.calculation_type} onChange={(v) => setField('calculation_type', v)} options={taxSituationCodes.calculation_type} error={getFieldError(form.errors, `pis_scoped_rules.${index}.calculation_type`)} />
                                                {usesUnitRate(item.calculation_type) ? (
                                                    <RuleField label="Valor por unidade (R$)" value={item.rate_amount} onChange={(v) => setField('rate_amount', v)} type="number" step="0.0001" error={getFieldError(form.errors, `pis_scoped_rules.${index}.rate_amount`)} />
                                                ) : (
                                                    <RuleField label="Alíquota (%)" value={item.rate_percent} onChange={(v) => setField('rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `pis_scoped_rules.${index}.rate_percent`)} />
                                                )}
                                            </>
                                        )}
                                    </div>
                                )}
                            />
                        </div>
                    )}

                    {activeTab === 'cofins' && (
                        <div className="space-y-6">
                            <FormSection title="Regra geral (todas as filiais)" icon="percent" collapsible={false}>
                                <TaxGroupScopeFields
                                    mode="general"
                                    operationNatures={operationNatures}
                                    operationNatureIds={form.data.cofins.operation_nature_ids}
                                    onNaturesChange={(ids) => setGeneralNatureIds('cofins', ids)}
                                    naturesError={getFieldError(form.errors, 'cofins.operation_nature_ids')}
                                />
                        <div className="grid gap-4 rounded-lg bg-white p-4 shadow sm:grid-cols-2 dark:bg-gray-900">
                            <RuleSelect label="CST" value={form.data.cofins.cst} onChange={(v) => setNested('cofins', 'cst', v)} options={taxSituationCodes.cofins} error={getFieldError(form.errors, 'cofins.cst')} />
                            {pisCofinsShowsRate(form.data.cofins.cst) && (
                                <>
                                    <RuleSelect label="Tipo de cálculo" value={form.data.cofins.calculation_type} onChange={(v) => setNested('cofins', 'calculation_type', v)} options={taxSituationCodes.calculation_type} error={getFieldError(form.errors, 'cofins.calculation_type')} />
                                    {usesUnitRate(form.data.cofins.calculation_type) ? (
                                        <RuleField label="Valor por unidade (R$)" value={form.data.cofins.rate_amount} onChange={(v) => setNested('cofins', 'rate_amount', v)} type="number" step="0.0001" error={getFieldError(form.errors, 'cofins.rate_amount')} />
                                    ) : (
                                        <RuleField label="Alíquota (%)" value={form.data.cofins.rate_percent} onChange={(v) => setNested('cofins', 'rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, 'cofins.rate_percent')} />
                                    )}
                                </>
                            )}
                        </div>
                            </FormSection>
                            <TaxGroupScopedRulesPanel
                                items={form.data.cofins_scoped_rules}
                                onChange={(items) => form.setData('cofins_scoped_rules', items)}
                                branches={branches}
                                operationNatures={operationNatures}
                                errorsPrefix="cofins_scoped_rules"
                                getFieldError={(path) => getFieldError(form.errors, path)}
                                renderFields={(item, index, setField) => (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <RuleSelect label="CST" value={item.cst} onChange={(v) => setField('cst', v)} options={taxSituationCodes.cofins} error={getFieldError(form.errors, `cofins_scoped_rules.${index}.cst`)} />
                                        {pisCofinsShowsRate(item.cst) && (
                                            <>
                                                <RuleSelect label="Tipo de cálculo" value={item.calculation_type} onChange={(v) => setField('calculation_type', v)} options={taxSituationCodes.calculation_type} error={getFieldError(form.errors, `cofins_scoped_rules.${index}.calculation_type`)} />
                                                {usesUnitRate(item.calculation_type) ? (
                                                    <RuleField label="Valor por unidade (R$)" value={item.rate_amount} onChange={(v) => setField('rate_amount', v)} type="number" step="0.0001" error={getFieldError(form.errors, `cofins_scoped_rules.${index}.rate_amount`)} />
                                                ) : (
                                                    <RuleField label="Alíquota (%)" value={item.rate_percent} onChange={(v) => setField('rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `cofins_scoped_rules.${index}.rate_percent`)} />
                                                )}
                                            </>
                                        )}
                                    </div>
                                )}
                            />
                        </div>
                    )}

                    {activeTab === 'ibs_cbs' && (
                        <div className="space-y-4">
                            <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                O par <strong>CST + cClassTrib</strong> é obrigatório a partir de 2026 (RN-FAT-15). Seções obedecem indicadores SVRS (RN-FAT-17).
                            </div>
                            {selectedClassTrib && (
                                <div className="flex flex-wrap gap-2 text-xs">
                                    {selectedClassTrib.ind_nfse && <span className="rounded bg-blue-100 px-2 py-1 text-blue-800">NFS-e</span>}
                                    {selectedClassTrib.ind_nfe && <span className="rounded bg-green-100 px-2 py-1 text-green-800">NF-e</span>}
                                    {selectedClassTrib.ind_nfce && <span className="rounded bg-purple-100 px-2 py-1 text-purple-800">NFC-e</span>}
                                </div>
                            )}
                            <FormSection title="Regra geral (todas as filiais)" icon="percent" collapsible={false}>
                                <TaxGroupScopeFields
                                    mode="general"
                                    operationNatures={operationNatures}
                                    operationNatureIds={form.data.ibs_cbs.operation_nature_ids}
                                    onNaturesChange={(ids) => setGeneralNatureIds('ibs_cbs', ids)}
                                    naturesError={getFieldError(form.errors, 'ibs_cbs.operation_nature_ids')}
                                />
                            <div className="grid gap-4 rounded-lg bg-white p-4 shadow sm:grid-cols-2 dark:bg-gray-900">
                                <RuleSelect label="CST IBS/CBS" value={form.data.ibs_cbs.tax_classification} onChange={handleCstChange} options={taxSituationCodes.ibs_cbs} error={getFieldError(form.errors, 'ibs_cbs.tax_classification')} />
                                <RuleSelect label="Classificação tributária (cClassTrib)" value={form.data.ibs_cbs.class_trib_code} onChange={handleClassTribChange} options={classTribOptions} error={getFieldError(form.errors, 'ibs_cbs.class_trib_code')} />
                                {(ibsIndicators.ind_gTribRegular ?? 0) === 1 && (
                                    <>
                                        <RuleSelect label="CST regular (gTribRegular)" value={form.data.ibs_cbs.cst_reg} onChange={(v) => setNested('ibs_cbs', 'cst_reg', v)} options={taxSituationCodes.ibs_cbs} error={getFieldError(form.errors, 'ibs_cbs.cst_reg')} />
                                        <RuleSelect label="cClassTrib regular" value={form.data.ibs_cbs.class_trib_reg} onChange={(v) => setNested('ibs_cbs', 'class_trib_reg', v)} options={classTribRegOptions} error={getFieldError(form.errors, 'ibs_cbs.class_trib_reg')} />
                                    </>
                                )}
                                {(ibsIndicators.ind_gIBSCBS ?? 1) === 1 && (
                                    <>
                                        <RuleField label="CBS (% override)" value={form.data.ibs_cbs.cbs_rate} onChange={(v) => setNested('ibs_cbs', 'cbs_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, 'ibs_cbs.cbs_rate')} />
                                        <RuleField label="IBS Estadual (% override)" value={form.data.ibs_cbs.ibs_state_rate} onChange={(v) => setNested('ibs_cbs', 'ibs_state_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, 'ibs_cbs.ibs_state_rate')} />
                                        <RuleField label="IBS Municipal (% override)" value={form.data.ibs_cbs.ibs_municipal_rate} onChange={(v) => setNested('ibs_cbs', 'ibs_municipal_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, 'ibs_cbs.ibs_municipal_rate')} />
                                    </>
                                )}
                                {(ibsIndicators.ind_gRed ?? 0) === 1 && selectedClassTrib && (
                                    <div className="sm:col-span-2 rounded border p-3 text-sm">Redução oficial: IBS {selectedClassTrib.ibs_reduction_percent ?? 0}% · CBS {selectedClassTrib.cbs_reduction_percent ?? 0}%</div>
                                )}
                                {(ibsIndicators.ind_gCredPresOper ?? 0) === 1 && (
                                    <RuleField label="cCredPres" value={form.data.ibs_cbs.c_cred_pres} onChange={(v) => setNested('ibs_cbs', 'c_cred_pres', v)} error={getFieldError(form.errors, 'ibs_cbs.c_cred_pres')} />
                                )}
                                <RuleField label="IS (%)" value={form.data.ibs_cbs.is_rate} onChange={(v) => setNested('ibs_cbs', 'is_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, 'ibs_cbs.is_rate')} />
                            </div>
                            </FormSection>
                            <TaxGroupScopedRulesPanel
                                items={form.data.ibs_cbs_scoped_rules}
                                onChange={(items) => form.setData('ibs_cbs_scoped_rules', items)}
                                branches={branches}
                                operationNatures={operationNatures}
                                errorsPrefix="ibs_cbs_scoped_rules"
                                getFieldError={(path) => getFieldError(form.errors, path)}
                                emptyMessage="Configurações específicas de IBS/CBS/IS por filial ou natureza."
                                renderFields={(item, index, setField) => {
                                    const scopedClassOptions = classTribOptionsForCst(classTribCodes, item.tax_classification);

                                    return (
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <RuleSelect label="CST IBS/CBS" value={item.tax_classification} onChange={(v) => setField('tax_classification', v)} options={taxSituationCodes.ibs_cbs} error={getFieldError(form.errors, `ibs_cbs_scoped_rules.${index}.tax_classification`)} />
                                            <RuleSelect label="cClassTrib" value={item.class_trib_code} onChange={(v) => setField('class_trib_code', v)} options={scopedClassOptions} error={getFieldError(form.errors, `ibs_cbs_scoped_rules.${index}.class_trib_code`)} />
                                            <RuleField label="CBS (%)" value={item.cbs_rate} onChange={(v) => setField('cbs_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `ibs_cbs_scoped_rules.${index}.cbs_rate`)} />
                                            <RuleField label="IBS UF (%)" value={item.ibs_state_rate} onChange={(v) => setField('ibs_state_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `ibs_cbs_scoped_rules.${index}.ibs_state_rate`)} />
                                            <RuleField label="IS (%)" value={item.is_rate} onChange={(v) => setField('is_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `ibs_cbs_scoped_rules.${index}.is_rate`)} />
                                        </div>
                                    );
                                }}
                            />
                        </div>
                    )}

                    {activeTab === 'estados' && (
                        <FormCollectionPanel
                            items={form.data.state_rules}
                            emptyIcon="map"
                            emptyTitle="Nenhuma regra por UF cadastrada"
                            emptyMessage="Obrigatório para venda interestadual de mercadoria: alíquota interna do UF destino."
                            addLabel="Adicionar UF"
                            onAdd={addStateRule}
                        >
                            {form.data.state_rules.map((rule, index) => (
                                <div key={index} className="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                    <TaxGroupScopeFields
                                        mode="scoped"
                                        branches={branches}
                                        operationNatures={operationNatures}
                                        branchId={rule.branch_id ?? ''}
                                        operationNatureIds={rule.operation_nature_ids ?? []}
                                        onBranchChange={(branchId) => updateStateRule(index, 'branch_id', branchId)}
                                        onNaturesChange={(ids) => updateStateRule(index, 'operation_nature_ids', ids)}
                                        branchError={getFieldError(form.errors, `state_rules.${index}.branch_id`)}
                                        naturesError={getFieldError(form.errors, `state_rules.${index}.operation_nature_ids`)}
                                    />
                                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    <div>
                                        <InputLabel value="UF" />
                                        <Select value={rule.state_code} onChange={(e) => updateStateRule(index, 'state_code', e.target.value)} className="mt-1" allowEmpty required>
                                            {brazilianStates.map((s) => (
                                                <option key={s.code} value={s.code}>{codedOptionLabel(s.code, s.label)}</option>
                                            ))}
                                        </Select>
                                    </div>
                                    <RuleSelect label="CST" value={rule.cst} onChange={(v) => updateStateRule(index, 'cst', v)} options={taxSituationCodes.icms} error={getFieldError(form.errors, `state_rules.${index}.cst`)} />
                                    <RuleField label="Alíquota interna (%)" value={rule.rate_percent} onChange={(v) => updateStateRule(index, 'rate_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.rate_percent`)} />
                                    <RuleField label="Redução BC (%)" value={rule.bc_reduction_percent} onChange={(v) => updateStateRule(index, 'bc_reduction_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.bc_reduction_percent`)} />
                                    <RuleSelect label="BC DIFAL" value={rule.difal_bc_mode ?? 'unica'} onChange={(v) => updateStateRule(index, 'difal_bc_mode', v)} options={[{ code: 'unica', description: 'Base única' }, { code: 'dupla', description: 'Base dupla' }]} error={getFieldError(form.errors, `state_rules.${index}.difal_bc_mode`)} />
                                    <RuleField label="Diferimento (%)" value={rule.deferral_percent} onChange={(v) => updateStateRule(index, 'deferral_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.deferral_percent`)} />
                                    <RuleField label="FCP (%)" value={rule.fcp_rate} onChange={(v) => updateStateRule(index, 'fcp_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.fcp_rate`)} />
                                    <RuleField label="MVA ST (%)" value={rule.st_mva_percent} onChange={(v) => updateStateRule(index, 'st_mva_percent', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.st_mva_percent`)} />
                                    <RuleField label="Alíquota ST (%)" value={rule.st_rate} onChange={(v) => updateStateRule(index, 'st_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.st_rate`)} />
                                    <RuleField label="FCP ST (%)" value={rule.fcp_st_rate} onChange={(v) => updateStateRule(index, 'fcp_st_rate', v)} type="number" step="0.01" error={getFieldError(form.errors, `state_rules.${index}.fcp_st_rate`)} />
                                    </div>
                                </div>
                            ))}
                        </FormCollectionPanel>
                    )}
                </ModuleTabsShell>

                <FormActions formId={formId} processing={form.processing} onCancel={onCancel} submitLabel="Salvar">
                    <SecondaryButton type="button" onClick={() => setSimulatorOpen(true)}>
                        Simulador fiscal
                    </SecondaryButton>
                </FormActions>
            </form>

            {simulatorOpen && (
                <FormModalLayout
                    title="Simulador fiscal"
                    subtitle={group?.name ? `Cálculo sobre o grupo ${group.name}` : 'Cálculo de tributos sobre um grupo'}
                    icon="calculator"
                    zIndex={300}
                    onClose={() => setSimulatorOpen(false)}
                    tourOverlay="show"
                >
                    <SimulatorForm
                        taxGroups={taxGroups.length ? taxGroups : (group?.id ? [group] : [])}
                        operationNatures={operationNatures}
                        branches={branches}
                        products={products}
                        brazilianStates={brazilianStates}
                        defaultTaxGroupId={group?.id}
                    />
                </FormModalLayout>
            )}
        </>
    );
}
