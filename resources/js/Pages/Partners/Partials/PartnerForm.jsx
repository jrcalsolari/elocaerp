import CustomFieldsPanel from '@/Components/CustomFieldsPanel';
import AddressFields from '@/Components/Form/AddressFields';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import MaskedInput from '@/Components/Form/MaskedInput';
import WhatsAppInput from '@/Components/Form/WhatsAppInput';
import Select from '@/Components/Form/Select';
import FormAlert from '@/Components/Form/FormAlert';
import FormChoiceChip from '@/Components/Form/FormChoiceChip';
import FormCollectionPanel from '@/Components/Form/FormCollectionPanel';
import FormRepeatableCard from '@/Components/Form/FormRepeatableCard';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormSection from '@/Components/FormSection';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import SecondaryButton from '@/Components/SecondaryButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import RelatedRecordsTabSection from '@/Components/RelatedRecords/RelatedRecordsTabSection';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import AttachmentManager from '@/Components/AttachmentManager';
import TextInput from '@/Components/TextInput';
import { partnerRoleModulesForFlag } from '@/config/partnerRoles';
import { useCompanyModules } from '@/hooks/useCompanyModules';
import { icmsTaxpayerTypeLabels, indIeDestLabels, isPrimaryAddressTypeName, normalizeAddressType, partnerRoleLabels, partnerTypeLabels, resolvePrimaryAddressTypeName, resolveSecondaryAddressTypeName, tpEnteGovLabels } from '@/config/constants';
import { partnerRoleIcons } from '@/config/formVisual';
import { textareaClasses } from '@/config/formClasses';
import {
    defaultPartnerType,
    isPartnerTypeLocked,
    partnerTabsForSchema,
    mergePartnerTabs,
    partnerTypeOptions,
    omitHiddenPartnerRoleFields,
    partnerHighlightableErrorRoots,
    partnerPrimaryNameLabel,
    showsPartnerField,
} from '@/config/partnerRoleFields';
import { useConfirm } from '@/Components/ConfirmDialog';
import useConditionalFields, { partnerTypeRules } from '@/hooks/useConditionalFields';
import { useCnpjLookup } from '@/hooks/useCnpjLookup';
import { usePartnerDocumentLookup } from '@/hooks/usePartnerDocumentLookup';
import { firstErrorTab, formatCep, getFieldError, hasHighlightableFormErrors, isValidBrazilianDocument, MASKS, scrollToFirstError } from '@/utils/formErrors';
import { isRequired } from '@/utils/formRequired';
import { mergePartnerFormDefaults, reapplyPartnerDefaultsOnTypeChange } from '@/utils/mergePartnerFormDefaults';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { useEffect, useId, useMemo, useState } from 'react';

const emptyContact = () => ({
    name: '',
    role: '',
    email: '',
    phone: '',
    whatsapp: '',
    whatsapp_country_code: '55',
    is_primary: false,
});

const buildEmptyAddress = (addressTypes, isPrimary = true) => ({
    type: isPrimary ? resolvePrimaryAddressTypeName(addressTypes) : resolveSecondaryAddressTypeName(addressTypes),
    zip_code: '',
    street: '',
    number: '',
    complement: '',
    neighborhood: '',
    city: '',
    state: '',
    country: 'BR',
    is_primary: isPrimary,
});
const emptyBankAccount = (isPrimary = true) => ({
    bank_code: '',
    bank_name: '',
    agency: '',
    account_number: '',
    account_type: 'checking',
    pix_key: '',
    is_primary: isPrimary,
});

const hasPrimary = (items) => (items || []).some((item) => Boolean(item.is_primary));

const canAddSecondary = (items, isFilled) => {
    const filled = (items || []).filter(isFilled);
    if (filled.length === 0) {
        return true;
    }

    return hasPrimary(items);
};

const isFilledContact = (contact) => Boolean(contact.name?.trim());
const isFilledAddress = (address) => Boolean(address.street?.trim() || address.city?.trim());
const isFilledBankAccount = (account) => Boolean(
    account.bank_code?.trim() || account.account_number?.trim() || account.pix_key?.trim(),
);

const setExclusivePrimary = (items, index, extraUpdates = () => ({})) => (items || []).map((item, i) => ({
    ...item,
    ...extraUpdates(item, i === index),
    is_primary: i === index,
}));

/** Empacota campos em linhas de 12 cols, expandindo até `max` para preencher a linha. */
function packFormFieldSpans(fields, columns = 12) {
    const spans = {};
    let row = [];
    let used = 0;

    const flush = () => {
        if (row.length === 0) {
            return;
        }

        const preferSum = row.reduce((sum, field) => sum + field.prefer, 0);
        let remaining = columns - preferSum;

        row.forEach((field) => {
            spans[field.key] = field.prefer;
        });

        for (let index = row.length - 1; index >= 0 && remaining > 0; index -= 1) {
            const field = row[index];
            const room = Math.max(0, (field.max ?? columns) - spans[field.key]);
            const add = Math.min(room, remaining);
            spans[field.key] += add;
            remaining -= add;
        }

        row = [];
        used = 0;
    };

    fields.forEach((field) => {
        if (row.length > 0 && used + field.prefer > columns) {
            flush();
        }

        row.push(field);
        used += field.prefer;
    });

    flush();

    return spans;
}

const allTabs = [
    { id: 'dados', label: 'Dados gerais', icon: 'id-card' },
    { id: 'enderecos', label: 'Endereços', icon: 'location-dot' },
    { id: 'contatos', label: 'Contatos', icon: 'address-book' },
    { id: 'financeiro', label: 'Financeiro', icon: 'coins', modules: ['financial', 'sales', 'rentals'] },
    { id: 'fiscal', label: 'Fiscal', icon: 'percent', modules: ['nfe', 'nfce', 'nfse'] },
    { id: 'foto', label: 'Foto', icon: 'camera' },
    { id: 'anexos', label: 'Anexos', icon: 'paperclip' },
    { id: 'observacoes', label: 'Observações', icon: 'comment' },
    { id: 'extras', label: 'Campos extras', icon: 'sliders' },
    {
        id: 'field_tecnico',
        label: 'Técnico de campo',
        icon: 'hard-hat',
        modules: ['field'],
        visibleWhen: (formData) => Boolean(formData.is_field_technician),
    },
];

export default function PartnerForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
    submitLabel,
    cancelHref,
    onCancel,
    statusDefinitions = [],
    customFieldDefinitions = [],
    brazilianStates = [],
    addressTypes = [],
    contactTypes = [],
    partnerOrigins = [],
    partnerClassifications = [],
    commercialResponsibles = [],
    partnerRole = null,
    fixedRoleFlag = null,
    partnerId = null,
    attachments = [],
    applyFormData = null,
    requiredFields = [],
    requiredFieldMeta = [],
    relatedTabs = [],
    relatedModalProps = null,
    initialTab = null,
    listReloadExtras = {},
    isCreate = false,
    formDefaults = null,
    formDefaultFieldKeys = [],
    fieldTechnicianFormProps = null,
    ...relatedTabProps
}) {
    const fieldSchema = partnerRole?.fieldSchema ?? null;
    const req = (field) => isRequired(field, requiredFields);
    const show = (field) => showsPartnerField(fieldSchema, field);
    const canManageFieldTechnician = Boolean(fieldTechnicianFormProps?.canManage);
    const tenantMemberOptions = fieldTechnicianFormProps?.tenantMemberOptions ?? [];
    const companyModules = useCompanyModules();
    const showFieldTechnicianToggle = fixedRoleFlag === 'is_employee' && canManageFieldTechnician && companyModules.has('field');
    const moduleTabs = useMemo(
        () => allTabs.filter((tab) => !tab.modules || companyModules.has(tab.modules)),
        [companyModules],
    );
    const roleTabs = useMemo(
        () => mergePartnerTabs(moduleTabs, fieldSchema, relatedTabs, partnerId, requiredFieldMeta),
        [moduleTabs, fieldSchema, relatedTabs, partnerId, requiredFieldMeta],
    );
    const relatedTabIds = useMemo(() => new Set((relatedTabs || []).map((tab) => tab.id)), [relatedTabs]);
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
    const { visibleTabs } = useConditionalFields({ data, tabs: roleTabs });
    const typeOptions = useMemo(() => partnerTypeOptions(fieldSchema, partnerTypeLabels), [fieldSchema]);
    const typeLocked = isPartnerTypeLocked(fieldSchema);

    const handlePartnerTypeChange = (nextType) => {
        const previousType = data.type;
        if (isCreate && formDefaults && applyFormData) {
            applyFormData(reapplyPartnerDefaultsOnTypeChange(
                data,
                previousType,
                nextType,
                formDefaults,
                formDefaultFieldKeys,
            ));
            return;
        }

        setData('type', nextType);
    };

    const isForeign = data.type === 'foreign';
    const isPf = data.type === 'pf';
    const isPj = data.type === 'pj';
    const showStateRegistration = useMemo(
        () => partnerTypeRules.showStateRegistration(data),
        [data.type, data.icms_taxpayer_type],
    );

    const { lookup: lookupCnpj, loading: cnpjLoading, lookupError: cnpjLookupError } = useCnpjLookup();
    const { lookup: lookupPartnerDocument, loading: partnerLookupLoading, lookupError: partnerLookupError } = usePartnerDocumentLookup();
    const documentLookupBusy = partnerLookupLoading || cnpjLoading;
    const confirm = useConfirm();
    const formId = useId();
    const primaryAddressTypeName = useMemo(() => resolvePrimaryAddressTypeName(addressTypes), [addressTypes]);
    const secondaryAddressTypeName = useMemo(() => resolveSecondaryAddressTypeName(addressTypes), [addressTypes]);

    const tabFieldMap = useMemo(() => ({
        dados: ['type', 'legal_name', 'document', 'email', 'phone', 'partner_origin_id', 'partner_classification_id', 'addresses'],
        contatos: ['contacts'],
        enderecos: ['addresses'],
        financeiro: ['credit_limit', 'bank_accounts', 'commercial_responsible_id'],
        extras: ['custom_fields'],
    }), []);

    useEffect(() => {
        if (!initialTab) {
            return;
        }

        setActiveTab(initialTab);
    }, [initialTab]);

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
                'modalProps',
                'relatedModalProps',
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
        const tab = firstErrorTab(errors, tabFieldMap);
        if (tab) {
            setActiveTab(tab);
            scrollToFirstError();
        }
    }, [errors, tabFieldMap]);

    const handleDocumentBlur = async () => {
        const digits = data.document?.replace(/\D/g, '') ?? '';
        const expectedLength = isPf ? 11 : isPj ? 14 : 0;

        if (!expectedLength || digits.length !== expectedLength) {
            return;
        }

        if (!isValidBrazilianDocument(digits, isPf ? 'pf' : 'pj')) {
            return;
        }

        const existing = await lookupPartnerDocument(data.document);

        if (existing?.found && existing.partner) {
            const roleLabel = partnerRole?.labelSingular ?? 'parceiro';
            const accepted = await confirm({
                title: 'CPF/CNPJ já cadastrado',
                message: `Este documento pertence a "${existing.partner.name}". Carregar os dados e adicionar como ${roleLabel}?`,
                confirmLabel: 'Carregar dados',
                variant: 'default',
            });

            if (!accepted) {
                return;
            }

            const formData = defaultPartnerFormData(existing.partner, { fixedRoleFlag, fieldSchema });
            formData._existing_partner_id = existing.partner.id;

            if (fixedRoleFlag) {
                formData[fixedRoleFlag] = true;
            }

            if (applyFormData) {
                applyFormData(formData);
            } else {
                Object.entries(formData).forEach(([key, value]) => setData(key, value));
            }

            return;
        }

        if (!isPj) {
            return;
        }

        const hasData = data.legal_name || data.trade_name || (data.addresses?.length > 0 && data.addresses[0]?.street);
        if (hasData) {
            const accepted = await confirm({
                title: 'Atualizar dados com consulta CNPJ?',
                message: 'Os dados já preenchidos serão substituídos pelos retornados da ReceitaWS.',
                confirmLabel: 'Atualizar',
                variant: 'default',
            });
            if (!accepted) {
                return;
            }
        }
        const result = await lookupCnpj(data.document);
        if (!result) {
            return;
        }
        setData('legal_name', result.legal_name ?? data.legal_name);
        setData('trade_name', result.trade_name ?? data.trade_name);
        if (result.email) setData('email', result.email);
        if (result.phone) setData('phone', result.phone);
        if (result.phone_2) setData('phone_2', result.phone_2);
        if (result.state_registration) setData('state_registration', result.state_registration);
        if (result.ind_ie_dest != null && result.ind_ie_dest !== '') {
            setData('ind_ie_dest', String(result.ind_ie_dest));
        }
        if (result.icms_taxpayer_type) {
            setData('icms_taxpayer_type', result.icms_taxpayer_type);
        }
        if (result.legal_nature_code) setData('legal_nature_code', result.legal_nature_code);
        if (result.legal_nature_label) setData('legal_nature_label', result.legal_nature_label);
        if (result.tp_ente_gov != null && result.tp_ente_gov !== '') {
            setData('tp_ente_gov', String(result.tp_ente_gov));
        }
        if (typeof result.is_public_law === 'boolean') setData('is_public_law', result.is_public_law);
        if (typeof result.is_public_company === 'boolean') setData('is_public_company', result.is_public_company);
        if (typeof result.is_simples_nacional === 'boolean') setData('is_simples_nacional', result.is_simples_nacional);
        if (result.address) {
            const addresses = [...(data.addresses || [])];
            if (addresses.length === 0) {
                addresses.push(buildEmptyAddress(addressTypes, true));
            }
            const cnpjAddress = {
                ...result.address,
                zip_code: result.address.zip_code
                    ? formatCep(result.address.zip_code)
                    : (addresses[0]?.zip_code ?? ''),
            };
            addresses[0] = {
                ...addresses[0],
                ...cnpjAddress,
                type: primaryAddressTypeName,
                is_primary: true,
            };
            setData('addresses', addresses);
        }
    };

    const toggleRole = (key) => {
        if (fixedRoleFlag && key === fixedRoleFlag) {
            return;
        }

        setData(key, !data[key]);
    };

    const updateContact = (index, field, value) => {
        let contacts = [...(data.contacts || [])];

        if (field === 'is_primary' && value) {
            contacts = setExclusivePrimary(contacts, index);
        } else {
            contacts[index] = { ...contacts[index], [field]: value };
        }

        setData('contacts', contacts);
    };

    const addContact = () => {
        if (!canAddSecondary(data.contacts, isFilledContact)) {
            return;
        }

        const contacts = data.contacts || [];
        setData('contacts', [...contacts, { ...emptyContact(), is_primary: !hasPrimary(contacts) }]);
    };
    const removeContact = (index) => setData('contacts', (data.contacts || []).filter((_, i) => i !== index));

    const updateAddress = (index, field, value) => {
        let addresses = [...(data.addresses || [])];

        if (field === 'is_primary' && value) {
            addresses = setExclusivePrimary(addresses, index, (_, isPrimary) => (
                isPrimary ? { type: primaryAddressTypeName } : {}
            ));
        } else if (field === 'type' && isPrimaryAddressTypeName(value, addressTypes)) {
            addresses = setExclusivePrimary(addresses, index, () => ({ type: value }));
        } else {
            addresses[index] = { ...addresses[index], [field]: value };

            if (field === 'is_primary' && !value && isPrimaryAddressTypeName(addresses[index].type, addressTypes)) {
                addresses[index].type = secondaryAddressTypeName;
            }

            if (field === 'type' && !isPrimaryAddressTypeName(value, addressTypes) && addresses[index].is_primary) {
                addresses[index].is_primary = false;
            }
        }

        setData('addresses', addresses);
    };

    const patchAddress = (index, patch) => {
        const addresses = [...(data.addresses || [])];
        addresses[index] = { ...addresses[index], ...patch };
        setData('addresses', addresses);
    };

    const addAddress = () => {
        if (!canAddSecondary(data.addresses, isFilledAddress)) {
            return false;
        }

        const addresses = data.addresses || [];
        const isPrimary = !hasPrimary(addresses);
        const newAddress = buildEmptyAddress(addressTypes, isPrimary);

        setData('addresses', [...addresses, newAddress]);

        return true;
    };
    const addAlternativeAddress = () => {
        if (addAddress()) {
            setActiveTab('enderecos');
        }
    };
    const removeAddress = (index) => setData('addresses', (data.addresses || []).filter((_, i) => i !== index));

    const updateBankAccount = (index, field, value) => {
        let bankAccounts = [...(data.bank_accounts || [])];

        if (field === 'is_primary' && value) {
            bankAccounts = setExclusivePrimary(bankAccounts, index);
        } else {
            bankAccounts[index] = { ...bankAccounts[index], [field]: value };
        }

        setData('bank_accounts', bankAccounts);
    };

    const addBankAccount = () => {
        if (!canAddSecondary(data.bank_accounts, isFilledBankAccount)) {
            return;
        }

        const bankAccounts = data.bank_accounts || [];
        setData('bank_accounts', [...bankAccounts, emptyBankAccount(!hasPrimary(bankAccounts))]);
    };
    const removeBankAccount = (index) => setData('bank_accounts', (data.bank_accounts || []).filter((_, i) => i !== index));

    const primaryNameLabel = partnerPrimaryNameLabel(data.type);
    const showTradeName = show('trade_name') && (isPj || fieldSchema?.kind === 'leads');
    const showAdvancedType = show('type') && typeLocked;
    const showAdvancedStatus = show('status');
    const showAdvancedRg = show('identity_document') && isPf;
    const showAdvancedBirthDate = show('birth_date') && isPf;
    const showAdvancedIe = showStateRegistration && show('state_registration');
    const showAdvancedIm = isPj && show('municipal_registration');
    const showAdvancedIcms = show('icms_taxpayer_type') && (isPj || isPf);
    const showAdvancedOrigin = show('partner_origin_id');
    const showAdvancedClassification = show('partner_classification_id');
    const showAdvancedWebsite = show('website');
    const advancedSpans = useMemo(() => {
        const fields = [];

        if (showAdvancedType) {
            fields.push({ key: 'type', prefer: 2, max: 3 });
        }
        if (showAdvancedStatus) {
            fields.push({ key: 'status', prefer: 2, max: 3 });
        }
        if (showAdvancedRg) {
            fields.push({ key: 'rg', prefer: 2, max: 3 });
        }
        if (showAdvancedBirthDate) {
            fields.push({ key: 'birth_date', prefer: 2, max: 3 });
        }
        if (showAdvancedIe) {
            fields.push({ key: 'ie', prefer: 2, max: 3 });
        }
        if (showAdvancedIm) {
            fields.push({ key: 'im', prefer: 2, max: 3 });
        }
        if (showAdvancedIcms) {
            fields.push({ key: 'icms', prefer: 3, max: 4 });
        }
        if (showTradeName) {
            fields.push({ key: 'trade', prefer: 3, max: 5 });
        }
        if (showAdvancedOrigin) {
            fields.push({ key: 'origin', prefer: 3, max: 6 });
        }
        if (showAdvancedClassification) {
            fields.push({ key: 'classification', prefer: 3, max: 6 });
        }
        if (showAdvancedWebsite) {
            fields.push({ key: 'website', prefer: 3, max: 6 });
        }

        return packFormFieldSpans(fields);
    }, [
        showAdvancedType,
        showAdvancedStatus,
        showAdvancedRg,
        showAdvancedBirthDate,
        showAdvancedIe,
        showAdvancedIm,
        showAdvancedIcms,
        showTradeName,
        showAdvancedOrigin,
        showAdvancedClassification,
        showAdvancedWebsite,
    ]);
    const primaryNameError = getFieldError(errors, 'legal_name') || getFieldError(errors, 'name');
    const highlightableErrorRoots = useMemo(
        () => partnerHighlightableErrorRoots(fieldSchema, show),
        [fieldSchema, data.type],
    );
    const showValidationBanner = hasHighlightableFormErrors(errors, highlightableErrorRoots);
    const contactsAddDisabled = !canAddSecondary(data.contacts, isFilledContact);
    const addressesAddDisabled = !canAddSecondary(data.addresses, isFilledAddress);
    const bankAccountsAddDisabled = !canAddSecondary(data.bank_accounts, isFilledBankAccount);
    const showEssentialCreate = useEssentialCreateMode(partnerId);
    const essentialTypeOnRow = show('type') && !typeLocked;
    const essentialDocumentOnRow = (show('document') && !isForeign) || (show('foreign_document') && isForeign);
    const essentialTypeSpan = 2;
    const essentialDocumentSpan = isForeign ? 3 : 2;
    const essentialOccupiedSpan = (essentialTypeOnRow ? essentialTypeSpan : 0)
        + (essentialDocumentOnRow ? essentialDocumentSpan : 0);
    const essentialNameSpan = essentialOccupiedSpan > 0 ? 12 - essentialOccupiedSpan : 12;
    const tabsForShell = visibleTabs;
    const primaryAddressIndex = (data.addresses || []).findIndex((address) => address.is_primary);
    const primaryAddress = primaryAddressIndex >= 0 ? data.addresses[primaryAddressIndex] : null;
    const secondaryAddresses = (data.addresses || []).filter((address) => !address.is_primary);

    return (
        <form id={formId} onSubmit={onSubmit}>
            {showValidationBanner && (
                <FormAlert>Corrija os campos destacados abaixo.</FormAlert>
            )}
            {data._existing_partner_id && (
                <FormAlert tone="info">
                    Cadastro existente carregado. Ao salvar, o novo papel será adicionado a este parceiro — nenhum registro duplicado será criado.
                </FormAlert>
            )}
            <ModuleTabsShell tabs={tabsForShell} activeTab={activeTab} onTabChange={handleTabChange}>
                {activeTab === 'dados' && (
                    <FormLayout className="space-y-4">
                        <FormSection title="Parceiro" icon="id-card" description="Documento, nome e contato. O CNPJ preenche razão social e endereço automaticamente." collapsible={false}>
                            <FormGrid>
                                {show('type') && !typeLocked && (
                                    <FormField label="Tipo" htmlFor="type" required={req('type')} span={essentialTypeSpan} error={getFieldError(errors, 'type')}>
                                        <Select id="type" value={data.type} onChange={(e) => handlePartnerTypeChange(e.target.value)} hasError={Boolean(getFieldError(errors, 'type'))}>
                                            {typeOptions.map(([value, label]) => (
                                                <option key={value} value={value}>{label}</option>
                                            ))}
                                        </Select>
                                    </FormField>
                                )}
                                {show('document') && !isForeign && (
                                    <FormField
                                        label={isPf ? 'CPF' : 'CNPJ'}
                                        htmlFor="document"
                                        required={req('document')}
                                        span={essentialDocumentSpan}
                                        error={getFieldError(errors, 'document') || partnerLookupError || cnpjLookupError}
                                    >
                                        <div className="relative">
                                            <MaskedInput
                                                id="document"
                                                mask={isPf ? MASKS.cpf : MASKS.cnpj}
                                                className={`block w-full${documentLookupBusy ? ' pr-8' : ''}`}
                                                value={data.document}
                                                onChange={(e) => {
                                                    setData('document', e.target.value);
                                                    if (data._existing_partner_id) {
                                                        setData('_existing_partner_id', null);
                                                    }
                                                }}
                                                onBlur={handleDocumentBlur}
                                                hasError={Boolean(getFieldError(errors, 'document') || partnerLookupError || cnpjLookupError)}
                                                aria-busy={documentLookupBusy}
                                            />
                                            {documentLookupBusy && (
                                                <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                                    <i className="fa-solid fa-spinner fa-spin" />
                                                </span>
                                            )}
                                        </div>
                                    </FormField>
                                )}
                                {show('foreign_document') && isForeign && (
                                    <FormField label="Documento estrangeiro" htmlFor="foreign_document" required={req('foreign_document')} span={essentialDocumentSpan}>
                                        <TextInput id="foreign_document" className="block w-full" value={data.foreign_document} onChange={(e) => setData('foreign_document', e.target.value)} />
                                    </FormField>
                                )}
                                {show('legal_name') && (
                                    <FormField
                                        label={primaryNameLabel}
                                        htmlFor="legal_name"
                                        required={req('legal_name')}
                                        span={essentialNameSpan}
                                        error={primaryNameError}
                                    >
                                        <TextInput id="legal_name" className="block w-full" value={data.legal_name} onChange={(e) => setData('legal_name', e.target.value)} hasError={Boolean(primaryNameError)} />
                                    </FormField>
                                )}
                                {show('email') && (
                                    <FormField label="E-mail" htmlFor="email" required={req('email')} span={6} error={getFieldError(errors, 'email')}>
                                        <TextInput id="email" type="email" className="block w-full" value={data.email} onChange={(e) => setData('email', e.target.value)} hasError={Boolean(getFieldError(errors, 'email'))} />
                                    </FormField>
                                )}
                                {show('phone') && (
                                    <FormField label="Telefone" htmlFor="phone" required={req('phone')} span={showEssentialCreate ? 4 : 2} error={getFieldError(errors, 'phone')}>
                                        <MaskedInput id="phone" mask={MASKS.phone} className="block w-full" value={data.phone} onChange={(e) => setData('phone', e.target.value)} hasError={Boolean(getFieldError(errors, 'phone'))} />
                                    </FormField>
                                )}
                                {!showEssentialCreate && show('whatsapp') && (
                                    <FormField label="WhatsApp" htmlFor="whatsapp" span={2} error={getFieldError(errors, 'whatsapp')}>
                                        <WhatsAppInput
                                            id="whatsapp"
                                            phone={data.whatsapp}
                                            countryCode={data.whatsapp_country_code ?? '55'}
                                            onPhoneChange={(value) => setData('whatsapp', value)}
                                            onCountryChange={(value) => setData('whatsapp_country_code', value)}
                                            hasError={Boolean(getFieldError(errors, 'whatsapp'))}
                                        />
                                    </FormField>
                                )}
                                {!showEssentialCreate && show('phone_2') && (
                                    <FormField label="Telefone 2" htmlFor="phone_2" span={2} error={getFieldError(errors, 'phone_2')}>
                                        <MaskedInput id="phone_2" mask={MASKS.phone} className="block w-full" value={data.phone_2 ?? ''} onChange={(e) => setData('phone_2', e.target.value)} hasError={Boolean(getFieldError(errors, 'phone_2'))} />
                                    </FormField>
                                )}
                            </FormGrid>
                        </FormSection>

                        {showFieldTechnicianToggle && (
                            <FormSection
                                title="Field Service"
                                icon="hard-hat"
                                description="Marque se este funcionário executa visitas e usa o app do técnico."
                                collapsible={false}
                            >
                                <label className="flex items-center gap-2 text-sm font-medium text-gray-800 dark:text-gray-200">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(data.is_field_technician)}
                                        onChange={(e) => setData('is_field_technician', e.target.checked)}
                                    />
                                    Técnico de campo
                                </label>
                                {data.is_field_technician && (
                                    <p className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                                        Usuário do app e licença ficam na aba &quot;Técnico de campo&quot;.
                                    </p>
                                )}
                            </FormSection>
                        )}

                        {!showEssentialCreate && show('addresses') && (
                            <FormSection
                                title="Endereço principal"
                                icon="location-dot"
                                tone="emerald"
                                description="CEP preenche rua, bairro, cidade e UF. Endereços de entrega ou cobrança ficam na aba Endereços."
                                collapsible={false}
                            >
                                {primaryAddress ? (
                                    <>
                                        <AddressFields
                                            address={primaryAddress}
                                            index={primaryAddressIndex}
                                            onChange={updateAddress}
                                            onPatch={patchAddress}
                                            errors={errors}
                                            addressTypes={addressTypes}
                                            brazilianStates={brazilianStates}
                                            hideType
                                        />
                                    </>
                                ) : (
                                    <SecondaryButton type="button" onClick={addAddress}>
                                        Adicionar endereço
                                    </SecondaryButton>
                                )}
                            </FormSection>
                        )}

                        <FormAdvancedSection
                            description={showEssentialCreate
                                ? 'Endereço, WhatsApp, classificação, papéis e demais campos.'
                                : 'Classificação, papéis, RG e demais campos.'}
                            defaultOpen={!showEssentialCreate}
                        >
                                <div className="space-y-4">
                                    {showEssentialCreate && show('addresses') && (
                                        <FormSection
                                            title="Endereço principal"
                                            icon="location-dot"
                                            tone="emerald"
                                            description="Opcional no cadastro rápido. CEP preenche rua, bairro, cidade e UF."
                                            collapsible={false}
                                        >
                                            {primaryAddress ? (
                                                <AddressFields
                                                    address={primaryAddress}
                                                    index={primaryAddressIndex}
                                                    onChange={updateAddress}
                                                    onPatch={patchAddress}
                                                    errors={errors}
                                                    addressTypes={addressTypes}
                                                    brazilianStates={brazilianStates}
                                                    hideType
                                                />
                                            ) : (
                                                <SecondaryButton type="button" onClick={addAddress}>
                                                    Adicionar endereço
                                                </SecondaryButton>
                                            )}
                                        </FormSection>
                                    )}
                                    {(showEssentialCreate && (show('whatsapp') || show('phone_2'))) && (
                                        <FormGrid>
                                            {show('whatsapp') && (
                                                <FormField label="WhatsApp" htmlFor="whatsapp" span={6} error={getFieldError(errors, 'whatsapp')}>
                                                    <WhatsAppInput
                                                        id="whatsapp"
                                                        phone={data.whatsapp}
                                                        countryCode={data.whatsapp_country_code ?? '55'}
                                                        onPhoneChange={(value) => setData('whatsapp', value)}
                                                        onCountryChange={(value) => setData('whatsapp_country_code', value)}
                                                        hasError={Boolean(getFieldError(errors, 'whatsapp'))}
                                                    />
                                                </FormField>
                                            )}
                                            {show('phone_2') && (
                                                <FormField label="Telefone 2" htmlFor="phone_2" span={6} error={getFieldError(errors, 'phone_2')}>
                                                    <MaskedInput id="phone_2" mask={MASKS.phone} className="block w-full" value={data.phone_2 ?? ''} onChange={(e) => setData('phone_2', e.target.value)} hasError={Boolean(getFieldError(errors, 'phone_2'))} />
                                                </FormField>
                                            )}
                                        </FormGrid>
                                    )}
                                    <FormGrid>
                                        {showAdvancedType && (
                                            <FormField label="Tipo" htmlFor="type" span={advancedSpans.type ?? 2}>
                                                <p className="py-2 text-sm text-gray-700 dark:text-gray-200">
                                                    {partnerTypeLabels[data.type] ?? data.type}
                                                </p>
                                            </FormField>
                                        )}
                                        {showAdvancedStatus && (
                                            <FormField label="Situação" htmlFor="status" required={req('status')} span={advancedSpans.status ?? 2} error={getFieldError(errors, 'status')}>
                                                <Select id="status" value={data.status} onChange={(e) => setData('status', e.target.value)} hasError={Boolean(getFieldError(errors, 'status'))}>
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
                                        )}
                                        {showAdvancedRg && (
                                            <FormField label="RG" htmlFor="identity_document" span={advancedSpans.rg ?? 2}>
                                                <TextInput id="identity_document" className="block w-full" value={data.identity_document ?? ''} onChange={(e) => setData('identity_document', e.target.value)} />
                                            </FormField>
                                        )}
                                        {showAdvancedBirthDate && (
                                            <FormField label="Data de nascimento" htmlFor="birth_date" span={advancedSpans.birth_date ?? 2} error={getFieldError(errors, 'birth_date')}>
                                                <TextInput
                                                    id="birth_date"
                                                    type="date"
                                                    className="block w-full"
                                                    value={data.birth_date ?? ''}
                                                    onChange={(e) => setData('birth_date', e.target.value)}
                                                    hasError={Boolean(getFieldError(errors, 'birth_date'))}
                                                />
                                            </FormField>
                                        )}
                                        {showAdvancedIe && (
                                            <FormField label="IE" htmlFor="state_registration" span={advancedSpans.ie ?? 2}>
                                                <TextInput id="state_registration" className="block w-full" value={data.state_registration ?? ''} onChange={(e) => setData('state_registration', e.target.value)} />
                                            </FormField>
                                        )}
                                        {showAdvancedIm && (
                                            <FormField label="IM" htmlFor="municipal_registration" span={advancedSpans.im ?? 2}>
                                                <TextInput id="municipal_registration" className="block w-full" value={data.municipal_registration ?? ''} onChange={(e) => setData('municipal_registration', e.target.value)} />
                                            </FormField>
                                        )}
                                        {showAdvancedIcms && (
                                            <FormField label="Contribuinte" htmlFor="icms_taxpayer_type" span={advancedSpans.icms ?? 3}>
                                                <Select id="icms_taxpayer_type" value={data.icms_taxpayer_type ?? ''} onChange={(e) => setData('icms_taxpayer_type', e.target.value)} allowEmpty>
                                                    {Object.entries(icmsTaxpayerTypeLabels).map(([value, label]) => (
                                                        <option key={value} value={value}>{label}</option>
                                                    ))}
                                                </Select>
                                            </FormField>
                                        )}
                                        {showTradeName && (
                                            <FormField label={isPj ? 'Nome fantasia' : 'Empresa / nome comercial'} htmlFor="trade_name" span={advancedSpans.trade ?? 4}>
                                                <TextInput id="trade_name" className="block w-full" value={data.trade_name} onChange={(e) => setData('trade_name', e.target.value)} />
                                            </FormField>
                                        )}
                                        {showAdvancedOrigin && (
                                            <FormField label="Origem / canal" htmlFor="partner_origin_id" span={advancedSpans.origin ?? 3} error={getFieldError(errors, 'partner_origin_id')}>
                                                <EntityRelationField
                                                    relationKey="partnerOrigin"
                                                    id="partner_origin_id"
                                                    value={data.partner_origin_id ?? ''}
                                                    onChange={(val) => setData('partner_origin_id', val || null)}
                                                    options={partnerOrigins}
                                                    hasError={Boolean(getFieldError(errors, 'partner_origin_id'))}
                                                    allowEmpty
                                                />
                                            </FormField>
                                        )}
                                        {showAdvancedClassification && (
                                            <FormField label="Classificação" htmlFor="partner_classification_id" span={advancedSpans.classification ?? 3} error={getFieldError(errors, 'partner_classification_id')}>
                                                <EntityRelationField
                                                    relationKey="partnerClassification"
                                                    id="partner_classification_id"
                                                    value={data.partner_classification_id ?? ''}
                                                    onChange={(val) => setData('partner_classification_id', val || null)}
                                                    options={partnerClassifications}
                                                    hasError={Boolean(getFieldError(errors, 'partner_classification_id'))}
                                                    allowEmpty
                                                />
                                            </FormField>
                                        )}
                                        {showAdvancedWebsite && (
                                            <FormField label="Site" htmlFor="website" span={advancedSpans.website ?? 4}>
                                                <TextInput id="website" type="url" className="block w-full" value={data.website ?? ''} onChange={(e) => setData('website', e.target.value)} />
                                            </FormField>
                                        )}
                                    </FormGrid>

                                    {!partnerRole && (
                                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                            {Object.entries(partnerRoleLabels)
                                                .filter(([key]) => Boolean(data[key]) || companyModules.has(partnerRoleModulesForFlag(key)))
                                                .map(([key, label]) => (
                                                <FormChoiceChip
                                                    key={key}
                                                    label={label}
                                                    icon={partnerRoleIcons[key]}
                                                    tone="violet"
                                                    checked={Boolean(data[key])}
                                                    onChange={() => toggleRole(key)}
                                                />
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </FormAdvancedSection>
                    </FormLayout>
                )}

                {activeTab === 'contatos' && (
                    <FormLayout>
                        <FormCollectionPanel
                            items={data.contacts}
                            emptyIcon="address-book"
                            emptyTitle="Nenhum contato cadastrado"
                            emptyMessage="Adicione contatos adicionais além do contato principal."
                            addLabel="Adicionar contato"
                            onAdd={addContact}
                            addDisabled={contactsAddDisabled}
                        >
                            {(data.contacts || []).map((contact, index) => (
                                <FormRepeatableCard
                                    key={index}
                                    title={`Contato ${index + 1}`}
                                    icon="user"
                                    tone="sky"
                                    onRemove={() => removeContact(index)}
                                    badge={contact.is_primary ? (
                                        <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-medium text-sky-700 dark:bg-sky-950 dark:text-sky-300">
                                            Principal
                                        </span>
                                    ) : null}
                                >
                                    <FormGrid>
                                        <FormField label="Nome *" span={3}>
                                            <TextInput className="block w-full" value={contact.name} onChange={(e) => updateContact(index, 'name', e.target.value)} />
                                        </FormField>
                                        <FormField label="Função / tipo" span={2}>
                                            <EntityRelationField
                                                relationKey="contactType"
                                                value={contact.role ?? ''}
                                                onChange={(val) => updateContact(index, 'role', val)}
                                                options={contactTypes}
                                                allowEmpty
                                            />
                                        </FormField>
                                        <FormField label="E-mail" span={3}>
                                            <TextInput type="email" className="block w-full" value={contact.email} onChange={(e) => updateContact(index, 'email', e.target.value)} />
                                        </FormField>
                                        <FormField label="Telefone" span={2}>
                                            <MaskedInput mask={MASKS.phone} className="block w-full" value={contact.phone} onChange={(e) => updateContact(index, 'phone', e.target.value)} />
                                        </FormField>
                                        <FormField label="WhatsApp" span={3}>
                                            <WhatsAppInput
                                                phone={contact.whatsapp ?? ''}
                                                countryCode={contact.whatsapp_country_code ?? '55'}
                                                onPhoneChange={(value) => updateContact(index, 'whatsapp', value)}
                                                onCountryChange={(value) => updateContact(index, 'whatsapp_country_code', value)}
                                            />
                                        </FormField>
                                        <div className="col-span-12 md:col-span-4">
                                            <ToggleSwitch
                                                label="Contato principal"
                                                checked={Boolean(contact.is_primary)}
                                                onChange={(checked) => updateContact(index, 'is_primary', checked)}
                                            />
                                        </div>
                                    </FormGrid>
                                </FormRepeatableCard>
                            ))}
                        </FormCollectionPanel>
                        {contactsAddDisabled && (
                            <p className="text-sm text-amber-700 dark:text-amber-300">
                                Marque um contato como principal antes de adicionar outros.
                            </p>
                        )}
                    </FormLayout>
                )}

                {activeTab === 'enderecos' && (
                    <FormLayout>
                        <FormCollectionPanel
                            items={secondaryAddresses}
                            emptyIcon="location-dot"
                            emptyTitle="Nenhum endereço alternativo"
                            emptyMessage="O endereço principal fica na aba Dados gerais. Cadastre aqui entrega, cobrança ou correspondência."
                            addLabel="Adicionar endereço"
                            onAdd={addAddress}
                            addDisabled={addressesAddDisabled}
                        >
                            {(data.addresses || []).map((address, index) => (
                                address.is_primary ? null : (
                                    <FormRepeatableCard
                                        key={index}
                                        title={`Endereço ${index + 1}`}
                                        icon="location-dot"
                                        tone="emerald"
                                        onRemove={() => removeAddress(index)}
                                    >
                                        <AddressFields
                                            address={address}
                                            index={index}
                                            onChange={updateAddress}
                                            onPatch={patchAddress}
                                            errors={errors}
                                            addressTypes={addressTypes}
                                            brazilianStates={brazilianStates}
                                        />
                                        <div className="mt-3">
                                            <ToggleSwitch
                                                label="Tornar endereço principal"
                                                checked={Boolean(address.is_primary)}
                                                onChange={(checked) => updateAddress(index, 'is_primary', checked)}
                                            />
                                        </div>
                                    </FormRepeatableCard>
                                )
                            ))}
                        </FormCollectionPanel>
                        {addressesAddDisabled && (
                            <p className="text-sm text-amber-700 dark:text-amber-300">
                                Preencha o endereço principal na aba Dados gerais antes de adicionar outros.
                            </p>
                        )}
                    </FormLayout>
                )}

                {activeTab === 'financeiro' && (
                    <FormLayout className="space-y-4">
                        {(show('credit_limit') || show('allow_credit_exceed') || show('commercial_responsible_id')) && (
                        <FormSection title="Crédito e cobrança" icon="coins" tone="amber" description="Limite, responsável e política de crédito." collapsible={false}>
                            <FormGrid>
                                {show('credit_limit') && (
                                <FormField label="Limite de crédito" htmlFor="credit_limit" span={3} error={getFieldError(errors, 'credit_limit')}>
                                    <CurrencyInput id="credit_limit" value={data.credit_limit ?? ''} onChange={(e) => setData('credit_limit', e.target.value)} hasError={Boolean(getFieldError(errors, 'credit_limit'))} />
                                </FormField>
                                )}
                                {show('commercial_responsible_id') && (
                                    <FormField label="Vendedor responsável" htmlFor="commercial_responsible_id" span={5}>
                                        <EntityRelationField
                                            relationKey="commercialResponsible"
                                            id="commercial_responsible_id"
                                            value={data.commercial_responsible_id ?? ''}
                                            onChange={(val) => setData('commercial_responsible_id', val || null)}
                                            options={commercialResponsibles}
                                            allowEmpty
                                        />
                                    </FormField>
                                )}
                                {show('allow_credit_exceed') && (
                                <div className="col-span-12 lg:col-span-4">
                                    <ToggleSwitch
                                        label="Permitir exceder limite de crédito"
                                        checked={Boolean(data.allow_credit_exceed)}
                                        onChange={(checked) => setData('allow_credit_exceed', checked)}
                                    />
                                </div>
                                )}
                            </FormGrid>
                        </FormSection>
                        )}

                        {show('bank_accounts') && (
                        <FormSection title="Contas bancárias" icon="building-columns" tone="emerald" description="Contas para pagamentos e recebimentos." collapsible={false}>
                            <FormCollectionPanel
                                items={data.bank_accounts}
                                emptyIcon="building-columns"
                                emptyTitle="Nenhuma conta bancária cadastrada"
                                emptyMessage="Cadastre a conta principal e, depois, contas adicionais para pagamentos e recebimentos."
                                addLabel="Adicionar conta bancária"
                                onAdd={addBankAccount}
                                addDisabled={bankAccountsAddDisabled}
                            >
                                {(data.bank_accounts || []).map((account, index) => (
                                    <FormRepeatableCard
                                        key={index}
                                        title={`Conta ${index + 1}`}
                                        icon="building-columns"
                                        tone="emerald"
                                        onRemove={() => removeBankAccount(index)}
                                        badge={account.is_primary ? (
                                            <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                                Principal
                                            </span>
                                        ) : null}
                                    >
                                        <FormGrid>
                                            <FormField label="Código banco" span={1}>
                                                <TextInput className="block w-full" value={account.bank_code} onChange={(e) => updateBankAccount(index, 'bank_code', e.target.value)} />
                                            </FormField>
                                            <FormField label="Agência" span={2}>
                                                <TextInput className="block w-full" value={account.agency} onChange={(e) => updateBankAccount(index, 'agency', e.target.value)} />
                                            </FormField>
                                            <FormField label="Conta" span={2}>
                                                <TextInput className="block w-full" value={account.account_number} onChange={(e) => updateBankAccount(index, 'account_number', e.target.value)} />
                                            </FormField>
                                            <FormField label="Tipo" span={2}>
                                                <Select value={account.account_type} onChange={(e) => updateBankAccount(index, 'account_type', e.target.value)}>
                                                    <option value="checking">Corrente</option>
                                                    <option value="savings">Poupança</option>
                                                </Select>
                                            </FormField>
                                            <FormField label="Nome do banco" span={3}>
                                                <TextInput className="block w-full" value={account.bank_name} onChange={(e) => updateBankAccount(index, 'bank_name', e.target.value)} />
                                            </FormField>
                                            <FormField label="Chave PIX" span={2}>
                                                <TextInput className="block w-full" value={account.pix_key} onChange={(e) => updateBankAccount(index, 'pix_key', e.target.value)} />
                                            </FormField>
                                            <div className="col-span-12">
                                                <ToggleSwitch
                                                    label="Conta principal"
                                                    checked={Boolean(account.is_primary)}
                                                    onChange={(checked) => updateBankAccount(index, 'is_primary', checked)}
                                                />
                                            </div>
                                        </FormGrid>
                                    </FormRepeatableCard>
                                ))}
                            </FormCollectionPanel>
                            {bankAccountsAddDisabled && (
                                <p className="mt-2 text-sm text-amber-700 dark:text-amber-300">
                                    Marque uma conta como principal antes de adicionar outras.
                                </p>
                            )}
                        </FormSection>
                        )}
                    </FormLayout>
                )}

                {activeTab === 'fiscal' && (
                    <FormLayout className="space-y-4">
                        <FormSection title="Identificação fiscal" icon="percent" description="Preenchido automaticamente na consulta CNPJ (ReceitaWS + catálogo de natureza jurídica)." collapsible={false}>
                            <FormGrid>
                                <FormField label="Indicador IE destinatário (indIEDest)" span={4}>
                                    <Select
                                        value={data.ind_ie_dest != null && data.ind_ie_dest !== '' ? String(data.ind_ie_dest) : ''}
                                        onChange={(e) => {
                                            const value = e.target.value;
                                            setData('ind_ie_dest', value);
                                            const icmsMap = { 1: 'contribuinte', 2: 'isento', 9: 'nao_contribuinte' };
                                            if (value && icmsMap[value]) {
                                                setData('icms_taxpayer_type', icmsMap[value]);
                                            }
                                        }}
                                        allowEmpty
                                        emptyLabel="Selecione"
                                    >
                                        {Object.entries(indIeDestLabels).map(([value, label]) => (
                                            <option key={value} value={value}>{label}</option>
                                        ))}
                                    </Select>
                                </FormField>
                                <FormField label="Ente governamental (tpEnteGov)" span={8} hint="Tag oficial LC 214 / gCompraGov. Deixe vazio para setor privado.">
                                    <Select
                                        value={data.tp_ente_gov != null && data.tp_ente_gov !== '' ? String(data.tp_ente_gov) : ''}
                                        onChange={(e) => setData('tp_ente_gov', e.target.value)}
                                        allowEmpty
                                        emptyLabel="Setor privado"
                                        className="block w-full"
                                    >
                                        {Object.entries(tpEnteGovLabels).map(([value, label]) => (
                                            <option key={value} value={value}>{label}</option>
                                        ))}
                                    </Select>
                                </FormField>
                                <FormField label="Natureza jurídica (código)" span={3}>
                                    <TextInput className="block w-full" value={data.legal_nature_code ?? ''} onChange={(e) => setData('legal_nature_code', e.target.value)} />
                                </FormField>
                                <FormField label="Descrição da natureza jurídica" span={9}>
                                    <TextInput className="block w-full" value={data.legal_nature_label ?? ''} onChange={(e) => setData('legal_nature_label', e.target.value)} />
                                </FormField>
                                <FormField label="NIF (exterior)" span={3}>
                                    <TextInput className="block w-full" value={data.nif ?? ''} onChange={(e) => setData('nif', e.target.value)} />
                                </FormField>
                                <FormField label="SUFRAMA" span={3}>
                                    <TextInput className="block w-full" value={data.suframa ?? ''} onChange={(e) => setData('suframa', e.target.value)} />
                                </FormField>
                                <div className="col-span-12">
                                    <ToggleGroup title="Indicadores fiscais" description="Marque o que se aplica a este parceiro na emissão e nas retenções.">
                                        <ToggleOption
                                            label="Consumidor final"
                                            description="Operações destinadas ao consumidor final, inclusive para DIFAL."
                                            checked={Boolean(data.ind_final)}
                                            onChange={(checked) => setData('ind_final', checked)}
                                        />
                                        <ToggleOption
                                            label="Retém ISS na fonte"
                                            description="O tomador retém o ISS na nota de serviço."
                                            checked={Boolean(data.withholds_iss)}
                                            onChange={(checked) => setData('withholds_iss', checked)}
                                        />
                                        <ToggleOption
                                            label="Simples Nacional"
                                            checked={Boolean(data.is_simples_nacional)}
                                            onChange={(checked) => setData('is_simples_nacional', checked)}
                                        />
                                        <ToggleOption
                                            label="Contribuinte IBS/CBS"
                                            description="Sujeito aos tributos da reforma tributária."
                                            checked={Boolean(data.is_ibscbs_taxpayer)}
                                            onChange={(checked) => setData('is_ibscbs_taxpayer', checked)}
                                        />
                                        <ToggleOption
                                            label="Pessoa jurídica de direito público"
                                            checked={Boolean(data.is_public_law)}
                                            onChange={(checked) => setData('is_public_law', checked)}
                                        />
                                        <ToggleOption
                                            label="Empresa pública ou sociedade de economia mista"
                                            checked={Boolean(data.is_public_company)}
                                            onChange={(checked) => setData('is_public_company', checked)}
                                        />
                                    </ToggleGroup>
                                </div>
                            </FormGrid>
                        </FormSection>
                    </FormLayout>
                )}

                {activeTab === 'foto' && (
                    <FormSection title="Foto" icon="camera" tone="sky" description="Arraste imagens de identificação. Clique no nome para renomear." collapsible={false}>
                        <AttachmentManager
                            attachments={attachments}
                            storeRoute="partners.attachments.store"
                            storeParams={partnerId}
                            collection="photos"
                            accept="image/*"
                            disabled={!partnerId}
                            disabledMessage="Salve o cadastro para enviar a foto."
                            emptyMessage="Nenhuma foto enviada."
                        />
                    </FormSection>
                )}

                {activeTab === 'anexos' && (
                    <FormSection title="Anexos" icon="paperclip" description="Documentos do cadastro. Arraste, visualize e clique no nome para renomear." collapsible={false}>
                        <AttachmentManager
                            attachments={attachments}
                            storeRoute="partners.attachments.store"
                            storeParams={partnerId}
                            collection="documents"
                            accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip,image/*"
                            disabled={!partnerId}
                            disabledMessage="Salve o cadastro para enviar anexos."
                            emptyMessage="Nenhum anexo enviado."
                        />
                    </FormSection>
                )}

                {activeTab === 'field_tecnico' && showFieldTechnicianToggle && (
                    <FormSection title="Técnico de campo" icon="hard-hat" description="Vínculo de login e licença para o app mobile." collapsible={false}>
                        <FormGrid>
                            <FormField
                                label="Usuário do tenant (app mobile)"
                                htmlFor="field_technician_tenant_member"
                                span={12}
                                error={getFieldError(errors, 'field_technician.tenant_member_id')}
                            >
                                <Select
                                    id="field_technician_tenant_member"
                                    value={data.field_technician?.tenant_member_id ?? ''}
                                    onChange={(e) => setData('field_technician', {
                                        ...data.field_technician,
                                        tenant_member_id: e.target.value,
                                    })}
                                    hasError={Boolean(getFieldError(errors, 'field_technician.tenant_member_id'))}
                                >
                                    <option value="">Sem vínculo de login</option>
                                    {tenantMemberOptions.map((member) => (
                                        <option key={member.id} value={member.id}>{member.label}</option>
                                    ))}
                                </Select>
                            </FormField>
                        </FormGrid>
                        <label className="mt-4 flex items-center gap-2 text-sm font-medium text-gray-800 dark:text-gray-200">
                            <input
                                type="checkbox"
                                checked={data.field_technician?.license_active ?? true}
                                onChange={(e) => setData('field_technician', {
                                    ...data.field_technician,
                                    license_active: e.target.checked,
                                })}
                            />
                            Licença ativa
                        </label>
                    </FormSection>
                )}

                {activeTab === 'observacoes' && (
                    <FormSection title="Observações" icon="comment" tone="amber" description="Notas visíveis e internas." collapsible={false}>
                        <FormGrid>
                            <FormField label="Observações" htmlFor="public_notes" span={12}>
                                <textarea id="public_notes" rows={4} value={data.public_notes ?? ''} onChange={(e) => setData('public_notes', e.target.value)} className={textareaClasses} />
                            </FormField>
                            <FormField label="Observações internas" htmlFor="internal_notes" span={12}>
                                <textarea id="internal_notes" rows={4} value={data.internal_notes ?? ''} onChange={(e) => setData('internal_notes', e.target.value)} className={textareaClasses} />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'extras' && (
                    <FormSection title="Campos extras" icon="sliders" tone="violet" description="Campos personalizados deste cadastro." collapsible={false}>
                        <CustomFieldsPanel
                            definitions={customFieldDefinitions}
                            values={data.custom_fields || {}}
                            onChange={(values) => setData('custom_fields', values)}
                            errors={errors}
                        />
                    </FormSection>
                )}

                {relatedTabIds.has(activeTab) && (
                    <RelatedRecordsTabSection
                        activeTab={activeTab}
                        relatedTabs={relatedTabs}
                        relatedTabProps={relatedTabProps}
                        listReloadExtras={listReloadExtras}
                        relatedModalProps={relatedModalProps}
                    />
                )}
            </ModuleTabsShell>

            <FormActions
                formId={formId}
                processing={processing}
                submitLabel={submitLabel}
                onCancel={onCancel}
                cancelHref={cancelHref}
            />
        </form>
    );
}

export function defaultPartnerFormData(partner = null, options = {}) {
    const { fixedRoleFlag = null, fieldSchema = null, formDefaults = null } = options;
    const data = {
        type: defaultPartnerType(fieldSchema, partner),
        name: partner?.name ?? '',
        legal_name: partner?.legal_name ?? partner?.name ?? '',
        trade_name: partner?.trade_name ?? '',
        document: partner?.document ?? '',
        foreign_document: partner?.foreign_document ?? '',
        state_registration: partner?.state_registration ?? '',
        municipal_registration: partner?.municipal_registration ?? '',
        identity_document: partner?.identity_document ?? '',
        birth_date: partner?.birth_date?.slice?.(0, 10) ?? partner?.birth_date ?? '',
        icms_taxpayer_type: partner?.icms_taxpayer_type ?? '',
        ind_ie_dest: partner?.ind_ie_dest ?? '',
        ind_final: partner?.ind_final ?? false,
        withholds_iss: partner?.withholds_iss ?? false,
        is_simples_nacional: partner?.is_simples_nacional ?? false,
        is_ibscbs_taxpayer: partner?.is_ibscbs_taxpayer ?? false,
        tp_ente_gov: partner?.tp_ente_gov ?? '',
        legal_nature_code: partner?.legal_nature_code ?? '',
        legal_nature_label: partner?.legal_nature_label ?? '',
        is_public_law: partner?.is_public_law ?? false,
        is_public_company: partner?.is_public_company ?? false,
        nif: partner?.nif ?? '',
        suframa: partner?.suframa ?? '',
        website: partner?.website ?? '',
        phone_2: partner?.phone_2 ?? '',
        email: partner?.email ?? '',
        phone: partner?.phone ?? '',
        whatsapp: partner?.whatsapp ?? '',
        whatsapp_country_code: partner?.whatsapp_country_code ?? '55',
        credit_limit: partner?.credit_limit ?? '',
        allow_credit_exceed: partner?.allow_credit_exceed ?? false,
        commercial_responsible_id: partner?.commercial_responsible_id ?? null,
        partner_origin_id: partner?.partner_origin_id ?? null,
        partner_classification_id: partner?.partner_classification_id ?? null,
        public_notes: partner?.public_notes ?? '',
        internal_notes: partner?.internal_notes ?? '',
        attachment_notes: '',
        status: partner?.status ?? 'active',
        is_lead: partner?.is_lead ?? false,
        is_client: partner?.is_client ?? false,
        is_supplier: partner?.is_supplier ?? false,
        is_carrier: partner?.is_carrier ?? false,
        is_representative: partner?.is_representative ?? false,
        is_employee: partner?.is_employee ?? false,
        contacts: partner?.contacts?.map((c) => ({
            name: c.name,
            role: c.role ?? '',
            email: c.email ?? '',
            phone: c.phone ?? '',
            whatsapp: c.whatsapp ?? '',
            whatsapp_country_code: c.whatsapp_country_code ?? '55',
            is_primary: c.is_primary ?? false,
        })) ?? [],
        addresses: partner?.addresses?.length
            ? partner.addresses.map((a) => ({
                type: normalizeAddressType(a.type ?? ''),
                zip_code: a.zip_code ?? '',
                street: a.street ?? '',
                number: a.number ?? '',
                complement: a.complement ?? '',
                neighborhood: a.neighborhood ?? '',
                city: a.city ?? '',
                state: a.state ?? '',
                ibge_code: a.ibge_code ?? '',
                country: a.country ?? 'BR',
                is_primary: a.is_primary ?? false,
            }))
            : [buildEmptyAddress([], true)],
        bank_accounts: partner?.bank_accounts?.map((b) => ({
            bank_code: b.bank_code ?? '',
            bank_name: b.bank_name ?? '',
            agency: b.agency ?? '',
            account_number: b.account_number ?? '',
            account_type: b.account_type ?? 'checking',
            pix_key: b.pix_key ?? '',
            is_primary: b.is_primary ?? false,
        })) ?? [],
        custom_fields: partner?.custom_fields ?? {},
        _existing_partner_id: partner?._existing_partner_id ?? null,
        is_field_technician: Boolean(partner?.field_technician),
        field_technician: {
            tenant_member_id: partner?.field_technician?.tenant_member_id ?? '',
            license_active: partner?.field_technician?.license_active ?? true,
        },
    };

    if (fixedRoleFlag && !partner) {
        data[fixedRoleFlag] = true;
    }

    let result = omitHiddenPartnerRoleFields(data, fieldSchema);

    if (!partner && formDefaults) {
        result = mergePartnerFormDefaults(result, formDefaults, result.type);
    }

    return result;
}
