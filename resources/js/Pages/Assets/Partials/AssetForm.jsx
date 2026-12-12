import CustomFieldsPanel from '@/Components/CustomFieldsPanel';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import RelatedRecordsTabSection from '@/Components/RelatedRecords/RelatedRecordsTabSection';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { assetConditionLabels } from '@/config/constants';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { firstErrorTab, getFieldError, scrollToFirstError } from '@/utils/formErrors';
import { isRequired } from '@/utils/formRequired';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo, useState } from 'react';

const defaultTypeAttributes = (record) => record?.type_attributes ?? {};

const assetTabs = [
    { id: 'dados', label: 'Dados', icon: 'barcode' },
    { id: 'aquisicao', label: 'Aquisição', icon: 'file-invoice-dollar' },
    {
        id: 'especifico',
        label: 'Específico',
        icon: 'sliders',
        visibleWhen: (formData, typeFieldCount) => typeFieldCount > 0,
    },
    { id: 'localizacao', label: 'Localização', icon: 'location-dot' },
    { id: 'extras', label: 'Campos extras', icon: 'screwdriver-wrench' },
];

function filterAssetTabs(tabList, formData, typeFieldCount) {
    return tabList.filter((tab) => {
        if (!tab.visibleWhen) {
            return true;
        }

        return tab.visibleWhen(formData, typeFieldCount);
    });
}

export default function AssetForm({
    product,
    products = [],
    warehouses = [],
    branches = [],
    assetTypes = [],
    requiredFields = [],
    customFieldDefinitions = [],
    record = null,
    relationKey = 'asset',
    standalone = false,
    onCancel,
    onSuccess,
    initialTab = null,
    assetRelatedTabs = [],
    assetInitialTab = null,
    relatedModalProps = null,
    relatedTabProps = {},
    listReloadExtras = {},
    relatedReloadOnly = ['modalProps', 'relatedModalProps'],
    fieldFleetFormProps = { canManage: false },
}) {
    const formId = useId();
    const isEdit = Boolean(record?.id);
    const showEssentialCreate = useEssentialCreateMode(record?.id) && !standalone;
    const locationLocked = Boolean(record?.ledger_movements_count > 0 || record?.has_ledger_history);
    const req = (field) => isRequired(field, requiredFields);

    const resolveInitialTab = () => {
        if (assetInitialTab) {
            return assetInitialTab;
        }

        if (typeof window !== 'undefined') {
            const tabFromUrl = new URLSearchParams(window.location.search).get('asset_tab');
            if (tabFromUrl) {
                return tabFromUrl;
            }
        }

        return initialTab || 'dados';
    };

    const [activeTab, setActiveTab] = useState(resolveInitialTab);
    const relatedTabIds = useMemo(
        () => new Set((assetRelatedTabs || []).map((tab) => tab.id)),
        [assetRelatedTabs],
    );

    const form = useForm({
        asset_type_id: assetTypes[0]?.id ?? null,
        product_id: product?.id ?? record?.product_id ?? '',
        serial_number: '',
        asset_tag: '',
        manufacturer: '',
        model: '',
        manufactured_year: '',
        purchased_at: '',
        purchase_value: '',
        supplier_id: null,
        entry_invoice: '',
        in_service_at: '',
        warranty_months: '',
        warranty_until: '',
        indemnity_value: '',
        condition: '',
        warehouse_id: warehouses[0]?.id ?? null,
        branch_id: branches[0]?.id ?? null,
        location_notes: '',
        notes: '',
        type_attributes: {},
        custom_fields: {},
        is_company_owned: false,
        field_fleet_enabled: false,
    });

    const fleetCanManage = Boolean(fieldFleetFormProps?.canManage);

    const selectedType = useMemo(
        () => assetTypes.find((type) => String(type.id) === String(form.data.asset_type_id)),
        [assetTypes, form.data.asset_type_id],
    );

    const typeFieldEntries = useMemo(() => {
        const groups = selectedType?.field_groups ?? {};

        return Object.entries(groups).map(([key, meta]) => ({
            key,
            label: meta?.label ?? key,
            type: meta?.type ?? 'text',
        }));
    }, [selectedType]);

    const tabs = useMemo(() => {
        const base = filterAssetTabs(assetTabs, form.data, typeFieldEntries.length);
        const withFleet = fleetCanManage && form.data.is_company_owned
            ? [...base, { id: 'field_frota', label: 'Frota Field', icon: 'car' }]
            : base;

        if (!isEdit || !assetRelatedTabs?.length) {
            return withFleet;
        }

        return [...withFleet, ...assetRelatedTabs];
    }, [form.data, typeFieldEntries.length, isEdit, assetRelatedTabs, fleetCanManage]);

    const tabsForShell = useMemo(() => {
        if (!showEssentialCreate) {
            return tabs;
        }

        return tabs.filter((tab) => tab.id === 'dados');
    }, [showEssentialCreate, tabs]);

    const tabFieldMap = useMemo(() => ({
        dados: ['asset_type_id', 'serial_number', 'asset_tag', 'manufacturer', 'model', 'manufactured_year'],
        aquisicao: [
            'purchased_at',
            'purchase_value',
            'entry_invoice',
            'in_service_at',
            'warranty_months',
            'warranty_until',
            'indemnity_value',
            'condition',
        ],
        especifico: typeFieldEntries.map((field) => `type_attributes.${field.key}`),
        localizacao: ['warehouse_id', 'branch_id', 'location_notes', 'notes'],
        extras: ['custom_fields'],
    }), [typeFieldEntries]);

    useEffect(() => {
        form.setData({
            asset_type_id: record?.asset_type_id ?? assetTypes[0]?.id ?? null,
            serial_number: record?.serial_number ?? '',
            asset_tag: record?.asset_tag ?? '',
            manufacturer: record?.manufacturer ?? '',
            model: record?.model ?? '',
            manufactured_year: record?.manufactured_year ?? '',
            purchased_at: record?.purchased_at?.slice?.(0, 10) ?? record?.purchased_at ?? '',
            purchase_value: record?.purchase_value ?? '',
            supplier_id: record?.supplier_id ?? null,
            entry_invoice: record?.entry_invoice ?? '',
            in_service_at: record?.in_service_at?.slice?.(0, 10) ?? record?.in_service_at ?? '',
            warranty_months: record?.warranty_months ?? '',
            warranty_until: record?.warranty_until?.slice?.(0, 10) ?? record?.warranty_until ?? '',
            indemnity_value: record?.indemnity_value ?? '',
            condition: record?.condition ?? '',
            warehouse_id: record?.warehouse_id ?? warehouses[0]?.id ?? null,
            branch_id: record?.branch_id ?? branches[0]?.id ?? null,
            location_notes: record?.location_notes ?? '',
            notes: record?.notes ?? '',
            type_attributes: defaultTypeAttributes(record),
            custom_fields: record?.custom_fields ?? {},
            is_company_owned: record?.is_company_owned ?? false,
            field_fleet_enabled: record?.field_fleet_enabled ?? false,
        });
        form.clearErrors();
    }, [record?.id]);

    useEffect(() => {
        if (assetInitialTab) {
            setActiveTab(assetInitialTab);
            return;
        }

        if (initialTab) {
            setActiveTab(initialTab);
        }
    }, [assetInitialTab, initialTab]);

    const handleTabChange = (tabId) => {
        setActiveTab(tabId);

        if (!relatedTabIds.has(tabId)) {
            return;
        }

        reloadListData(
            {
                ...listReloadExtras,
                asset_tab: tabId,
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

    useEffect(() => {
        const tab = firstErrorTab(form.errors, tabFieldMap);
        if (tab) {
            setActiveTab(tab);
            scrollToFirstError();
        }
    }, [form.errors, tabFieldMap]);

    useEffect(() => {
        if (!tabs.some((tab) => tab.id === activeTab)) {
            setActiveTab(tabs[0]?.id ?? 'dados');
        }
    }, [tabs, activeTab]);

    const setTypeAttribute = (key, value) => {
        form.setData('type_attributes', {
            ...(form.data.type_attributes || {}),
            [key]: value,
        });
    };

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        const productId = product?.id ?? record?.product_id ?? form.data.product_id;

        if (!productId) {
            form.setError('product_id', 'Selecione o produto do equipamento.');

            return;
        }

        const finish = (page) => {
            if (Object.keys(page?.props?.errors ?? {}).length > 0) {
                return;
            }

            relationOnSuccess(onSuccess)(page);
        };

        const options = {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            ...(standalone
                ? {
                    only: [
                        'items',
                        'filters',
                        'tqlSchema',
                        'fieldLabels',
                        'summary',
                        'charts',
                        'highlights',
                        'assetStatusCatalog',
                        'flash',
                    ],
                }
                : {}),
            onSuccess: finish,
        };

        if (isEdit) {
            form.put(
                standalone
                    ? route('products.equipments.update', record.id)
                    : route('products.assets.update', [productId, record.id]),
                options,
            );
            return;
        }

        form.post(
            standalone
                ? route('products.equipments.store')
                : route('products.assets.store', productId),
            options,
        );
    };

    return (
        <form id={formId} onSubmit={submit} className="space-y-4">
            {Object.keys(form.errors).length > 0 && (
                <FormAlert>Corrija os campos destacados abaixo.</FormAlert>
            )}

            {!isEdit && !product?.id && (
                <FormSection title="Produto" icon="box" description="O equipamento fica vinculado a um produto seriado." collapsible={false}>
                    <FormGrid>
                        <FormField label="Produto" htmlFor="equipment_product_id" required span={6} error={getFieldError(form.errors, 'product_id')}>
                            <Select
                                id="equipment_product_id"
                                value={form.data.product_id ?? ''}
                                onChange={(e) => form.setData('product_id', e.target.value || '')}
                                hasError={Boolean(getFieldError(form.errors, 'product_id'))}
                            >
                                <option value="">Selecione</option>
                                {products.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.sku ? `${item.name} (${item.sku})` : item.name}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                    </FormGrid>
                </FormSection>
            )}

            <ModuleTabsShell tabs={tabsForShell} activeTab={activeTab} onTabChange={handleTabChange}>
                {activeTab === 'dados' && (
                    showEssentialCreate ? (
                        <>
                            <FormSection title="Identificação" icon="barcode" description="Tipo, série e patrimônio para começar." collapsible={false}>
                                <FormGrid>
                                    <FormField label="Tipo de bem" htmlFor="asset_type_id" required={req('asset_type_id')} span={4} error={getFieldError(form.errors, 'asset_type_id')}>
                                        <Select
                                            id="asset_type_id"
                                            value={form.data.asset_type_id ?? ''}
                                            onChange={(e) => form.setData('asset_type_id', e.target.value || null)}
                                            hasError={Boolean(getFieldError(form.errors, 'asset_type_id'))}
                                        >
                                            <option value="">Selecione</option>
                                            {assetTypes.map((type) => (
                                                <option key={type.id} value={type.id}>{type.name}</option>
                                            ))}
                                        </Select>
                                    </FormField>
                                    <FormField label="Nº série" htmlFor="serial_number" required={req('serial_number')} span={4} error={getFieldError(form.errors, 'serial_number')}>
                                        <TextInput
                                            id="serial_number"
                                            className="block w-full"
                                            value={form.data.serial_number}
                                            onChange={(e) => form.setData('serial_number', e.target.value)}
                                            hasError={Boolean(getFieldError(form.errors, 'serial_number'))}
                                        />
                                    </FormField>
                                    <FormField label="Patrimônio" htmlFor="asset_tag" required={req('asset_tag')} span={4} error={getFieldError(form.errors, 'asset_tag')}>
                                        <TextInput
                                            id="asset_tag"
                                            className="block w-full"
                                            value={form.data.asset_tag}
                                            onChange={(e) => form.setData('asset_tag', e.target.value)}
                                            hasError={Boolean(getFieldError(form.errors, 'asset_tag'))}
                                        />
                                    </FormField>
                                </FormGrid>
                            </FormSection>
                            <FormAdvancedSection description="Fabricante, modelo, localização e demais abas.">
                                <FormGrid>
                                    <FormField label="Fabricante" htmlFor="manufacturer" required={req('manufacturer')} span={4} error={getFieldError(form.errors, 'manufacturer')}>
                                        <TextInput id="manufacturer" className="block w-full" value={form.data.manufacturer} onChange={(e) => form.setData('manufacturer', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'manufacturer'))} />
                                    </FormField>
                                    <FormField label="Modelo" htmlFor="model" required={req('model')} span={4} error={getFieldError(form.errors, 'model')}>
                                        <TextInput id="model" className="block w-full" value={form.data.model} onChange={(e) => form.setData('model', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'model'))} />
                                    </FormField>
                                    <FormField label="Ano fabricação" htmlFor="manufactured_year" required={req('manufactured_year')} span={4} error={getFieldError(form.errors, 'manufactured_year')}>
                                        <TextInput id="manufactured_year" type="number" className="block w-full" value={form.data.manufactured_year} onChange={(e) => form.setData('manufactured_year', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'manufactured_year'))} />
                                    </FormField>
                                </FormGrid>
                            </FormAdvancedSection>
                        </>
                    ) : (
                    <FormSection title="Identificação" icon="barcode" description="Tipo, número de série e dados do fabricante." collapsible={false}>
                        <FormGrid>
                            <FormField label="Tipo de bem" htmlFor="asset_type_id" required={req('asset_type_id')} span={4} error={getFieldError(form.errors, 'asset_type_id')}>
                                <Select
                                    id="asset_type_id"
                                    value={form.data.asset_type_id ?? ''}
                                    onChange={(e) => form.setData('asset_type_id', e.target.value || null)}
                                    hasError={Boolean(getFieldError(form.errors, 'asset_type_id'))}
                                >
                                    <option value="">Selecione</option>
                                    {assetTypes.map((type) => (
                                        <option key={type.id} value={type.id}>{type.name}</option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Nº série" htmlFor="serial_number" required={req('serial_number')} span={4} error={getFieldError(form.errors, 'serial_number')}>
                                <TextInput
                                    id="serial_number"
                                    className="block w-full"
                                    value={form.data.serial_number}
                                    onChange={(e) => form.setData('serial_number', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'serial_number'))}
                                />
                            </FormField>
                            <FormField label="Patrimônio" htmlFor="asset_tag" required={req('asset_tag')} span={4} error={getFieldError(form.errors, 'asset_tag')}>
                                <TextInput
                                    id="asset_tag"
                                    className="block w-full"
                                    value={form.data.asset_tag}
                                    onChange={(e) => form.setData('asset_tag', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'asset_tag'))}
                                />
                            </FormField>
                            <FormField label="Fabricante" htmlFor="manufacturer" required={req('manufacturer')} span={4} error={getFieldError(form.errors, 'manufacturer')}>
                                <TextInput id="manufacturer" className="block w-full" value={form.data.manufacturer} onChange={(e) => form.setData('manufacturer', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'manufacturer'))} />
                            </FormField>
                            <FormField label="Modelo" htmlFor="model" required={req('model')} span={4} error={getFieldError(form.errors, 'model')}>
                                <TextInput id="model" className="block w-full" value={form.data.model} onChange={(e) => form.setData('model', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'model'))} />
                            </FormField>
                            <FormField label="Ano fabricação" htmlFor="manufactured_year" required={req('manufactured_year')} span={4} error={getFieldError(form.errors, 'manufactured_year')}>
                                <TextInput id="manufactured_year" type="number" className="block w-full" value={form.data.manufactured_year} onChange={(e) => form.setData('manufactured_year', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'manufactured_year'))} />
                            </FormField>
                            {fleetCanManage && (
                                <>
                                    <FormField label="Patrimônio da empresa" htmlFor="is_company_owned" span={6}>
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                id="is_company_owned"
                                                type="checkbox"
                                                checked={Boolean(form.data.is_company_owned)}
                                                onChange={(e) => form.setData('is_company_owned', e.target.checked)}
                                            />
                                            Excluir de locação ao cliente; elegível para O.S. / Field
                                        </label>
                                    </FormField>
                                    {form.data.is_company_owned && (
                                        <FormField label="Frota Field" htmlFor="field_fleet_enabled" span={6}>
                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    id="field_fleet_enabled"
                                                    type="checkbox"
                                                    checked={Boolean(form.data.field_fleet_enabled)}
                                                    onChange={(e) => form.setData('field_fleet_enabled', e.target.checked)}
                                                />
                                                Participa de checkout de frota (técnico)
                                            </label>
                                        </FormField>
                                    )}
                                </>
                            )}
                        </FormGrid>
                    </FormSection>
                    )
                )}

                {activeTab === 'field_frota' && fleetCanManage && form.data.is_company_owned && (
                    <FormSection title="Frota operacional" icon="car" description="Dados usados no checkout de veículos/equipamentos de campo." collapsible={false}>
                        <FormGrid>
                            <FormField label="Placa" htmlFor="license_plate" span={4}>
                                <TextInput id="license_plate" className="block w-full" value={form.data.type_attributes?.license_plate ?? ''} onChange={(e) => setTypeAttribute('license_plate', e.target.value)} />
                            </FormField>
                            <FormField label="Apelido / nome" htmlFor="fleet_name" span={4}>
                                <TextInput id="fleet_name" className="block w-full" value={form.data.type_attributes?.fleet_name ?? ''} onChange={(e) => setTypeAttribute('fleet_name', e.target.value)} />
                            </FormField>
                            <FormField label="Odômetro (km)" htmlFor="odometer_km" span={4}>
                                <TextInput id="odometer_km" type="number" min={0} className="block w-full" value={form.data.type_attributes?.odometer_km ?? ''} onChange={(e) => setTypeAttribute('odometer_km', Number(e.target.value))} />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'aquisicao' && (
                    <FormSection title="Aquisição" icon="file-invoice-dollar" description="Compra, garantia e conservação do bem." collapsible={false}>
                        <FormGrid>
                            <FormField label="Data compra" htmlFor="purchased_at" required={req('purchased_at')} span={3} error={getFieldError(form.errors, 'purchased_at')}>
                                <TextInput id="purchased_at" type="date" className="block w-full" value={form.data.purchased_at} onChange={(e) => form.setData('purchased_at', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'purchased_at'))} />
                            </FormField>
                            <FormField label="Valor aquisição" htmlFor="purchase_value" required={req('purchase_value')} span={3} error={getFieldError(form.errors, 'purchase_value')}>
                                <CurrencyInput id="purchase_value" className="block w-full" value={form.data.purchase_value} onChange={(e) => form.setData('purchase_value', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'purchase_value'))} />
                            </FormField>
                            <FormField label="NF entrada" htmlFor="entry_invoice" required={req('entry_invoice')} span={3} error={getFieldError(form.errors, 'entry_invoice')}>
                                <TextInput id="entry_invoice" className="block w-full" value={form.data.entry_invoice} onChange={(e) => form.setData('entry_invoice', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'entry_invoice'))} />
                            </FormField>
                            <FormField label="Início uso" htmlFor="in_service_at" required={req('in_service_at')} span={3} error={getFieldError(form.errors, 'in_service_at')}>
                                <TextInput id="in_service_at" type="date" className="block w-full" value={form.data.in_service_at} onChange={(e) => form.setData('in_service_at', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'in_service_at'))} />
                            </FormField>
                            <FormField label="Garantia (meses)" htmlFor="warranty_months" required={req('warranty_months')} span={3} error={getFieldError(form.errors, 'warranty_months')}>
                                <TextInput id="warranty_months" type="number" className="block w-full" value={form.data.warranty_months} onChange={(e) => form.setData('warranty_months', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'warranty_months'))} />
                            </FormField>
                            <FormField label="Garantia até" htmlFor="warranty_until" required={req('warranty_until')} span={3} error={getFieldError(form.errors, 'warranty_until')}>
                                <TextInput id="warranty_until" type="date" className="block w-full" value={form.data.warranty_until} onChange={(e) => form.setData('warranty_until', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'warranty_until'))} />
                            </FormField>
                            <FormField label="Indenização" htmlFor="indemnity_value" required={req('indemnity_value')} span={3} error={getFieldError(form.errors, 'indemnity_value')}>
                                <CurrencyInput id="indemnity_value" className="block w-full" value={form.data.indemnity_value} onChange={(e) => form.setData('indemnity_value', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'indemnity_value'))} />
                            </FormField>
                            <FormField label="Conservação" htmlFor="condition" required={req('condition')} span={3} error={getFieldError(form.errors, 'condition')}>
                                <Select id="condition" value={form.data.condition ?? ''} onChange={(e) => form.setData('condition', e.target.value || null)} hasError={Boolean(getFieldError(form.errors, 'condition'))}>
                                    <option value="">—</option>
                                    {Object.entries(assetConditionLabels).map(([value, label]) => (
                                        <option key={value} value={value}>{label}</option>
                                    ))}
                                </Select>
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'especifico' && typeFieldEntries.length > 0 && (
                    <FormSection
                        title={`Específico — ${selectedType?.name ?? 'tipo'}`}
                        icon="sliders"
                        description="Atributos definidos pelo tipo de bem selecionado."
                        collapsible={false}
                    >
                        <FormGrid>
                            {typeFieldEntries.map((field) => (
                                <FormField key={field.key} label={field.label} span={4}>
                                    <TextInput
                                        type={field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : 'text'}
                                        className="block w-full"
                                        value={form.data.type_attributes?.[field.key] ?? ''}
                                        onChange={(e) => setTypeAttribute(field.key, e.target.value)}
                                    />
                                </FormField>
                            ))}
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'localizacao' && (
                    <FormSection
                        title="Localização"
                        icon="location-dot"
                        description={locationLocked ? 'Depósito e filial só mudam por transferência após a primeira movimentação.' : 'Onde o bem está armazenado e observações gerais.'}
                        collapsible={false}
                    >
                        <FormGrid>
                            <FormField label="Depósito" htmlFor="warehouse_id" required={req('warehouse_id')} span={4} error={getFieldError(form.errors, 'warehouse_id')}>
                                <EntityRelationField
                                    relationKey="warehouse"
                                    id="warehouse_id"
                                    value={form.data.warehouse_id ?? ''}
                                    onChange={(val) => form.setData('warehouse_id', val || null)}
                                    options={warehouses}
                                    allowEmpty
                                    disabled={locationLocked}
                                    hasError={Boolean(getFieldError(form.errors, 'warehouse_id'))}
                                />
                            </FormField>
                            <FormField label="Filial" htmlFor="branch_id" required={req('branch_id')} span={4} error={getFieldError(form.errors, 'branch_id')}>
                                <EntityRelationField
                                    relationKey="branch"
                                    id="branch_id"
                                    value={form.data.branch_id ?? ''}
                                    onChange={(val) => form.setData('branch_id', val || null)}
                                    options={branches}
                                    allowEmpty
                                    disabled={locationLocked}
                                    hasError={Boolean(getFieldError(form.errors, 'branch_id'))}
                                />
                            </FormField>
                            <FormField label="Local físico (pátio/prateleira)" htmlFor="location_notes" required={req('location_notes')} span={4} error={getFieldError(form.errors, 'location_notes')}>
                                <TextInput id="location_notes" className="block w-full" value={form.data.location_notes} onChange={(e) => form.setData('location_notes', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'location_notes'))} />
                            </FormField>
                            <FormField label="Observações" htmlFor="notes" required={req('notes')} span={12} error={getFieldError(form.errors, 'notes')}>
                                <TextInput id="notes" className="block w-full" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'notes'))} />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'extras' && (
                    <FormSection title="Campos extras" icon="sliders" tone="violet" description="Campos personalizados deste bem." collapsible={false}>
                        <CustomFieldsPanel
                            definitions={customFieldDefinitions}
                            values={form.data.custom_fields || {}}
                            onChange={(values) => form.setData('custom_fields', values)}
                            errors={form.errors}
                        />
                    </FormSection>
                )}

                {relatedTabIds.has(activeTab) && (
                    <RelatedRecordsTabSection
                        activeTab={activeTab}
                        relatedTabs={assetRelatedTabs}
                        relatedTabProps={relatedTabProps}
                        listReloadExtras={listReloadExtras}
                        relatedModalProps={relatedModalProps}
                        tabParam="asset_tab"
                        reloadOnly={relatedReloadOnly}
                        showModalZIndex={330}
                    />
                )}
            </ModuleTabsShell>

            <FormActions
                formId={formId}
                processing={form.processing}
                submitLabel={isEdit ? 'Atualizar' : 'Salvar'}
                onCancel={onCancel}
            />
        </form>
    );
}
