import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import CustomFieldsPanel from '@/Components/CustomFieldsPanel';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormCollectionPanel from '@/Components/Form/FormCollectionPanel';
import FormField from '@/Components/Form/FormField';
import FormGrid, { fieldSpanClass } from '@/Components/Form/FormGrid';
import FormRepeatableCard from '@/Components/Form/FormRepeatableCard';
import FormSection from '@/Components/FormSection';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import Select from '@/Components/Form/Select';
import { codedOptionLabel, textareaClasses } from '@/config/formClasses';
import InputLabel from '@/Components/InputLabel';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import RelatedRecordsTabSection from '@/Components/RelatedRecords/RelatedRecordsTabSection';
import AttachmentManager from '@/Components/AttachmentManager';
import TextInput from '@/Components/TextInput';
import ProductAssetsPanel from '@/Pages/Products/Partials/ProductAssetsPanel';
import {
    controlModeFromTrackStock,
    controlModeLabels,
    controlModeOptions,
    tracksStock,
} from '@/config/constants';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useCompanyModules } from '@/hooks/useCompanyModules';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { useEffect, useId, useMemo, useState } from 'react';
import { productToggleRules } from '@/hooks/useConditionalFields';
import { firstErrorTab, getFieldError, scrollToFirstError } from '@/utils/formErrors';
import { isRequired } from '@/utils/formRequired';
import { formatMoney } from '@/utils/money';

const emptyVariant = () => ({ sku: '', name: '', sale_price: '', active: true });
const emptySupplier = () => ({ partner_id: '', supplier_sku: '', cost_price: '', lead_time_days: '', is_primary: false });
const emptyBomItem = () => ({ component_product_id: '', quantity: 1, unit: 'UN' });

const productControlModeOptions = controlModeOptions.filter((opt) => opt.value !== 'service');

/** Modos de controle de bens individualizados (frota/ativos) — só para quem loca ou atende equipamentos. */
const ASSET_CONTROL_MODES = ['serialized', 'property'];
const ASSET_MODULES = ['rentals', 'service_orders', 'field'];
const FISCAL_MODULES = ['nfe', 'nfce', 'nfse'];
const MERCHANDISE_FISCAL_MODULES = ['nfe', 'nfce'];

function originOptionLabel(option) {
    return codedOptionLabel(option.code, option.description);
}

function originSelectOptions(options, currentValue) {
    const normalized = (options ?? []).filter((option) => String(option.code ?? '') !== '');

    if (!currentValue || normalized.some((option) => String(option.code) === String(currentValue))) {
        return normalized;
    }

    return [...normalized, { code: currentValue, description: 'Valor atual (fora da tabela oficial)' }];
}

export default function ProductForm({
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
    taxGroups,
    ncms = [],
    statusDefinitions = [],
    customFieldDefinitions = [],
    supplierPartners = [],
    componentProducts = [],
    attachments = [],
    productId = null,
    persistedControlMode = null,
    merchandiseOrigins = [],
    requiredFields = [],
    onDelete,
    initialTab = null,
    assets = null,
    assetFilters = {},
    assetTqlSchema = null,
    assetFieldLabels = {},
    assetWarehouses = [],
    assetBranches = [],
    assetTypes = [],
    assetRequiredFields = [],
    assetCustomFieldDefinitions = [],
    assetStatusCatalog = [],
    assetModalProps = null,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    assetListReloadExtras = {},
    relatedTabs = [],
    relatedModalProps = null,
    listReloadExtras = {},
    relatedReloadOnly = ['modalProps', 'relatedModalProps'],
    assetRelatedTabs = [],
    assetInitialTab = null,
    compactCreate = false,
    fieldCatalogFormProps = null,
    ...relatedTabProps
}) {
    const req = (field) => isRequired(field, requiredFields);
    const companyModules = useCompanyModules();
    const usesRentals = companyModules.has('rentals');
    const usesSales = companyModules.has('sales');
    const usesStock = companyModules.has('stock');
    const usesAssets = companyModules.has(ASSET_MODULES);
    const usesFiscal = companyModules.has(FISCAL_MODULES);
    const usesMerchandiseFiscal = companyModules.has(MERCHANDISE_FISCAL_MODULES);
    const usesPurchases = companyModules.has('purchases');
    const usesCommission = companyModules.has(['sales', 'rentals']);
    const usesField = companyModules.has('field');
    const controlModeSelectOptions = productControlModeOptions.filter(
        (opt) => usesAssets || !ASSET_CONTROL_MODES.includes(opt.value) || opt.value === data.control_mode,
    );
    const canManageFieldCatalog = Boolean(fieldCatalogFormProps?.canManage) && usesField;
    const showFieldCatalog = canManageFieldCatalog && data.tracks_stock !== false;
    const resolveInitialTab = () => {
        if (typeof window !== 'undefined') {
            const tabFromUrl = new URLSearchParams(window.location.search).get('tab');
            if (tabFromUrl) {
                return tabFromUrl;
            }
        }

        return initialTab || 'dados';
    };
    const [activeTab, setActiveTab] = useState(resolveInitialTab);
    const formId = useId();
    const showEssentialCreate = compactCreate && useEssentialCreateMode(productId);

    const productTabs = [
        { id: 'dados', label: 'Dados', icon: 'box' },
        { id: 'detalhes', label: 'Detalhes', icon: 'circle-info' },
        { id: 'valores', label: 'Valores', icon: 'tags' },
        { id: 'estoque', label: 'Estoque', icon: 'warehouse', visibleWhen: (formData) => usesStock && productToggleRules.showStockTab(formData) },
        { id: 'fotos', label: 'Fotos', icon: 'images' },
        { id: 'fiscal', label: 'Fiscal', icon: 'percent', visibleWhen: () => usesFiscal },
        { id: 'composicao', label: 'Composição', icon: 'cubes', visibleWhen: productToggleRules.showCompositionTab },
        { id: 'fornecedores', label: 'Fornecedores', icon: 'truck-field', visibleWhen: () => usesPurchases },
        {
            id: 'bens',
            label: 'Bens seriados',
            icon: 'barcode',
            visibleWhen: (formData) => Boolean(
                usesAssets
                && productId
                && persistedControlMode === 'serialized'
                && formData.control_mode === 'serialized'
                && formData.rental_enabled !== false,
            ),
        },
        { id: 'extras', label: 'Campos extras', icon: 'sliders' },
        {
            id: 'field_catalogo',
            label: 'Catálogo Field',
            icon: 'toolbox',
            visibleWhen: (formData) => canManageFieldCatalog && formData.tracks_stock !== false,
        },
    ];

    const relatedTabIds = useMemo(
        () => new Set((relatedTabs || []).map((tab) => tab.id)),
        [relatedTabs],
    );

    const tabs = useMemo(
        () => {
            const merged = mergeProductTabs(productTabs, relatedTabs, data, productId, persistedControlMode);

            if (compactCreate && !productId) {
                return merged.filter((tab) => ['dados', 'valores'].includes(tab.id));
            }

            return merged;
        },
        [compactCreate, data, productId, persistedControlMode, relatedTabs],
    );

    const tabsForShell = useMemo(() => {
        if (!showEssentialCreate) {
            return tabs;
        }

        return tabs.filter((tab) => tab.id === 'dados');
    }, [showEssentialCreate, tabs]);

    function filterProductTabs(tabList, formData) {
        return tabList.filter((tab) => {
            if (!tab.visibleWhen) return true;
            if (typeof tab.visibleWhen === 'function') return tab.visibleWhen(formData);
            return true;
        });
    }

    function mergeProductTabs(baseTabList, relatedTabList, formData, persistedId, savedControlMode) {
        const base = filterProductTabs(baseTabList, formData).map((tab) => ({
            ...tab,
            section: 'cadastro',
        }));

        if (!persistedId || !relatedTabList?.length) {
            return base;
        }

        const stockRelated = (d) => d.tracks_stock !== false && tracksStock(d.control_mode);
        const serializedRelated = () =>
            savedControlMode === 'serialized' && formData.control_mode === 'serialized';

        const visibility = {
            posicao: stockRelated,
            movimentacoes: stockRelated,
            manutencoes: serializedRelated,
            vistorias: serializedRelated,
            avarias: serializedRelated,
            substituicoes: serializedRelated,
        };

        const related = relatedTabList.filter((tab) => {
            const check = visibility[tab.id];
            return check ? check(formData) : true;
        }).map((tab) => ({ ...tab, section: 'historico' }));

        return [...base, ...related];
    }

    useEffect(() => {
        if (!initialTab) {
            return;
        }

        setActiveTab(initialTab);
    }, [initialTab]);

    useEffect(() => {
        if (!tabs.some((tab) => tab.id === activeTab)) {
            setActiveTab(tabs[0]?.id ?? 'dados');
        }
    }, [tabs, activeTab]);

    const handleTabChange = (tabId) => {
        setActiveTab(tabId);

        if (!relatedTabIds.has(tabId)) {
            return;
        }

        reloadListData(
            {
                ...listReloadExtras,
                tab: tabId,
                search: '',
                tql: '',
            },
            [
                ...relatedReloadOnly,
                `${tabId}Items`,
                `${tabId}Filters`,
                `${tabId}TqlSchema`,
                `${tabId}FieldLabels`,
                `${tabId}Show`,
                `${tabId}Profile`,
            ],
        );
    };

    const trackStock = data.tracks_stock !== false && tracksStock(data.control_mode);

    const setTrackStock = (value) => {
        setData('tracks_stock', value);
        setData('control_mode', controlModeFromTrackStock(value, data.control_mode));
    };

    const finalCost = useMemo(() => {
        const base = Number(data.cost_price) || 0;
        const accessory = Number(data.accessory_cost) || 0;
        const other = Number(data.other_costs) || 0;
        return base + accessory + other;
    }, [data.cost_price, data.accessory_cost, data.other_costs]);

    const updateVariant = (index, field, value) => {
        const variants = [...(data.variants || [])];
        variants[index] = { ...variants[index], [field]: value };
        setData('variants', variants);
    };

    const updateSupplier = (index, field, value) => {
        const suppliers = [...(data.suppliers || [])];
        suppliers[index] = { ...suppliers[index], [field]: value };
        setData('suppliers', suppliers);
    };

    const updateBomItem = (index, field, value) => {
        const bomItems = [...(data.bom_items || [])];
        bomItems[index] = { ...bomItems[index], [field]: value };
        setData('bom_items', bomItems);
    };

    const suggestedMargin = finalCost > 0 && data.sale_price
        ? (((Number(data.sale_price) - Number(finalCost)) / Number(finalCost)) * 100).toFixed(1)
        : null;

    const renderUnitSelect = (value, onChange, { id, hasError = false, allowEmpty = false } = {}) => (
        <EntityRelationField
            relationKey="productUnit"
            id={id}
            value={value ?? ''}
            onChange={onChange}
            options={productUnits}
            hasError={hasError}
            allowEmpty={allowEmpty}
        />
    );

    const tabFieldMap = useMemo(() => ({
        dados: ['name', 'sku', 'unit', 'control_mode', 'category_id', 'ncm_id', 'origin', 'default_tax_group_id'],
        detalhes: ['description', 'weight', 'height', 'width', 'length', 'variants'],
        valores: ['cost_price', 'sale_price', 'accessory_cost', 'other_costs'],
        fiscal: ['default_tax_group_id', 'ncm_id', 'origin'],
        extras: ['custom_fields'],
    }), []);

    useEffect(() => {
        const tab = firstErrorTab(errors, tabFieldMap);
        if (tab) {
            setActiveTab(tab);
            scrollToFirstError();
        }
    }, [errors, tabFieldMap]);

    useEffect(() => {
        if (!tabs.some((tab) => tab.id === activeTab)) {
            setActiveTab(tabs[0]?.id ?? 'dados');
        }
    }, [tabs, activeTab]);

    return (
        <form id={formId} onSubmit={onSubmit}>
            {Object.keys(errors).length > 0 && (
                <FormAlert>Corrija os campos destacados abaixo.</FormAlert>
            )}
            <ModuleTabsShell tabs={tabsForShell} activeTab={activeTab} onTabChange={handleTabChange}>
                {activeTab === 'dados' && (
                    showEssentialCreate ? (
                        <>
                            <FormSection title="Identificação" icon="box" description="Nome, categoria e código para começar." collapsible={false}>
                                <FormGrid>
                                    <FormField label="Nome" htmlFor="name" required={req('name')} span={7} error={getFieldError(errors, 'name')}>
                                        <TextInput id="name" className="block w-full" value={data.name} onChange={(e) => setData('name', e.target.value)} hasError={Boolean(getFieldError(errors, 'name'))} />
                                    </FormField>
                                    <FormField label="Grupo / Categoria" htmlFor="category_id" required={req('category_id')} span={5} error={getFieldError(errors, 'category_id')}>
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
                                    <FormField label="Código / SKU" htmlFor="sku" required={req('sku')} span={12} error={getFieldError(errors, 'sku')}>
                                        <TextInput id="sku" className="block w-full" value={data.sku} onChange={(e) => setData('sku', e.target.value)} hasError={Boolean(getFieldError(errors, 'sku'))} />
                                    </FormField>
                                </FormGrid>
                            </FormSection>
                            <FormAdvancedSection description="Unidades, modo de controle e opções avançadas.">
                                <FormGrid>
                                    <FormField label="EAN / GTIN" htmlFor="gtin" span={2} error={getFieldError(errors, 'gtin')}>
                                        <TextInput id="gtin" className="block w-full" value={data.gtin ?? ''} onChange={(e) => setData('gtin', e.target.value)} hasError={Boolean(getFieldError(errors, 'gtin'))} />
                                    </FormField>
                                    <FormField label="Unidade" htmlFor="unit" span={2} error={getFieldError(errors, 'unit')}>
                                        {renderUnitSelect(data.unit, (val) => setData('unit', val), {
                                            id: 'unit',
                                            hasError: Boolean(getFieldError(errors, 'unit')),
                                        })}
                                    </FormField>
                                    <FormField label="Unidade de venda" htmlFor="sale_unit" span={2} error={getFieldError(errors, 'sale_unit')}>
                                        {renderUnitSelect(data.sale_unit ?? '', (val) => setData('sale_unit', val), {
                                            id: 'sale_unit',
                                            hasError: Boolean(getFieldError(errors, 'sale_unit')),
                                            allowEmpty: true,
                                        })}
                                    </FormField>
                                    <FormField label="Fator conversão" htmlFor="unit_conversion_factor" span={1} error={getFieldError(errors, 'unit_conversion_factor')}>
                                        <TextInput id="unit_conversion_factor" type="number" step="0.000001" className="block w-full" value={data.unit_conversion_factor ?? ''} onChange={(e) => setData('unit_conversion_factor', e.target.value)} hasError={Boolean(getFieldError(errors, 'unit_conversion_factor'))} />
                                    </FormField>
                                    <FormField label="Modo de controle" htmlFor="control_mode" required={req('control_mode')} span={3} error={getFieldError(errors, 'control_mode')}>
                                        <Select id="control_mode" value={data.control_mode} onChange={(e) => setData('control_mode', e.target.value)} hasError={Boolean(getFieldError(errors, 'control_mode'))}>
                                            {controlModeSelectOptions.map((opt) => (
                                                <option key={opt.value} value={opt.value}>{opt.label}</option>
                                            ))}
                                        </Select>
                                    </FormField>
                                    <div className="col-span-12">
                                        <ToggleGroup title="Opções do produto" description="Defina como este produto se comporta no estoque e fiscal.">
                                            {usesRentals && <ToggleOption label="Disponível para locação" description="Frota seriada para locação" checked={data.rental_enabled !== false} onChange={(checked) => setData('rental_enabled', checked)} />}
                                            {usesSales && <ToggleOption label="Disponível para venda" description="Estoque quantitativo e/ou venda de bem da frota" checked={data.sale_enabled !== false} onChange={(checked) => setData('sale_enabled', checked)} />}
                                            {usesStock && <ToggleOption label="Movimenta estoque" description="Controla saldo em depósitos" checked={trackStock} onChange={setTrackStock} />}
                                            {usesFiscal && <ToggleOption label="Habilitar NF" description="Permite emissão de nota fiscal" checked={data.enable_nf !== false} onChange={(checked) => setData('enable_nf', checked)} />}
                                            <ToggleOption label="Possui variações" description="Grades de SKU/preço" checked={Boolean(data.has_variations)} onChange={(checked) => setData('has_variations', checked)} />
                                            <ToggleOption label="Possui composição (BOM)" description="Kit montado por outros produtos" checked={Boolean(data.has_composition)} onChange={(checked) => setData('has_composition', checked)} />
                                        </ToggleGroup>
                                    </div>
                                </FormGrid>
                            </FormAdvancedSection>
                            {usesMerchandiseFiscal && (data.sale_enabled !== false || Boolean(data.pdv_enabled)) && (
                                <FormSection title="Fiscal da venda" icon="percent" tone="rose" description="NCM, origem e grupo tributário são obrigatórios para vender este produto." collapsible={false}>
                                    <FormGrid>
                                        <FormField label="NCM" htmlFor="ncm_id" span={12} required error={getFieldError(errors, 'ncm_id')}>
                                            <EntityRelationField
                                                relationKey="ncm"
                                                id="ncm_id"
                                                value={data.ncm_id ?? ''}
                                                onChange={(val) => setData('ncm_id', val || null)}
                                                options={ncms}
                                                allowEmpty
                                                hasError={Boolean(getFieldError(errors, 'ncm_id'))}
                                            />
                                        </FormField>
                                        <FormField label="Origem mercadoria" htmlFor="origin" span={6} required error={getFieldError(errors, 'origin')}>
                                            <Select
                                                id="origin"
                                                className="min-w-0"
                                                value={data.origin ?? ''}
                                                onChange={(e) => setData('origin', e.target.value)}
                                                hasError={Boolean(getFieldError(errors, 'origin'))}
                                                allowEmpty
                                                emptyLabel="Selecione"
                                            >
                                                {originSelectOptions(merchandiseOrigins, data.origin).map((option) => (
                                                    <option key={option.code} value={option.code}>
                                                        {originOptionLabel(option)}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        <FormField label="Grupo tributário padrão" htmlFor="default_tax_group_id" span={6} required error={getFieldError(errors, 'default_tax_group_id')}>
                                            <EntityRelationField
                                                relationKey="taxGroup"
                                                id="default_tax_group_id"
                                                value={data.default_tax_group_id ?? ''}
                                                onChange={(val) => setData('default_tax_group_id', val || null)}
                                                options={taxGroups}
                                                allowEmpty
                                                hasError={Boolean(getFieldError(errors, 'default_tax_group_id'))}
                                            />
                                        </FormField>
                                    </FormGrid>
                                </FormSection>
                            )}
                        </>
                    ) : (
                    <FormSection title="Identificação" icon="box" description="Nome, código e comportamento do produto." collapsible={false}>
                        <FormGrid>
                            <FormField label="Nome" htmlFor="name" required={req('name')} span={7} error={getFieldError(errors, 'name')}>
                                <TextInput id="name" className="block w-full" value={data.name} onChange={(e) => setData('name', e.target.value)} hasError={Boolean(getFieldError(errors, 'name'))} />
                            </FormField>
                            <FormField label="Grupo / Categoria" htmlFor="category_id" required={req('category_id')} span={5} error={getFieldError(errors, 'category_id')}>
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
                            <FormField label="Código / SKU" htmlFor="sku" required={req('sku')} span={2} error={getFieldError(errors, 'sku')}>
                                <TextInput id="sku" className="block w-full" value={data.sku} onChange={(e) => setData('sku', e.target.value)} hasError={Boolean(getFieldError(errors, 'sku'))} />
                            </FormField>
                            <FormField label="EAN / GTIN" htmlFor="gtin" span={2} error={getFieldError(errors, 'gtin')}>
                                <TextInput id="gtin" className="block w-full" value={data.gtin ?? ''} onChange={(e) => setData('gtin', e.target.value)} hasError={Boolean(getFieldError(errors, 'gtin'))} />
                            </FormField>
                            <FormField label="Unidade" htmlFor="unit" span={2} error={getFieldError(errors, 'unit')}>
                                {renderUnitSelect(data.unit, (val) => setData('unit', val), {
                                    id: 'unit',
                                    hasError: Boolean(getFieldError(errors, 'unit')),
                                })}
                            </FormField>
                            <FormField label="Unidade de venda" htmlFor="sale_unit" span={2} error={getFieldError(errors, 'sale_unit')}>
                                {renderUnitSelect(data.sale_unit ?? '', (val) => setData('sale_unit', val), {
                                    id: 'sale_unit',
                                    hasError: Boolean(getFieldError(errors, 'sale_unit')),
                                    allowEmpty: true,
                                })}
                            </FormField>
                            <FormField label="Fator conversão" htmlFor="unit_conversion_factor" span={1} error={getFieldError(errors, 'unit_conversion_factor')}>
                                <TextInput id="unit_conversion_factor" type="number" step="0.000001" className="block w-full" value={data.unit_conversion_factor ?? ''} onChange={(e) => setData('unit_conversion_factor', e.target.value)} hasError={Boolean(getFieldError(errors, 'unit_conversion_factor'))} />
                            </FormField>
                            <FormField label="Modo de controle" htmlFor="control_mode" required={req('control_mode')} span={3} error={getFieldError(errors, 'control_mode')}>
                                <Select id="control_mode" value={data.control_mode} onChange={(e) => setData('control_mode', e.target.value)} hasError={Boolean(getFieldError(errors, 'control_mode'))}>
                                    {controlModeSelectOptions.map((opt) => (
                                        <option key={opt.value} value={opt.value}>{opt.label}</option>
                                    ))}
                                </Select>
                            </FormField>
                            <div className="col-span-12">
                                <ToggleGroup title="Opções do produto" description="Defina como este produto se comporta no estoque e fiscal.">
                                    {usesRentals && <ToggleOption label="Disponível para locação" description="Frota seriada para locação" checked={data.rental_enabled !== false} onChange={(checked) => setData('rental_enabled', checked)} />}
                                    {usesSales && <ToggleOption label="Disponível para venda" description="Estoque quantitativo e/ou venda de bem da frota" checked={data.sale_enabled !== false} onChange={(checked) => setData('sale_enabled', checked)} />}
                                    {usesStock && <ToggleOption label="Movimenta estoque" description="Controla saldo em depósitos" checked={trackStock} onChange={setTrackStock} />}
                                    {usesFiscal && <ToggleOption label="Habilitar NF" description="Permite emissão de nota fiscal" checked={data.enable_nf !== false} onChange={(checked) => setData('enable_nf', checked)} />}
                                    <ToggleOption label="Possui variações" description="Grades de SKU/preço" checked={Boolean(data.has_variations)} onChange={(checked) => setData('has_variations', checked)} />
                                    <ToggleOption label="Possui composição (BOM)" description="Kit montado por outros produtos" checked={Boolean(data.has_composition)} onChange={(checked) => setData('has_composition', checked)} />
                                </ToggleGroup>
                            </div>
                        </FormGrid>
                    </FormSection>
                    )
                )}

                {activeTab === 'detalhes' && (
                    <div className="space-y-4">
                        <FormSection title="Detalhes" icon="circle-info" tone="sky" description="Situação, descrição e dimensões." collapsible={false}>
                            <FormGrid>
                                <FormField label="Situação" htmlFor="status" span={4}>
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
                                {usesCommission && (
                                <FormField label="Comissão (%)" htmlFor="commission_percent" span={4} error={getFieldError(errors, 'commission_percent')}>
                                    <TextInput id="commission_percent" type="number" step="0.01" className="block w-full" value={data.commission_percent ?? ''} onChange={(e) => setData('commission_percent', e.target.value)} />
                                </FormField>
                                )}
                                <div className="col-span-12">
                                    <ToggleGroup>
                                        <ToggleOption
                                            label="Vendido separado"
                                            description="Pode ser comercializado fora de kit ou composição"
                                            checked={data.sold_separately !== false}
                                            onChange={(checked) => setData('sold_separately', checked)}
                                        />
                                        {usesSales && (
                                        <ToggleOption
                                            label="Disponível no PDV"
                                            description="Aparece no ponto de venda"
                                            checked={Boolean(data.pdv_enabled)}
                                            onChange={(checked) => setData('pdv_enabled', checked)}
                                        />
                                        )}
                                    </ToggleGroup>
                                </div>
                            </FormGrid>
                            <FormGrid className="mt-4">
                                <FormField label="Descrição" htmlFor="description" span={12} error={getFieldError(errors, 'description')}>
                                    <textarea id="description" rows={4} value={data.description} onChange={(e) => setData('description', e.target.value)} className={`${textareaClasses} ${getFieldError(errors, 'description') ? 'border-red-500' : ''}`} />
                                </FormField>
                            </FormGrid>
                            <FormGrid className="mt-4">
                                <FormField label="Peso (kg)" span={3} error={getFieldError(errors, 'weight')}>
                                    <TextInput type="number" step="0.0001" className="block w-full" value={data.weight ?? ''} onChange={(e) => setData('weight', e.target.value)} hasError={Boolean(getFieldError(errors, 'weight'))} />
                                </FormField>
                                <FormField label="Altura (cm)" span={3} error={getFieldError(errors, 'height')}>
                                    <TextInput type="number" step="0.01" className="block w-full" value={data.height ?? ''} onChange={(e) => setData('height', e.target.value)} hasError={Boolean(getFieldError(errors, 'height'))} />
                                </FormField>
                                <FormField label="Largura (cm)" span={3} error={getFieldError(errors, 'width')}>
                                    <TextInput type="number" step="0.01" className="block w-full" value={data.width ?? ''} onChange={(e) => setData('width', e.target.value)} hasError={Boolean(getFieldError(errors, 'width'))} />
                                </FormField>
                                <FormField label="Comprimento (cm)" span={3} error={getFieldError(errors, 'length')}>
                                    <TextInput type="number" step="0.01" className="block w-full" value={data.length ?? ''} onChange={(e) => setData('length', e.target.value)} hasError={Boolean(getFieldError(errors, 'length'))} />
                                </FormField>
                            </FormGrid>
                        </FormSection>

                        {data.has_variations && (
                            <FormSection title="Grades / variações" icon="layer-group" tone="violet" collapsible={false}>
                                <FormCollectionPanel
                                    items={data.variants}
                                    title="Grades / variações"
                                    actionLayout="header"
                                    emptyIcon="layer-group"
                                    emptyTitle="Nenhuma variação cadastrada"
                                    emptyMessage="Adicione grades ou variações do produto."
                                    addLabel="Adicionar variação"
                                    onAdd={() => setData('variants', [...(data.variants || []), emptyVariant()])}
                                >
                                    <div className="space-y-3">
                                        {(data.variants || []).map((variant, index) => (
                                            <FormRepeatableCard
                                                key={index}
                                                title={variant.name || `Variação ${index + 1}`}
                                                icon="layer-group"
                                                tone="violet"
                                                onRemove={() => setData('variants', (data.variants || []).filter((_, i) => i !== index))}
                                            >
                                                <div className="grid gap-3 sm:grid-cols-4">
                                                    <div>
                                                        <InputLabel value="SKU" />
                                                        <TextInput className="mt-1 block w-full" value={variant.sku ?? ''} onChange={(e) => updateVariant(index, 'sku', e.target.value)} />
                                                    </div>
                                                    <div>
                                                        <InputLabel value="Nome" />
                                                        <TextInput className="mt-1 block w-full" value={variant.name ?? ''} onChange={(e) => updateVariant(index, 'name', e.target.value)} />
                                                    </div>
                                                    <div>
                                                        <InputLabel value="Preço" />
                                                        <TextInput type="number" step="0.01" className="mt-1 block w-full" value={variant.sale_price ?? ''} onChange={(e) => updateVariant(index, 'sale_price', e.target.value)} />
                                                    </div>
                                                    <div className="flex items-end pb-1">
                                                        <ToggleSwitch
                                                            label="Ativo"
                                                            checked={Boolean(variant.active ?? true)}
                                                            onChange={(checked) => updateVariant(index, 'active', checked)}
                                                        />
                                                    </div>
                                                </div>
                                            </FormRepeatableCard>
                                        ))}
                                    </div>
                                </FormCollectionPanel>
                            </FormSection>
                        )}
                    </div>
                )}

                {activeTab === 'valores' && (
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
                )}

                {activeTab === 'estoque' && (
                    <FormSection title="Estoque" icon="warehouse" tone="emerald" description="Mínimos, máximos e modo de controle." collapsible={false}>
                        <div className="space-y-4">
                            <ToggleSwitch
                                label="Controlar estoque"
                                checked={trackStock}
                                onChange={setTrackStock}
                            />
                            <p className="text-xs text-gray-500">
                                Modo atual: {controlModeLabels[data.control_mode] ?? data.control_mode}
                            </p>
                            {trackStock && (
                                <FormGrid>
                                    <FormField label="Estoque mínimo" htmlFor="stock_min" span={6}>
                                        <TextInput id="stock_min" type="number" step="0.0001" className="block w-full" value={data.stock_min ?? ''} onChange={(e) => setData('stock_min', e.target.value)} />
                                    </FormField>
                                    <FormField label="Estoque máximo" htmlFor="stock_max" span={6}>
                                        <TextInput id="stock_max" type="number" step="0.0001" className="block w-full" value={data.stock_max ?? ''} onChange={(e) => setData('stock_max', e.target.value)} />
                                    </FormField>
                                </FormGrid>
                            )}
                            {showFieldCatalog && (
                                <label className="mt-4 flex items-center gap-2 text-sm font-medium text-gray-800 dark:text-gray-200">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(data.field_catalog)}
                                        onChange={(e) => setData('field_catalog', e.target.checked)}
                                    />
                                    Incluir no catálogo de campo (mochila / requisições)
                                </label>
                            )}
                        </div>
                    </FormSection>
                )}

                {activeTab === 'field_catalogo' && showFieldCatalog && (
                    <FormSection title="Catálogo de campo" icon="toolbox" description="Produtos disponíveis para requisições de estoque e mochila do técnico." collapsible={false}>
                        <label className="flex items-center gap-2 text-sm font-medium text-gray-800 dark:text-gray-200">
                            <input
                                type="checkbox"
                                checked={Boolean(data.field_catalog)}
                                onChange={(e) => setData('field_catalog', e.target.checked)}
                            />
                            Ativo no catálogo Field
                        </label>
                        <p className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                            Requer controle de estoque. Técnicos só solicitam itens marcados aqui.
                        </p>
                    </FormSection>
                )}

                {activeTab === 'fotos' && (
                    <FormSection title="Fotos" icon="images" tone="sky" description="Arraste imagens, clique no nome para renomear e no preview para ampliar." collapsible={false}>
                        <AttachmentManager
                            attachments={attachments}
                            storeRoute="products.attachments.store"
                            storeParams={productId}
                            collection="photos"
                            accept="image/*"
                            disabled={!productId}
                            disabledMessage="Salve o produto para anexar fotos."
                            emptyMessage="Nenhuma foto anexada."
                        />
                    </FormSection>
                )}

                {activeTab === 'fiscal' && data.enable_nf !== false && (
                    <FormSection title="Fiscal" icon="percent" tone="rose" description="Códigos fiscais para emissão de NF-e. NCM, origem e grupo tributário são obrigatórios quando o produto é vendido." collapsible={false}>
                        <FormGrid>
                            <FormField label="NCM" htmlFor="ncm_id" span={12} required={data.sale_enabled !== false || Boolean(data.pdv_enabled)} error={getFieldError(errors, 'ncm_id')}>
                                <EntityRelationField
                                    relationKey="ncm"
                                    id="ncm_id"
                                    value={data.ncm_id ?? ''}
                                    onChange={(val) => setData('ncm_id', val || null)}
                                    options={ncms}
                                    allowEmpty
                                    hasError={Boolean(getFieldError(errors, 'ncm_id'))}
                                />
                            </FormField>
                            <FormField label="CEST" htmlFor="cest" span={2}>
                                <TextInput id="cest" className="block w-full" value={data.cest ?? ''} onChange={(e) => setData('cest', e.target.value)} />
                            </FormField>
                            <FormField
                                label="Origem mercadoria"
                                htmlFor="origin"
                                span={4}
                                required={data.sale_enabled !== false || Boolean(data.pdv_enabled)}
                                error={getFieldError(errors, 'origin')}
                            >
                                <Select
                                    id="origin"
                                    className="min-w-0"
                                    value={data.origin ?? ''}
                                    onChange={(e) => setData('origin', e.target.value)}
                                    hasError={Boolean(getFieldError(errors, 'origin'))}
                                    allowEmpty
                                    emptyLabel="Selecione"
                                >
                                    {originSelectOptions(merchandiseOrigins, data.origin).map((option) => (
                                        <option key={option.code} value={option.code}>
                                            {originOptionLabel(option)}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="FCI" htmlFor="fci" span={3}>
                                <TextInput id="fci" className="block w-full" value={data.fci ?? ''} onChange={(e) => setData('fci', e.target.value)} />
                            </FormField>
                            <FormField label="Código benefício fiscal" htmlFor="tax_benefit_code" span={3}>
                                <TextInput id="tax_benefit_code" className="block w-full" value={data.tax_benefit_code ?? ''} onChange={(e) => setData('tax_benefit_code', e.target.value)} />
                            </FormField>
                            <FormField label="Grupo tributário padrão" htmlFor="default_tax_group_id" span={12} required={data.sale_enabled !== false || Boolean(data.pdv_enabled)} error={getFieldError(errors, 'default_tax_group_id')}>
                                <EntityRelationField
                                    relationKey="taxGroup"
                                    id="default_tax_group_id"
                                    value={data.default_tax_group_id ?? ''}
                                    onChange={(val) => setData('default_tax_group_id', val || null)}
                                    options={taxGroups}
                                    allowEmpty
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'composicao' && (
                    <FormSection title="Composição" icon="cubes" tone="violet" description="Componentes que montam este produto." collapsible={false}>
                        <FormCollectionPanel
                            items={data.bom_items}
                            title="Composição (BOM)"
                            actionLayout="header"
                            emptyIcon="cubes"
                            emptyTitle="Nenhum componente cadastrado"
                            emptyMessage="Defina a composição do produto (bill of materials)."
                            addLabel="Adicionar componente"
                            onAdd={() => setData('bom_items', [...(data.bom_items || []), emptyBomItem()])}
                        >
                            <div className="space-y-3">
                                {(data.bom_items || []).map((item, index) => (
                                    <FormRepeatableCard
                                        key={index}
                                        title={`Componente ${index + 1}`}
                                        icon="cube"
                                        tone="violet"
                                        onRemove={() => setData('bom_items', (data.bom_items || []).filter((_, i) => i !== index))}
                                    >
                                        <div className="grid gap-3 sm:grid-cols-4">
                                            <div className="sm:col-span-2">
                                                <InputLabel value="Produto componente" />
                                                <EntityRelationField
                                                    relationKey="product"
                                                    value={item.component_product_id ?? ''}
                                                    onChange={(val) => updateBomItem(index, 'component_product_id', val || '')}
                                                    options={componentProducts}
                                                    allowEmpty
                                                />
                                            </div>
                                            <div>
                                                <InputLabel value="Quantidade" />
                                                <TextInput type="number" step="0.0001" className="mt-1 block w-full" value={item.quantity ?? 1} onChange={(e) => updateBomItem(index, 'quantity', e.target.value)} />
                                            </div>
                                            <div>
                                                <InputLabel value="Unidade" />
                                                <div className="mt-1">
                                                    {renderUnitSelect(item.unit ?? 'UN', (val) => updateBomItem(index, 'unit', val))}
                                                </div>
                                            </div>
                                        </div>
                                    </FormRepeatableCard>
                                ))}
                            </div>
                        </FormCollectionPanel>
                    </FormSection>
                )}

                {activeTab === 'fornecedores' && (
                    <FormSection title="Fornecedores" icon="truck" tone="sky" description="Custos e prazos de aquisição." collapsible={false}>
                        <FormCollectionPanel
                            items={data.suppliers}
                            title="Fornecedores"
                            actionLayout="header"
                            emptyIcon="truck"
                            emptyTitle="Nenhum fornecedor cadastrado"
                            emptyMessage="Vincule fornecedores e custos de aquisição."
                            addLabel="Adicionar fornecedor"
                            onAdd={() => setData('suppliers', [...(data.suppliers || []), emptySupplier()])}
                        >
                            <div className="space-y-3">
                                {(data.suppliers || []).map((supplier, index) => (
                                    <FormRepeatableCard
                                        key={index}
                                        title={`Fornecedor ${index + 1}`}
                                        icon="truck"
                                        tone="sky"
                                        onRemove={() => setData('suppliers', (data.suppliers || []).filter((_, i) => i !== index))}
                                        badge={supplier.is_primary ? (
                                            <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-medium text-sky-700 dark:bg-sky-950 dark:text-sky-300">
                                                Principal
                                            </span>
                                        ) : null}
                                    >
                                        <div className="grid gap-3 sm:grid-cols-5">
                                            <div className="sm:col-span-2">
                                                <InputLabel value="Fornecedor" />
                                                <EntityRelationField
                                                    relationKey="supplierPartner"
                                                    value={supplier.partner_id ?? ''}
                                                    onChange={(val) => updateSupplier(index, 'partner_id', val || '')}
                                                    options={supplierPartners}
                                                    allowEmpty
                                                />
                                            </div>
                                            <div>
                                                <InputLabel value="SKU fornecedor" />
                                                <TextInput className="mt-1 block w-full" value={supplier.supplier_sku ?? ''} onChange={(e) => updateSupplier(index, 'supplier_sku', e.target.value)} />
                                            </div>
                                            <div>
                                                <InputLabel value="Custo" />
                                                <TextInput type="number" step="0.01" className="mt-1 block w-full" value={supplier.cost_price ?? ''} onChange={(e) => updateSupplier(index, 'cost_price', e.target.value)} />
                                            </div>
                                            <div className="flex items-end pb-1">
                                                <ToggleSwitch
                                                    label="Fornecedor principal"
                                                    checked={Boolean(supplier.is_primary)}
                                                    onChange={(checked) => updateSupplier(index, 'is_primary', checked)}
                                                />
                                            </div>
                                        </div>
                                    </FormRepeatableCard>
                                ))}
                            </div>
                        </FormCollectionPanel>
                    </FormSection>
                )}

                {activeTab === 'extras' && (
                    <FormSection title="Campos extras" icon="sliders" tone="violet" description="Campos personalizados deste produto." collapsible={false}>
                        <CustomFieldsPanel
                            definitions={customFieldDefinitions}
                            values={data.custom_fields || {}}
                            onChange={(values) => setData('custom_fields', values)}
                            errors={errors}
                        />
                    </FormSection>
                )}

                {activeTab === 'bens' && (
                    <FormSection
                        title="Bens seriados"
                        icon="barcode"
                        tone="indigo"
                        description="Unidades físicas com número de série e patrimônio."
                        collapsible={false}
                    >
                        {assets ? (
                            <ProductAssetsPanel
                                product={{ id: productId, name: data.name, sku: data.sku, control_mode: data.control_mode }}
                                assets={assets}
                                assetFilters={assetFilters}
                                assetTqlSchema={assetTqlSchema}
                                assetFieldLabels={assetFieldLabels}
                                assetWarehouses={assetWarehouses}
                                assetBranches={assetBranches}
                                assetTypes={assetTypes}
                                assetRequiredFields={assetRequiredFields}
                                assetCustomFieldDefinitions={assetCustomFieldDefinitions}
                                assetStatusCatalog={assetStatusCatalog}
                                assetModalProps={assetModalProps}
                                productLabels={productLabels}
                                printConfigs={printConfigs}
                                labelFieldCatalog={labelFieldCatalog}
                                listReloadExtras={assetListReloadExtras}
                                assetRelatedTabs={assetRelatedTabs}
                                assetInitialTab={assetInitialTab}
                                relatedModalProps={relatedModalProps}
                                relatedTabProps={relatedTabProps}
                            />
                        ) : (
                            <p className="text-sm text-gray-500 dark:text-gray-400">
                                Salve o produto como seriado para gerenciar os bens.
                            </p>
                        )}
                    </FormSection>
                )}

                {relatedTabIds.has(activeTab) && (
                    <RelatedRecordsTabSection
                        activeTab={activeTab}
                        relatedTabs={relatedTabs}
                        relatedTabProps={relatedTabProps}
                        listReloadExtras={listReloadExtras}
                        relatedModalProps={relatedModalProps}
                        reloadOnly={relatedReloadOnly}
                    />
                )}
            </ModuleTabsShell>

            <FormActions
                formId={formId}
                processing={processing}
                submitLabel={submitLabel}
                onCancel={onCancel}
                cancelHref={cancelHref}
            >
                {productId && data.control_mode === 'serialized' && persistedControlMode !== 'serialized' && (
                    <p className="text-sm text-gray-500 dark:text-gray-400">
                        Salve o produto como seriado para gerenciar os bens na aba Bens seriados.
                    </p>
                )}
                {onDelete && (
                    <button type="button" onClick={onDelete} className="text-sm text-red-600 hover:text-red-800">
                        Excluir produto
                    </button>
                )}
            </FormActions>
        </form>
    );
}

/**
 * @param {object|null} product
 * @param {{ rentals?: boolean, sales?: boolean }} [enabledModules] módulos da empresa (novo produto: sem locação → não locável etc.)
 */
export function defaultProductFormData(product = null, enabledModules = {}) {
    const rentalsEnabled = enabledModules.rentals ?? true;
    const salesEnabled = enabledModules.sales ?? true;

    return {
        sku: product?.sku ?? '',
        gtin: product?.gtin ?? '',
        name: product?.name ?? '',
        description: product?.description ?? '',
        control_mode: product?.control_mode ?? 'quantity_tracked',
        category_id: product?.category_id ?? null,
        default_tax_group_id: product?.default_tax_group_id ?? null,
        status: product?.status ?? 'active',
        unit: product?.unit ?? 'UN',
        sale_unit: product?.sale_unit ?? '',
        unit_conversion_factor: product?.unit_conversion_factor ?? '',
        ncm_id: product?.ncm_id ?? null,
        cest: product?.cest ?? '',
        origin: product?.origin ?? '',
        fci: product?.fci ?? '',
        tax_benefit_code: product?.tax_benefit_code ?? '',
        weight: product?.weight ?? '',
        height: product?.height ?? '',
        width: product?.width ?? '',
        length: product?.length ?? '',
        stock_min: product?.stock_min ?? '',
        stock_max: product?.stock_max ?? '',
        sale_price: product?.sale_price ?? '',
        cost_price: product?.cost_price ?? '',
        accessory_cost: product?.accessory_cost ?? '',
        other_costs: product?.other_costs ?? '',
        commission_percent: product?.commission_percent ?? '',
        is_service: false,
        tracks_stock: product?.tracks_stock ?? true,
        field_catalog: product?.field_catalog ?? false,
        enable_nf: product?.enable_nf ?? true,
        has_variations: product?.has_variations ?? false,
        has_composition: product?.has_composition ?? false,
        sold_separately: product?.sold_separately ?? true,
        pdv_enabled: product?.pdv_enabled ?? false,
        rental_enabled: product?.rental_enabled ?? rentalsEnabled,
        sale_enabled: product?.sale_enabled ?? salesEnabled,
        custom_fields: product?.custom_fields ?? {},
        variants: product?.variants?.map((v) => ({
            sku: v.sku ?? '',
            name: v.name ?? '',
            sale_price: v.sale_price ?? '',
            active: v.active ?? true,
        })) ?? [],
        suppliers: product?.suppliers?.map((s) => ({
            partner_id: s.partner_id ?? '',
            supplier_sku: s.supplier_sku ?? '',
            cost_price: s.cost_price ?? '',
            lead_time_days: s.lead_time_days ?? '',
            is_primary: s.is_primary ?? false,
        })) ?? [],
        bom_items: product?.bom_items?.map((b) => ({
            component_product_id: b.component_product_id ?? '',
            quantity: b.quantity ?? 1,
            unit: b.unit ?? 'UN',
        })) ?? [],
    };
}
