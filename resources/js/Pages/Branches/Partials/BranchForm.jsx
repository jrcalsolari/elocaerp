import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import MaskedInput from '@/Components/Form/MaskedInput';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import { brazilianStates } from '@/config/brazilianStates';
import { codedOptionLabel } from '@/config/formClasses';
import { crtOptions, taxRegimeOptions } from '@/config/fiscalBranchOptions';
import { useCepLookup } from '@/hooks/useCepLookup';
import { useCnpjLookup } from '@/hooks/useCnpjLookup';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { firstErrorTab, formatCep, getFieldError, MASKS, scrollToFirstError } from '@/utils/formErrors';
import BranchAttendanceTab, { defaultAttendancePayload } from '@/Pages/Branches/Partials/BranchAttendanceTab';
import BranchCertificateTab from '@/Pages/Branches/Partials/BranchCertificateTab';
import { useForm } from '@inertiajs/react';
import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';

const branchTabs = [
    { id: 'dados', label: 'Dados', icon: 'building' },
    { id: 'endereco', label: 'Endereço', icon: 'location-dot' },
    { id: 'fiscal', label: 'Fiscal', icon: 'file-invoice' },
    { id: 'certificado', label: 'Certificado', icon: 'file-certificate' },
    { id: 'locacao', label: 'Locação', icon: 'key' },
    { id: 'atendimento', label: 'Atendimento', icon: 'clock' },
    { id: 'tributos', label: 'Tributos', icon: 'percent' },
];

function emptyToNull(value) {
    return value === '' || value === undefined ? null : value;
}

function numericOrNull(value) {
    return value === '' || value === undefined || value === null ? null : Number(value);
}

function branchFormData(record = null) {
    const address = record?.address ?? {};

    return {
        name: record?.name ?? '',
        trade_name: record?.trade_name ?? '',
        document: record?.document ?? '',
        email: record?.email ?? '',
        phone: record?.phone ?? '',
        is_main: record?.is_main ?? false,
        active: record?.active ?? true,
        zip_code: address.zip_code ?? '',
        street: address.street ?? '',
        number: address.number ?? '',
        complement: address.complement ?? '',
        neighborhood: address.neighborhood ?? '',
        city: address.city ?? '',
        address_state: address.state ?? '',
        crt: record?.crt ?? '',
        tax_regime: record?.tax_regime ?? '',
        state_registration: record?.state_registration ?? '',
        municipal_registration: record?.municipal_registration ?? '',
        cnae: record?.cnae ?? '',
        ibge_code: record?.ibge_code ?? address.ibge_code ?? '',
        fiscal_environment: record?.fiscal_environment ?? 'homologation',
        csc: record?.csc ?? '',
        csc_id: record?.csc_id ?? '',
        resp_tec_cnpj: record?.inf_resp_tec?.CNPJ ?? '',
        resp_tec_contato: record?.inf_resp_tec?.xContato ?? '',
        resp_tec_email: record?.inf_resp_tec?.email ?? '',
        resp_tec_fone: record?.inf_resp_tec?.fone ?? '',
        rental_iss_policy: record?.rental_iss_policy ?? 'nao_incidencia',
        rental_pis_mode: record?.rental_pis_mode ?? 'non_cumulative',
        rental_billing_mode: record?.rental_billing_mode ?? 'invoice_and_nfse',
        p_tot_trib_fed: record?.settings?.p_tot_trib_fed ?? '',
        p_tot_trib_est: record?.settings?.p_tot_trib_est ?? '',
        p_tot_trib_mun: record?.settings?.p_tot_trib_mun ?? '',
        simples_hybrid: record?.simples_hybrid ?? false,
        simples_factor_r: record?.simples_factor_r ?? '',
        attendance: defaultAttendancePayload(record?.attendance),
    };
}

function buildPayload(data, record, relationKey) {
    const {
        zip_code,
        street,
        number,
        complement,
        neighborhood,
        city,
        address_state,
        p_tot_trib_fed,
        p_tot_trib_est,
        p_tot_trib_mun,
        resp_tec_cnpj,
        resp_tec_contato,
        resp_tec_email,
        resp_tec_fone,
        csc,
        csc_id,
        ...rest
    } = data;

    const infRespTec = [resp_tec_cnpj, resp_tec_contato, resp_tec_email, resp_tec_fone].some((v) => v !== '' && v != null)
        ? {
            CNPJ: emptyToNull(resp_tec_cnpj),
            xContato: emptyToNull(resp_tec_contato),
            email: emptyToNull(resp_tec_email),
            fone: emptyToNull(resp_tec_fone),
        }
        : null;

    return {
        ...rest,
        csc: emptyToNull(csc),
        csc_id: emptyToNull(csc_id),
        inf_resp_tec: infRespTec,
        address: {
            ...(record?.address ?? {}),
            zip_code: emptyToNull(zip_code),
            street: emptyToNull(street),
            number: emptyToNull(number),
            complement: emptyToNull(complement),
            neighborhood: emptyToNull(neighborhood),
            city: emptyToNull(city),
            state: emptyToNull(address_state),
            ibge_code: emptyToNull(rest.ibge_code),
        },
        settings: {
            ...(record?.settings ?? {}),
            p_tot_trib_fed: numericOrNull(p_tot_trib_fed),
            p_tot_trib_est: numericOrNull(p_tot_trib_est),
            p_tot_trib_mun: numericOrNull(p_tot_trib_mun),
        },
        attendance: data.attendance,
        ...(relationKey ? { _relation_entity: relationKey, _relation_modal: true } : {}),
    };
}

export default function BranchForm({ record = null, attendance = null, certificateInfo = null, relationKey = 'branch', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);
    const showEssentialCreate = useEssentialCreateMode(record?.id);
    const formId = useId();
    const [activeTab, setActiveTab] = useState('dados');
    const [savingCertificate, setSavingCertificate] = useState(false);
    const certificateActionsRef = useRef({
        hasPending: () => false,
        save: async () => true,
    });
    const bindCertificateActions = useCallback((actions) => {
        certificateActionsRef.current = actions;
    }, []);
    const numberInputRef = useRef(null);
    const { lookup: lookupCnpj, loading: cnpjLoading, lookupError: cnpjLookupError } = useCnpjLookup();
    const { lookup: lookupCep, loading: cepLoading, lookupError: cepLookupError } = useCepLookup();

    const form = useForm(branchFormData({
        ...record,
        attendance: attendance ?? record?.attendance,
    }));

    const tabFieldMap = useMemo(
        () => ({
            dados: ['document', 'name', 'trade_name', 'phone', 'email', 'is_main', 'active'],
            endereco: ['zip_code', 'street', 'number', 'complement', 'neighborhood', 'city', 'address', 'address_state', 'ibge_code'],
            fiscal: ['crt', 'tax_regime', 'state_registration', 'municipal_registration', 'cnae', 'fiscal_environment', 'csc', 'csc_id', 'inf_resp_tec'],
            certificado: ['certificate', 'certificate_password'],
            locacao: ['rental_iss_policy', 'rental_pis_mode', 'rental_billing_mode'],
            atendimento: ['attendance'],
            tributos: ['settings', 'simples_hybrid', 'simples_factor_r'],
        }),
        [],
    );

    useEffect(() => {
        form.setData(branchFormData({
            ...record,
            attendance: attendance ?? record?.attendance,
        }));
        form.clearErrors();
        setActiveTab('dados');
    }, [record?.id]);

    useEffect(() => {
        const tab = firstErrorTab(form.errors, tabFieldMap);
        if (tab) {
            setActiveTab(tab);
            scrollToFirstError();
        }
    }, [form.errors, tabFieldMap]);

    const handleCnpjBlur = async () => {
        if (!form.data.document || form.data.document.replace(/\D/g, '').length !== 14) {
            return;
        }

        const result = await lookupCnpj(form.data.document);
        if (!result) {
            return;
        }

        const address = result.address ?? {};

        form.setData({
            ...form.data,
            name: result.name || form.data.name,
            trade_name: result.trade_name || form.data.trade_name,
            document: result.document || form.data.document,
            email: result.email || form.data.email,
            phone: result.phone || form.data.phone,
            state_registration: result.state_registration || form.data.state_registration,
            zip_code: address.zip_code ? formatCep(address.zip_code) : form.data.zip_code,
            street: address.street || form.data.street,
            number: address.number || form.data.number,
            complement: address.complement || form.data.complement,
            neighborhood: address.neighborhood || form.data.neighborhood,
            city: address.city || form.data.city,
            address_state: address.state || form.data.address_state,
            ibge_code: address.ibge_code || form.data.ibge_code,
        });
    };

    const handleCepBlur = async () => {
        const cep = form.data.zip_code;
        if (!cep || cep.replace(/\D/g, '').length !== 8) {
            return;
        }

        const result = await lookupCep(cep);
        if (!result) {
            return;
        }

        form.setData({
            ...form.data,
            street: result.street ?? form.data.street,
            neighborhood: result.neighborhood ?? form.data.neighborhood,
            city: result.city ?? form.data.city,
            address_state: result.state ?? form.data.address_state,
            ibge_code: result.ibge_code ?? form.data.ibge_code,
            complement: result.complement || form.data.complement,
        });

        requestAnimationFrame(() => {
            numberInputRef.current?.focus();
        });
    };

    const submit = async (event) => {
        event.preventDefault();

        if (certificateActionsRef.current.hasPending()) {
            setSavingCertificate(true);
            const certificateSaved = await certificateActionsRef.current.save({ reload: false });
            setSavingCertificate(false);

            if (!certificateSaved) {
                setActiveTab('certificado');

                return;
            }
        }

        form.transform((data) => buildPayload(data, record, relationKey));

        const options = {
            preserveScroll: true,
            onSuccess: (page) => {
                const saved = page.props.flash?.relation_saved?.record ?? null;
                onSuccess?.(saved, page);
            },
        };

        if (isEdit) {
            form.put(route('branches.update', record.id), options);
            return;
        }

        form.post(route('branches.store'), options);
    };

    const tabsForShell = useMemo(() => {
        if (!showEssentialCreate) {
            return branchTabs;
        }

        return branchTabs.filter((tab) => tab.id === 'dados');
    }, [showEssentialCreate]);

    return (
        <form id={formId} onSubmit={submit}>
            {Object.keys(form.errors).length > 0 && (
                <FormAlert>Corrija os campos destacados abaixo.</FormAlert>
            )}

            <ModuleTabsShell tabs={tabsForShell} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'dados' && (
                    showEssentialCreate ? (
                        <>
                            <FormSection
                                title="Identificação"
                                icon="building"
                                description="Nome e CNPJ para começar. Complete o cadastro depois de salvar."
                                collapsible={false}
                            >
                                <FormGrid>
                                    <FormField
                                        label="CNPJ"
                                        span={4}
                                        error={getFieldError(form.errors, 'document') || cnpjLookupError}
                                        hint="Busca dados ao sair do campo"
                                    >
                                        <div className="relative">
                                            <MaskedInput
                                                mask={MASKS.cnpj}
                                                className={`block w-full${cnpjLoading ? ' pr-8' : ''}`}
                                                value={form.data.document}
                                                onChange={(e) => form.setData('document', e.target.value)}
                                                onBlur={handleCnpjBlur}
                                                hasError={Boolean(getFieldError(form.errors, 'document') || cnpjLookupError)}
                                                aria-busy={cnpjLoading}
                                            />
                                            {cnpjLoading && (
                                                <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                                    <i className="fa-solid fa-spinner fa-spin" />
                                                </span>
                                            )}
                                        </div>
                                    </FormField>
                                    <FormField label="Razão social" required span={8} error={getFieldError(form.errors, 'name')}>
                                        <TextInput
                                            className="block w-full"
                                            value={form.data.name}
                                            onChange={(e) => form.setData('name', e.target.value)}
                                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                                        />
                                    </FormField>
                                </FormGrid>
                            </FormSection>
                            <FormAdvancedSection description="Contatos, endereço, fiscal e demais abas.">
                                <FormGrid>
                                    <FormField label="Nome fantasia" span={6} error={getFieldError(form.errors, 'trade_name')}>
                                        <TextInput
                                            className="block w-full"
                                            value={form.data.trade_name}
                                            onChange={(e) => form.setData('trade_name', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField label="Telefone" span={3} error={getFieldError(form.errors, 'phone')}>
                                        <MaskedInput
                                            mask={MASKS.phone}
                                            className="block w-full"
                                            value={form.data.phone}
                                            onChange={(e) => form.setData('phone', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField label="E-mail" span={3} error={getFieldError(form.errors, 'email')}>
                                        <TextInput
                                            type="email"
                                            className="block w-full"
                                            value={form.data.email}
                                            onChange={(e) => form.setData('email', e.target.value)}
                                            hasError={Boolean(getFieldError(form.errors, 'email'))}
                                        />
                                    </FormField>
                                    <div className="col-span-12">
                                        <ToggleGroup
                                            title="Situação da filial"
                                            description="A matriz é a unidade principal do tenant e não pode ser excluída."
                                        >
                                            <ToggleOption
                                                label="Matriz"
                                                description="Unidade principal da empresa"
                                                checked={form.data.is_main}
                                                onChange={(checked) => form.setData('is_main', checked)}
                                            />
                                            <ToggleOption
                                                label="Ativa"
                                                description="Disponível para uso operacional e fiscal"
                                                checked={form.data.active}
                                                onChange={(checked) => form.setData('active', checked)}
                                            />
                                        </ToggleGroup>
                                    </div>
                                </FormGrid>
                            </FormAdvancedSection>
                        </>
                    ) : (
                    <FormSection
                        title="Identificação"
                        icon="building"
                        description="CNPJ, razão social e contatos da filial."
                        collapsible={false}
                    >
                        <FormGrid>
                            <FormField
                                label="CNPJ"
                                span={3}
                                error={getFieldError(form.errors, 'document') || cnpjLookupError}
                                hint="Busca dados ao sair do campo"
                            >
                                <div className="relative">
                                    <MaskedInput
                                        mask={MASKS.cnpj}
                                        className={`block w-full${cnpjLoading ? ' pr-8' : ''}`}
                                        value={form.data.document}
                                        onChange={(e) => form.setData('document', e.target.value)}
                                        onBlur={handleCnpjBlur}
                                        hasError={Boolean(getFieldError(form.errors, 'document') || cnpjLookupError)}
                                        aria-busy={cnpjLoading}
                                    />
                                    {cnpjLoading && (
                                        <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                            <i className="fa-solid fa-spinner fa-spin" />
                                        </span>
                                    )}
                                </div>
                            </FormField>
                            <FormField label="Razão social" required span={5} error={getFieldError(form.errors, 'name')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                                />
                            </FormField>
                            <FormField label="Nome fantasia" span={4} error={getFieldError(form.errors, 'trade_name')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.trade_name}
                                    onChange={(e) => form.setData('trade_name', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Telefone" span={3} error={getFieldError(form.errors, 'phone')}>
                                <MaskedInput
                                    mask={MASKS.phone}
                                    className="block w-full"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                />
                            </FormField>
                            <FormField label="E-mail" span={5} error={getFieldError(form.errors, 'email')}>
                                <TextInput
                                    type="email"
                                    className="block w-full"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'email'))}
                                />
                            </FormField>
                            <div className="col-span-12">
                                <ToggleGroup
                                    title="Situação da filial"
                                    description="A matriz é a unidade principal do tenant e não pode ser excluída."
                                >
                                    <ToggleOption
                                        label="Matriz"
                                        description="Unidade principal da empresa"
                                        checked={form.data.is_main}
                                        onChange={(checked) => form.setData('is_main', checked)}
                                    />
                                    <ToggleOption
                                        label="Ativa"
                                        description="Disponível para uso operacional e fiscal"
                                        checked={form.data.active}
                                        onChange={(checked) => form.setData('active', checked)}
                                    />
                                </ToggleGroup>
                            </div>
                        </FormGrid>
                    </FormSection>
                    )
                )}

                {activeTab === 'endereco' && (
                    <FormSection
                        title="Endereço"
                        icon="location-dot"
                        tone="sky"
                        description="CEP preenche logradouro, cidade, UF e código IBGE automaticamente."
                        collapsible={false}
                    >
                        <FormGrid>
                            <FormField
                                label="CEP"
                                span={2}
                                error={getFieldError(form.errors, 'address.zip_code') || cepLookupError}
                            >
                                <div className="relative">
                                    <MaskedInput
                                        mask={MASKS.cep}
                                        className={`block w-full${cepLoading ? ' pr-8' : ''}`}
                                        value={form.data.zip_code}
                                        onChange={(e) => form.setData('zip_code', e.target.value)}
                                        onBlur={handleCepBlur}
                                        hasError={Boolean(getFieldError(form.errors, 'address.zip_code') || cepLookupError)}
                                        aria-busy={cepLoading}
                                    />
                                    {cepLoading && (
                                        <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                            <i className="fa-solid fa-spinner fa-spin" />
                                        </span>
                                    )}
                                </div>
                            </FormField>
                            <FormField label="Logradouro" span={8} error={getFieldError(form.errors, 'address.street')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.street}
                                    onChange={(e) => form.setData('street', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Número" span={2} error={getFieldError(form.errors, 'address.number')}>
                                <TextInput
                                    ref={numberInputRef}
                                    className="block w-full"
                                    value={form.data.number}
                                    onChange={(e) => form.setData('number', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Complemento" span={4} error={getFieldError(form.errors, 'address.complement')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.complement}
                                    onChange={(e) => form.setData('complement', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Bairro" span={4} error={getFieldError(form.errors, 'address.neighborhood')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.neighborhood}
                                    onChange={(e) => form.setData('neighborhood', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Cidade" span={4} error={getFieldError(form.errors, 'address.city')}>
                                <TextInput
                                    className="block w-full"
                                    value={form.data.city}
                                    onChange={(e) => form.setData('city', e.target.value)}
                                />
                            </FormField>
                            <FormField
                                label="UF"
                                span={2}
                                error={getFieldError(form.errors, 'address.state') || getFieldError(form.errors, 'address_state')}
                            >
                                <Select
                                    value={form.data.address_state}
                                    onChange={(e) => form.setData('address_state', e.target.value)}
                                    allowEmpty
                                    emptyLabel="Selecione"
                                >
                                    {brazilianStates.map((state) => (
                                        <option key={state.code} value={state.code}>
                                            {codedOptionLabel(state.code, state.label)}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField
                                label="IBGE"
                                span={2}
                                error={getFieldError(form.errors, 'ibge_code')}
                            >
                                <TextInput
                                    className="block w-full"
                                    value={form.data.ibge_code}
                                    onChange={(e) => form.setData('ibge_code', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'ibge_code'))}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'fiscal' && (
                    <div className="space-y-4">
                        <FormSection
                            title="Dados fiscais"
                            icon="file-invoice"
                            tone="amber"
                            description="Regime, inscrições e ambiente de emissão."
                            collapsible={false}
                        >
                            <FormGrid>
                                <FormField label="CRT" span={3} error={getFieldError(form.errors, 'crt')}>
                                    <Select
                                        value={String(form.data.crt ?? '')}
                                        onChange={(e) => form.setData('crt', e.target.value)}
                                        allowEmpty
                                    >
                                        {crtOptions.map((opt) => (
                                            <option key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </option>
                                        ))}
                                    </Select>
                                </FormField>
                                <FormField label="Regime tributário" span={4} error={getFieldError(form.errors, 'tax_regime')}>
                                    <Select
                                        value={form.data.tax_regime ?? ''}
                                        onChange={(e) => form.setData('tax_regime', e.target.value)}
                                        allowEmpty
                                    >
                                        {taxRegimeOptions.map((opt) => (
                                            <option key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </option>
                                        ))}
                                    </Select>
                                </FormField>
                                <FormField label="Ambiente" span={5} error={getFieldError(form.errors, 'fiscal_environment')}>
                                    <Select
                                        value={form.data.fiscal_environment}
                                        onChange={(e) => form.setData('fiscal_environment', e.target.value)}
                                    >
                                        <option value="homologation">Homologação</option>
                                        <option value="production">Produção</option>
                                    </Select>
                                </FormField>
                                <FormField label="Inscrição estadual" span={4} error={getFieldError(form.errors, 'state_registration')}>
                                    <TextInput
                                        className="block w-full"
                                        value={form.data.state_registration}
                                        onChange={(e) => form.setData('state_registration', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="Inscrição municipal" span={4} error={getFieldError(form.errors, 'municipal_registration')}>
                                    <TextInput
                                        className="block w-full"
                                        value={form.data.municipal_registration}
                                        onChange={(e) => form.setData('municipal_registration', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="CNAE" span={4} error={getFieldError(form.errors, 'cnae')}>
                                    <TextInput
                                        className="block w-full"
                                        value={form.data.cnae}
                                        onChange={(e) => form.setData('cnae', e.target.value)}
                                    />
                                </FormField>
                            </FormGrid>
                        </FormSection>
                        <FormSection
                            title="NFC-e"
                            icon="qrcode"
                            tone="sky"
                            description="CSC e ID CSC fornecidos pela SEFAZ para emissão de NFC-e."
                            collapsible={false}
                        >
                            <FormGrid>
                                <FormField label="CSC" span={8} error={getFieldError(form.errors, 'csc')} hint="Código de Segurança do Contribuinte">
                                    <TextInput
                                        className="block w-full font-mono"
                                        value={form.data.csc}
                                        onChange={(e) => form.setData('csc', e.target.value)}
                                        hasError={Boolean(getFieldError(form.errors, 'csc'))}
                                    />
                                </FormField>
                                <FormField label="ID CSC" span={4} error={getFieldError(form.errors, 'csc_id')}>
                                    <TextInput
                                        className="block w-full font-mono"
                                        value={form.data.csc_id}
                                        onChange={(e) => form.setData('csc_id', e.target.value)}
                                        hasError={Boolean(getFieldError(form.errors, 'csc_id'))}
                                    />
                                </FormField>
                            </FormGrid>
                        </FormSection>
                        <FormSection
                            title="Responsável técnico"
                            icon="user-gear"
                            tone="violet"
                            description="infRespTec exigido na NF-e/NFC-e (NT 2018.005)."
                            collapsible={false}
                        >
                            <FormGrid>
                                <FormField label="CNPJ" span={4} error={getFieldError(form.errors, 'inf_resp_tec.CNPJ')}>
                                    <MaskedInput
                                        mask={MASKS.cnpj}
                                        className="block w-full"
                                        value={form.data.resp_tec_cnpj}
                                        onChange={(e) => form.setData('resp_tec_cnpj', e.target.value)}
                                        hasError={Boolean(getFieldError(form.errors, 'inf_resp_tec.CNPJ'))}
                                    />
                                </FormField>
                                <FormField label="Contato" span={4} error={getFieldError(form.errors, 'inf_resp_tec.xContato')}>
                                    <TextInput
                                        className="block w-full"
                                        value={form.data.resp_tec_contato}
                                        onChange={(e) => form.setData('resp_tec_contato', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="E-mail" span={4} error={getFieldError(form.errors, 'inf_resp_tec.email')}>
                                    <TextInput
                                        type="email"
                                        className="block w-full"
                                        value={form.data.resp_tec_email}
                                        onChange={(e) => form.setData('resp_tec_email', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="Telefone" span={4} error={getFieldError(form.errors, 'inf_resp_tec.fone')}>
                                    <MaskedInput
                                        mask={MASKS.phone}
                                        className="block w-full"
                                        value={form.data.resp_tec_fone}
                                        onChange={(e) => form.setData('resp_tec_fone', e.target.value)}
                                    />
                                </FormField>
                            </FormGrid>
                        </FormSection>
                    </div>
                )}

                {activeTab === 'certificado' && !isEdit && (
                    <BranchCertificateTab branchId={null} certificateInfo={certificateInfo} />
                )}

                {isEdit && (
                    <div hidden={activeTab !== 'certificado'}>
                        <BranchCertificateTab
                            branchId={record.id}
                            certificateInfo={certificateInfo}
                            bindActions={bindCertificateActions}
                        />
                    </div>
                )}

                {activeTab === 'locacao' && (
                    <FormSection
                        title="Parâmetros de locação"
                        icon="key"
                        tone="emerald"
                        description="ISS, PIS e documentos gerados ao faturar locação nesta filial."
                        collapsible={false}
                    >
                        <FormGrid>
                            <FormField
                                label="ISS locação"
                                span={4}
                                error={getFieldError(form.errors, 'rental_iss_policy')}
                                hint="Locação pura usa não incidência ISS (tribISSQN=4)"
                            >
                                <Select
                                    value={form.data.rental_iss_policy}
                                    onChange={(e) => form.setData('rental_iss_policy', e.target.value)}
                                >
                                    <option value="nao_incidencia">Não incidência (padrão locação)</option>
                                    <option value="tributavel">Tributável (exceção municipal)</option>
                                </Select>
                            </FormField>
                            <FormField
                                label="PIS locação"
                                span={4}
                                error={getFieldError(form.errors, 'rental_pis_mode')}
                                hint="Parametrizável por filial"
                            >
                                <Select
                                    value={form.data.rental_pis_mode}
                                    onChange={(e) => form.setData('rental_pis_mode', e.target.value)}
                                >
                                    <option value="non_cumulative">Não cumulativo (1,65% + 7,6%)</option>
                                    <option value="cumulative">Cumulativo (0,65% + 3%)</option>
                                </Select>
                            </FormField>
                            <FormField
                                label="Ao faturar locação"
                                span={4}
                                error={getFieldError(form.errors, 'rental_billing_mode')}
                                hint="Fatura de locação e/ou NFS-e"
                            >
                                <Select
                                    value={form.data.rental_billing_mode}
                                    onChange={(e) => form.setData('rental_billing_mode', e.target.value)}
                                >
                                    <option value="invoice_and_nfse">Fatura de locação + NFS-e</option>
                                    <option value="invoice_only">Somente fatura de locação</option>
                                    <option value="nfse_only">Somente NFS-e</option>
                                </Select>
                            </FormField>
                        </FormGrid>
                    </FormSection>
                )}

                {activeTab === 'atendimento' && (
                    <FormSection
                        title="Janela de atendimento"
                        icon="clock"
                        description="Define a hora útil do SLA de chamados e das visitas em campo. Sábado e domingo entram nesse cálculo quando estão ativos."
                        collapsible={false}
                    >
                        <BranchAttendanceTab
                            attendance={form.data.attendance}
                            onChange={(attendance) => form.setData('attendance', attendance)}
                            errors={form.errors}
                        />
                    </FormSection>
                )}

                {activeTab === 'tributos' && (
                    <div className="space-y-4">
                        <FormSection
                            title="Lei 12.741/2012"
                            icon="receipt"
                            tone="violet"
                            description="Percentuais aproximados de tributos na fatura."
                            collapsible={false}
                        >
                            <FormGrid>
                                <FormField label="% Federal" span={4} error={getFieldError(form.errors, 'settings.p_tot_trib_fed')}>
                                    <TextInput
                                        type="number"
                                        step="0.01"
                                        className="block w-full"
                                        value={form.data.p_tot_trib_fed}
                                        onChange={(e) => form.setData('p_tot_trib_fed', e.target.value)}
                                        placeholder="13.45"
                                    />
                                </FormField>
                                <FormField label="% Estadual" span={4} error={getFieldError(form.errors, 'settings.p_tot_trib_est')}>
                                    <TextInput
                                        type="number"
                                        step="0.01"
                                        className="block w-full"
                                        value={form.data.p_tot_trib_est}
                                        onChange={(e) => form.setData('p_tot_trib_est', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="% Municipal" span={4} error={getFieldError(form.errors, 'settings.p_tot_trib_mun')}>
                                    <TextInput
                                        type="number"
                                        step="0.01"
                                        className="block w-full"
                                        value={form.data.p_tot_trib_mun}
                                        onChange={(e) => form.setData('p_tot_trib_mun', e.target.value)}
                                    />
                                </FormField>
                            </FormGrid>
                        </FormSection>
                        <FormSection
                            title="Simples Nacional"
                            icon="percent"
                            description="Fator R e operação híbrida desta filial."
                            collapsible={false}
                        >
                            <FormGrid>
                                <FormField label="Fator R %" span={4} error={getFieldError(form.errors, 'simples_factor_r')}>
                                    <TextInput
                                        type="number"
                                        step="0.01"
                                        className="block w-full"
                                        value={form.data.simples_factor_r}
                                        onChange={(e) => form.setData('simples_factor_r', e.target.value)}
                                    />
                                </FormField>
                                <div className="col-span-12">
                                    <ToggleGroup>
                                        <ToggleOption
                                            label="Simples híbrido"
                                            description="Filial com tratamento especial de Simples Nacional"
                                            checked={form.data.simples_hybrid}
                                            onChange={(checked) => form.setData('simples_hybrid', checked)}
                                        />
                                    </ToggleGroup>
                                </div>
                            </FormGrid>
                        </FormSection>
                    </div>
                )}
            </ModuleTabsShell>

            <FormActions
                formId={formId}
                processing={form.processing || savingCertificate}
                submitLabel={isEdit ? 'Salvar' : 'Adicionar filial'}
                onCancel={onCancel}
            />
        </form>
    );
}
