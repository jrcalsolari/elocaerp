import CustomFieldsPanel from '@/Components/CustomFieldsPanel';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormField from '@/Components/Form/FormField';
import FormGrid, { fieldSpanClass } from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import { textareaClasses } from '@/config/formClasses';
import InputLabel from '@/Components/InputLabel';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import TextInput from '@/Components/TextInput';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { useEffect, useId, useMemo, useState } from 'react';
import { firstErrorTab, getFieldError, scrollToFirstError } from '@/utils/formErrors';
import { formatMoney } from '@/utils/money';

const serviceTabs = [
    { id: 'dados', label: 'Dados', icon: 'box' },
    { id: 'detalhes', label: 'Detalhes', icon: 'circle-info' },
    { id: 'valores', label: 'Valores', icon: 'tags' },
    { id: 'fiscal', label: 'Fiscal', icon: 'percent' },
    { id: 'extras', label: 'Campos extras', icon: 'sliders' },
];

export default function ServiceForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
    submitLabel,
    cancelHref,
    onCancel,
    categories,
    productUnits = [],
    serviceActivities = [],
    statusDefinitions = [],
    customFieldDefinitions = [],
    onDelete,
    serviceId = null,
}) {
    const showEssentialCreate = useEssentialCreateMode(serviceId);
    const [activeTab, setActiveTab] = useState('dados');
    const formId = useId();

    const tabsForShell = useMemo(
        () => (showEssentialCreate ? serviceTabs.filter((tab) => tab.id === 'dados') : serviceTabs),
        [showEssentialCreate],
    );

    const finalCost = useMemo(() => {
        const base = Number(data.cost_price) || 0;
        const accessory = Number(data.accessory_cost) || 0;
        const other = Number(data.other_costs) || 0;
        return base + accessory + other;
    }, [data.cost_price, data.accessory_cost, data.other_costs]);

    const suggestedMargin = finalCost > 0 && data.sale_price
        ? (((Number(data.sale_price) - Number(finalCost)) / Number(finalCost)) * 100).toFixed(1)
        : null;

    const tabFieldMap = useMemo(() => ({
        dados: ['name', 'sku', 'unit', 'category_id'],
        detalhes: ['description'],
        valores: ['cost_price', 'sale_price', 'accessory_cost', 'other_costs'],
        fiscal: ['service_activity_id'],
        extras: ['custom_fields'],
    }), []);

    useEffect(() => {
        const tab = firstErrorTab(errors, tabFieldMap);
        if (tab) {
            setActiveTab(tabsForShell.some((item) => item.id === tab) ? tab : 'dados');
            scrollToFirstError();
        }
    }, [errors, tabFieldMap, tabsForShell]);

    useEffect(() => {
        if (!tabsForShell.some((tab) => tab.id === activeTab)) {
            setActiveTab(tabsForShell[0]?.id ?? 'dados');
        }
    }, [tabsForShell, activeTab]);

    const dadosPanel = (compact) => (
        <FormSection
            title={compact ? 'Serviço' : 'Identificação'}
            icon="box"
            description={compact
                ? 'Nome e unidade; categoria e demais abas no modo avançado.'
                : 'Nome, código e unidade do serviço.'}
            collapsible={false}
        >
            <FormGrid>
                <FormField label="Nome" htmlFor="name" required span={compact ? 8 : 7} error={getFieldError(errors, 'name')}>
                    <TextInput id="name" className="block w-full" value={data.name} onChange={(e) => setData('name', e.target.value)} hasError={Boolean(getFieldError(errors, 'name'))} />
                </FormField>
                {compact ? (
                    <FormField label="Unidade" htmlFor="unit" span={4} error={getFieldError(errors, 'unit')}>
                        <EntityRelationField
                            relationKey="productUnit"
                            id="unit"
                            value={data.unit ?? ''}
                            onChange={(val) => setData('unit', val)}
                            options={productUnits}
                            hasError={Boolean(getFieldError(errors, 'unit'))}
                        />
                    </FormField>
                ) : (
                    <>
                        <FormField label="Grupo / Categoria" htmlFor="category_id" span={5} error={getFieldError(errors, 'category_id')}>
                            <EntityRelationField
                                relationKey="productCategory"
                                id="category_id"
                                value={data.category_id ?? ''}
                                onChange={(val) => setData('category_id', val || null)}
                                options={categories}
                                hasError={Boolean(getFieldError(errors, 'category_id'))}
                                allowEmpty
                            />
                        </FormField>
                        <FormField label="Código" htmlFor="sku" span={4} error={getFieldError(errors, 'sku')}>
                            <TextInput id="sku" className="block w-full" value={data.sku} onChange={(e) => setData('sku', e.target.value)} hasError={Boolean(getFieldError(errors, 'sku'))} />
                        </FormField>
                        <FormField label="Unidade" htmlFor="unit" span={4} error={getFieldError(errors, 'unit')}>
                            <EntityRelationField
                                relationKey="productUnit"
                                id="unit"
                                value={data.unit ?? ''}
                                onChange={(val) => setData('unit', val)}
                                options={productUnits}
                                hasError={Boolean(getFieldError(errors, 'unit'))}
                            />
                        </FormField>
                    </>
                )}
            </FormGrid>
        </FormSection>
    );

    const detalhesPanel = (
        <FormSection title="Detalhes" icon="circle-info" tone="sky" description="Situação e descrição do serviço." collapsible={false}>
            <FormGrid>
                <FormField label="Situação" htmlFor="status" span={3}>
                    <Select id="status" value={data.status} onChange={(e) => setData('status', e.target.value)}>
                        {statusDefinitions.length > 0 ? (
                            statusDefinitions.map((s) => (
                                <option key={s.key} value={s.key}>{s.label}</option>
                            ))
                        ) : (
                            <>
                                <option value="active">Ativo</option>
                                <option value="inactive">Inativo</option>
                            </>
                        )}
                    </Select>
                </FormField>
                <FormField label="Comissão (%)" htmlFor="commission_percent" span={3} error={getFieldError(errors, 'commission_percent')}>
                    <TextInput id="commission_percent" type="number" step="0.01" className="block w-full" value={data.commission_percent ?? ''} onChange={(e) => setData('commission_percent', e.target.value)} hasError={Boolean(getFieldError(errors, 'commission_percent'))} />
                </FormField>
            </FormGrid>
            <FormGrid className="mt-4">
                <FormField label="Descrição" htmlFor="description" span={12} error={getFieldError(errors, 'description')}>
                    <textarea id="description" rows={4} value={data.description} onChange={(e) => setData('description', e.target.value)} className={`${textareaClasses} ${getFieldError(errors, 'description') ? 'border-red-500' : ''}`} />
                </FormField>
            </FormGrid>
        </FormSection>
    );

    const valoresPanel = (
        <FormSection title="Custos e venda" icon="tags" tone="amber" description="Formação de preço e margem." collapsible={false}>
            <FormGrid>
                <FormField label="Custo" htmlFor="cost_price" span={3} error={getFieldError(errors, 'cost_price')}>
                    <CurrencyInput id="cost_price" value={data.cost_price ?? ''} onChange={(e) => setData('cost_price', e.target.value)} hasError={Boolean(getFieldError(errors, 'cost_price'))} />
                </FormField>
                <FormField label="Despesas acessórias" htmlFor="accessory_cost" span={3} error={getFieldError(errors, 'accessory_cost')}>
                    <CurrencyInput id="accessory_cost" value={data.accessory_cost ?? ''} onChange={(e) => setData('accessory_cost', e.target.value)} hasError={Boolean(getFieldError(errors, 'accessory_cost'))} />
                </FormField>
                <FormField label="Outras despesas" htmlFor="other_costs" span={3} error={getFieldError(errors, 'other_costs')}>
                    <CurrencyInput id="other_costs" value={data.other_costs ?? ''} onChange={(e) => setData('other_costs', e.target.value)} hasError={Boolean(getFieldError(errors, 'other_costs'))} />
                </FormField>
                <div className={fieldSpanClass(3)}>
                    <div className="rounded-xl bg-gradient-to-br from-amber-50 to-orange-50 p-3 ring-1 ring-amber-100 dark:from-amber-950/40 dark:to-orange-950/30 dark:ring-amber-900">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">Custo final</p>
                        <p className="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">{formatMoney(finalCost)}</p>
                    </div>
                </div>
            </FormGrid>
            <FormGrid className="mt-4">
                <FormField label="Preço de venda" htmlFor="sale_price" span={3} error={getFieldError(errors, 'sale_price')}>
                    <CurrencyInput id="sale_price" value={data.sale_price ?? ''} onChange={(e) => setData('sale_price', e.target.value)} hasError={Boolean(getFieldError(errors, 'sale_price'))} />
                </FormField>
                {suggestedMargin && (
                    <div className={`${fieldSpanClass(9)} flex items-end pb-1`}>
                        <p className={`text-sm ${Number(suggestedMargin) >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'}`}>
                            Margem sobre custo final: <strong>{suggestedMargin}%</strong>
                        </p>
                    </div>
                )}
            </FormGrid>
        </FormSection>
    );

    const fiscalPanel = (
        <FormSection title="Fiscal" icon="percent" tone="rose" description="Dados para emissão de NFS-e." collapsible={false}>
            <div className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel htmlFor="service_activity_id" value="Atividade de serviço (NFS-e)" />
                        <div className="mt-1">
                            <EntityRelationField
                                relationKey="serviceActivity"
                                id="service_activity_id"
                                value={data.service_activity_id ?? ''}
                                onChange={(val) => setData('service_activity_id', val || null)}
                                options={serviceActivities}
                                allowEmpty
                            />
                        </div>
                    </div>
                    <ToggleSwitch
                        label="Construção civil"
                        description="Aplica retenções específicas da construção civil"
                        checked={Boolean(data.civil_construction)}
                        onChange={(checked) => setData('civil_construction', checked)}
                    />
                </div>
                <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                    ISS pode ser sobrescrito por serviço. Retenções federais (PIS/COFINS/CSLL/IR/INSS) vêm do catálogo IN 1234 — não desta tela.
                </div>
                <div className="grid gap-4 sm:grid-cols-3">
                    <div>
                        <InputLabel value="ISS % (override opcional)" />
                        <TextInput type="number" step="0.0001" className="mt-1 block w-full" value={data.iss_rate ?? ''} onChange={(e) => setData('iss_rate', e.target.value)} />
                    </div>
                </div>
            </div>
        </FormSection>
    );

    const extrasPanel = (
        <FormSection title="Campos extras" icon="sliders" tone="violet" description="Campos personalizados deste serviço." collapsible={false}>
            <CustomFieldsPanel
                definitions={customFieldDefinitions}
                values={data.custom_fields || {}}
                onChange={(values) => setData('custom_fields', values)}
                errors={errors}
            />
        </FormSection>
    );

    const advancedCreateFields = (
        <FormAdvancedSection description="Categoria, valores, fiscal e campos extras.">
            <div className="space-y-4">
                <FormGrid>
                    <FormField label="Grupo / Categoria" htmlFor="category_id" span={6} error={getFieldError(errors, 'category_id')}>
                        <EntityRelationField
                            relationKey="productCategory"
                            id="category_id"
                            value={data.category_id ?? ''}
                            onChange={(val) => setData('category_id', val || null)}
                            options={categories}
                            hasError={Boolean(getFieldError(errors, 'category_id'))}
                            allowEmpty
                        />
                    </FormField>
                    <FormField label="Código" htmlFor="sku" span={6} error={getFieldError(errors, 'sku')}>
                        <TextInput id="sku" className="block w-full" value={data.sku} onChange={(e) => setData('sku', e.target.value)} hasError={Boolean(getFieldError(errors, 'sku'))} />
                    </FormField>
                </FormGrid>
                {detalhesPanel}
                {valoresPanel}
                {fiscalPanel}
                {extrasPanel}
            </div>
        </FormAdvancedSection>
    );

    return (
        <form id={formId} onSubmit={onSubmit}>
            {Object.keys(errors).length > 0 && (
                <FormAlert>Corrija os campos destacados abaixo.</FormAlert>
            )}
            <ModuleTabsShell tabs={tabsForShell} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'dados' && (
                    showEssentialCreate ? (
                        <>
                            {dadosPanel(true)}
                            {advancedCreateFields}
                        </>
                    ) : dadosPanel(false)
                )}
                {activeTab === 'detalhes' && detalhesPanel}
                {activeTab === 'valores' && valoresPanel}
                {activeTab === 'fiscal' && fiscalPanel}
                {activeTab === 'extras' && extrasPanel}
            </ModuleTabsShell>

            <FormActions
                formId={formId}
                processing={processing}
                submitLabel={submitLabel}
                onCancel={onCancel}
                cancelHref={cancelHref}
            >
                {onDelete && (
                    <button type="button" onClick={onDelete} className="text-sm text-red-600 hover:text-red-800">
                        Excluir serviço
                    </button>
                )}
            </FormActions>
        </form>
    );
}

export function defaultServiceFormData(service = null) {
    return {
        sku: service?.sku ?? '',
        name: service?.name ?? '',
        description: service?.description ?? '',
        control_mode: 'service',
        category_id: service?.category_id ?? null,
        service_activity_id: service?.service_activity_id ?? null,
        status: service?.status ?? 'active',
        unit: service?.unit ?? 'UN',
        sale_price: service?.sale_price ?? '',
        cost_price: service?.cost_price ?? '',
        accessory_cost: service?.accessory_cost ?? '',
        other_costs: service?.other_costs ?? '',
        commission_percent: service?.commission_percent ?? '',
        is_service: true,
        tracks_stock: false,
        civil_construction: service?.civil_construction ?? false,
        iss_rate: service?.iss_rate ?? '',
        pis_rate: service?.pis_rate ?? '',
        cofins_rate: service?.cofins_rate ?? '',
        csll_rate: service?.csll_rate ?? '',
        ir_rate: service?.ir_rate ?? '',
        inss_rate: service?.inss_rate ?? '',
        custom_fields: service?.custom_fields ?? {},
    };
}
