import { useConfirm } from '@/Components/ConfirmDialog';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import MaskedInput from '@/Components/Form/MaskedInput';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { brazilianStates } from '@/config/brazilianStates';
import { useCepLookup } from '@/hooks/useCepLookup';
import { useCnpjLookup } from '@/hooks/useCnpjLookup';
import {
    formatCep,
    formatDocument,
    formatPhone,
    getFieldError,
    MASKS,
} from '@/utils/formErrors';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { router, useForm, usePage } from '@inertiajs/react';
import { tenantDomainSuffix, tenantHostForId } from '@/utils/tenantHost';
import { useEffect, useMemo, useRef } from 'react';

function documentMask(personType) {
    return personType === 'pj' ? MASKS.cnpj : MASKS.cpf;
}

function tenantFormData(record = null, personTypeOptions = []) {
    const address = record?.address ?? {};
    const personType = record?.person_type ?? personTypeOptions[0]?.value ?? 'pj';

    return {
        id: record?.id ?? '',
        name: record?.name ?? '',
        trade_name: record?.trade_name ?? '',
        person_type: personType,
        document: record?.document ? formatDocument(record.document, personType) : '',
        phone: record?.phone ? formatPhone(record.phone) : '',
        email: record?.email ?? '',
        address: {
            zip_code: address.zip_code ? formatCep(address.zip_code) : '',
            street: address.street ?? '',
            number: address.number ?? '',
            complement: address.complement ?? '',
            neighborhood: address.neighborhood ?? '',
            city: address.city ?? '',
            state: address.state ?? '',
            ibge_code: address.ibge_code ?? '',
        },
        admin_name: '',
        admin_email: '',
        admin_password: '',
        mfa_methods: record?.mfa_methods ?? [],
        field_max_technician_licenses: record?.field_max_technician_licenses ?? '',
    };
}

function toggleMfaMethod(current, method) {
    const set = new Set(current ?? []);
    if (set.has(method)) {
        set.delete(method);
    } else {
        set.add(method);
    }
    return [...set];
}

export default function TenantForm({ record = null, personTypeOptions = [], onCancel, onSuccess, onDelete }) {
    const tenantSuffix = tenantDomainSuffix(usePage().props);
    const isEditing = Boolean(record?.id);
    const showEssentialCreate = useEssentialCreateMode(record?.id);
    const form = useForm(tenantFormData(record, personTypeOptions));
    const numberInputRef = useRef(null);
    const confirm = useConfirm();
    const isPj = form.data.person_type === 'pj';
    const { lookup: lookupCnpj, loading: cnpjLoading, lookupError: cnpjLookupError } = useCnpjLookup();
    const { lookup: lookupCep, loading: cepLoading, lookupError: cepLookupError } = useCepLookup();
    const mask = useMemo(() => documentMask(form.data.person_type), [form.data.person_type]);

    useEffect(() => {
        if (!record?.id) {
            return;
        }

        form.setData(tenantFormData(record, personTypeOptions));
        form.clearErrors();
    }, [record?.id]);

    useEffect(() => {
        if (isEditing) {
            return;
        }

        form.setData('document', '');
        form.clearErrors('document');
    }, [form.data.person_type, isEditing]);

    const setAddress = (key, value) => {
        form.setData('address', { ...form.data.address, [key]: value });
    };

    const handleDocumentBlur = async () => {
        if (!isPj) {
            return;
        }

        const digits = form.data.document?.replace(/\D/g, '') ?? '';
        if (digits.length !== 14) {
            return;
        }

        const hasData = form.data.name
            || form.data.trade_name
            || form.data.address.street
            || form.data.email
            || form.data.phone;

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

        const result = await lookupCnpj(form.data.document);
        if (!result) {
            return;
        }

        const address = result.address ?? {};

        form.setData({
            ...form.data,
            name: result.legal_name || result.name || form.data.name,
            trade_name: result.trade_name || form.data.trade_name,
            document: result.document ? formatDocument(result.document, 'pj') : form.data.document,
            email: result.email || form.data.email,
            phone: result.phone ? formatPhone(result.phone) : form.data.phone,
            address: {
                ...form.data.address,
                zip_code: address.zip_code ? formatCep(address.zip_code) : form.data.address.zip_code,
                street: address.street || form.data.address.street,
                number: address.number || form.data.address.number,
                complement: address.complement || form.data.address.complement,
                neighborhood: address.neighborhood || form.data.address.neighborhood,
                city: address.city || form.data.address.city,
                state: address.state || form.data.address.state,
                ibge_code: address.ibge_code || form.data.address.ibge_code,
            },
        });
    };

    const handleCepBlur = async () => {
        const cep = form.data.address.zip_code;
        if (!cep || cep.replace(/\D/g, '').length !== 8) {
            return;
        }

        const result = await lookupCep(cep);
        if (!result) {
            return;
        }

        form.setData('address', {
            ...form.data.address,
            zip_code: result.zip_code ? formatCep(result.zip_code) : form.data.address.zip_code,
            street: result.street ?? form.data.address.street,
            neighborhood: result.neighborhood ?? form.data.address.neighborhood,
            city: result.city ?? form.data.address.city,
            state: result.state ?? form.data.address.state,
            ibge_code: result.ibge_code ?? form.data.address.ibge_code,
            complement: result.complement ?? form.data.address.complement,
        });

        requestAnimationFrame(() => {
            numberInputRef.current?.focus();
        });
    };

    const handleSuccess = onSuccess ?? onCancel;

    const submit = (event) => {
        event.preventDefault();

        if (isEditing) {
            form.put(route('platform.tenants.update', record.id), {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    handleSuccess?.(page);
                    reloadModalProps(
                        { _modal: 'edit', _record: record.id },
                        ['tenants', 'modalProps'],
                    );
                },
            });

            return;
        }

        form.post(route('platform.tenants.store'), {
            preserveScroll: true,
            onSuccess: () => handleSuccess?.(),
        });
    };

    const addressSection = (
        <FormSection title="Endereço" icon="location-dot" collapsible={showEssentialCreate} defaultOpen={!showEssentialCreate}>
            <FormGrid>
                <FormField
                    label="CEP"
                    htmlFor="address_zip_code"
                    required
                    span={3}
                    error={getFieldError(form.errors, 'address.zip_code') || cepLookupError}
                >
                    <div className="relative">
                        <MaskedInput
                            id="address_zip_code"
                            mask={MASKS.cep}
                            className={`block w-full${cepLoading ? ' pr-8' : ''}`}
                            value={form.data.address.zip_code}
                            onChange={(e) => setAddress('zip_code', e.target.value)}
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
                <FormField label="Logradouro" htmlFor="address_street" required span={6} error={getFieldError(form.errors, 'address.street')}>
                    <TextInput id="address_street" className="block w-full" value={form.data.address.street} onChange={(e) => setAddress('street', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'address.street'))} />
                </FormField>
                <FormField label="Número" htmlFor="address_number" required span={3} error={getFieldError(form.errors, 'address.number')}>
                    <TextInput
                        id="address_number"
                        ref={numberInputRef}
                        className="block w-full"
                        value={form.data.address.number}
                        onChange={(e) => setAddress('number', e.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'address.number'))}
                    />
                </FormField>
                <FormField label="Complemento" htmlFor="address_complement" span={4} error={getFieldError(form.errors, 'address.complement')}>
                    <TextInput id="address_complement" className="block w-full" value={form.data.address.complement} onChange={(e) => setAddress('complement', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'address.complement'))} />
                </FormField>
                <FormField label="Bairro" htmlFor="address_neighborhood" required span={4} error={getFieldError(form.errors, 'address.neighborhood')}>
                    <TextInput id="address_neighborhood" className="block w-full" value={form.data.address.neighborhood} onChange={(e) => setAddress('neighborhood', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'address.neighborhood'))} />
                </FormField>
                <FormField label="Cidade" htmlFor="address_city" required span={4} error={getFieldError(form.errors, 'address.city')}>
                    <TextInput id="address_city" className="block w-full" value={form.data.address.city} onChange={(e) => setAddress('city', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'address.city'))} />
                </FormField>
                <FormField label="UF" htmlFor="address_state" required span={2} error={getFieldError(form.errors, 'address.state')}>
                    <Select id="address_state" value={form.data.address.state} onChange={(e) => setAddress('state', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'address.state'))} allowEmpty emptyLabel="UF">
                        {brazilianStates.map((state) => (
                            <option key={state.code} value={state.code}>{state.code}</option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Código IBGE" htmlFor="address_ibge_code" span={2} error={getFieldError(form.errors, 'address.ibge_code')}>
                    <TextInput id="address_ibge_code" className="block w-full" value={form.data.address.ibge_code} onChange={(e) => setAddress('ibge_code', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'address.ibge_code'))} />
                </FormField>
            </FormGrid>
        </FormSection>
    );

    const securitySection = (
        <FormSection title="Segurança (MFA)" icon="shield-halved" collapsible={showEssentialCreate} defaultOpen={!showEssentialCreate}>
            <p className="mb-3 text-sm text-gray-600 dark:text-gray-400">
                Métodos de autenticação em duas etapas permitidos nesta empresa. Deixe desmarcado para login somente com senha.
            </p>
            <div className="flex flex-wrap gap-4">
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={(form.data.mfa_methods ?? []).includes('email')}
                        onChange={() => form.setData('mfa_methods', toggleMfaMethod(form.data.mfa_methods, 'email'))}
                    />
                    Código por e-mail
                </label>
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={(form.data.mfa_methods ?? []).includes('totp')}
                        onChange={() => form.setData('mfa_methods', toggleMfaMethod(form.data.mfa_methods, 'totp'))}
                    />
                    Aplicativo (Google Authenticator)
                </label>
            </div>
        </FormSection>
    );

    const adminSection = !isEditing ? (
        <FormSection title="Primeiro administrador" icon="user-shield" collapsible={showEssentialCreate} defaultOpen={!showEssentialCreate}>
            <FormGrid>
                <FormField label="Nome do administrador" htmlFor="admin_name" required span={4} error={getFieldError(form.errors, 'admin_name')}>
                    <TextInput id="admin_name" className="block w-full" value={form.data.admin_name} onChange={(e) => form.setData('admin_name', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'admin_name'))} />
                </FormField>
                <FormField label="E-mail do administrador" htmlFor="admin_email" required span={4} error={getFieldError(form.errors, 'admin_email')}>
                    <TextInput id="admin_email" type="email" className="block w-full" value={form.data.admin_email} onChange={(e) => form.setData('admin_email', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'admin_email'))} />
                </FormField>
                <FormField label="Senha" htmlFor="admin_password" required span={4} error={getFieldError(form.errors, 'admin_password')} hint="Necessária apenas se o e-mail ainda não existir na plataforma.">
                    <TextInput id="admin_password" type="password" className="block w-full" value={form.data.admin_password} onChange={(e) => form.setData('admin_password', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'admin_password'))} />
                </FormField>
            </FormGrid>
        </FormSection>
    ) : null;

    return (
        <form id="tenant-form" onSubmit={submit} className="space-y-6">
            <FormSection
                title="Identificação"
                icon="building"
                description={showEssentialCreate ? 'Documento e contato principal. Endereço e administrador ficam nas seções abaixo.' : undefined}
                collapsible={false}
            >
                <FormGrid>
                    <FormField
                        label="Identificador"
                        htmlFor="id"
                        required={!isEditing}
                        span={4}
                        error={getFieldError(form.errors, 'id')}
                        hint={isEditing
                            ? `Endereço da empresa: ${record?.domain ?? tenantHostForId(record?.id, tenantSuffix)}`
                            : `Usado no endereço da empresa (ex.: minha-empresa.${tenantSuffix}).`}
                    >
                        <TextInput
                            id="id"
                            className="block w-full"
                            value={form.data.id}
                            onChange={(e) => form.setData('id', e.target.value.toLowerCase())}
                            hasError={Boolean(getFieldError(form.errors, 'id'))}
                            placeholder="minha-empresa"
                            disabled={isEditing}
                        />
                    </FormField>
                    <FormField label="Tipo de pessoa" htmlFor="person_type" required span={4} error={getFieldError(form.errors, 'person_type')}>
                        <Select
                            id="person_type"
                            value={form.data.person_type}
                            onChange={(e) => form.setData('person_type', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'person_type'))}
                        >
                            {personTypeOptions.map((option) => (
                                <option key={option.value} value={option.value}>{option.label}</option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField
                        label={isPj ? 'CNPJ' : 'CPF'}
                        htmlFor="document"
                        required
                        span={4}
                        error={getFieldError(form.errors, 'document') || cnpjLookupError}
                        hint={isPj ? 'Busca dados ao sair do campo' : undefined}
                    >
                        <div className="relative">
                            <MaskedInput
                                id="document"
                                mask={mask}
                                className={`block w-full${isPj && cnpjLoading ? ' pr-8' : ''}`}
                                value={form.data.document}
                                onChange={(e) => form.setData('document', e.target.value)}
                                onBlur={handleDocumentBlur}
                                hasError={Boolean(getFieldError(form.errors, 'document') || cnpjLookupError)}
                                aria-busy={isPj && cnpjLoading}
                            />
                            {isPj && cnpjLoading && (
                                <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                    <i className="fa-solid fa-spinner fa-spin" />
                                </span>
                            )}
                        </div>
                    </FormField>
                    <FormField label={isPj ? 'Razão social' : 'Nome'} htmlFor="name" required span={showEssentialCreate ? 12 : 6} error={getFieldError(form.errors, 'name')}>
                        <TextInput
                            id="name"
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                        />
                    </FormField>
                    {!showEssentialCreate && (
                    <FormField label="Nome fantasia" htmlFor="trade_name" span={6} error={getFieldError(form.errors, 'trade_name')}>
                        <TextInput
                            id="trade_name"
                            className="block w-full"
                            value={form.data.trade_name}
                            onChange={(e) => form.setData('trade_name', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'trade_name'))}
                        />
                    </FormField>
                    )}
                    <FormField label="Telefone" htmlFor="phone" required span={4} error={getFieldError(form.errors, 'phone')}>
                        <MaskedInput
                            id="phone"
                            mask={MASKS.phone}
                            className="block w-full"
                            value={form.data.phone}
                            onChange={(e) => form.setData('phone', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'phone'))}
                        />
                    </FormField>
                    <FormField label="E-mail da empresa" htmlFor="email" span={showEssentialCreate ? 8 : 4} error={getFieldError(form.errors, 'email')}>
                        <TextInput
                            id="email"
                            type="email"
                            className="block w-full"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'email'))}
                        />
                    </FormField>
                </FormGrid>
            </FormSection>

            {showEssentialCreate ? (
                <FormAdvancedSection description="Nome fantasia, endereço completo e credenciais do primeiro administrador — obrigatórios antes de salvar.">
                    <div className="space-y-6">
                        <FormGrid>
                            <FormField label="Nome fantasia" htmlFor="trade_name" span={12} error={getFieldError(form.errors, 'trade_name')}>
                                <TextInput
                                    id="trade_name"
                                    className="block w-full"
                                    value={form.data.trade_name}
                                    onChange={(e) => form.setData('trade_name', e.target.value)}
                                    hasError={Boolean(getFieldError(form.errors, 'trade_name'))}
                                />
                            </FormField>
                        </FormGrid>
                        {addressSection}
                        {securitySection}
                        {adminSection}
                    </div>
                </FormAdvancedSection>
            ) : (
                <>
                    {addressSection}
                    {securitySection}
                    {isEditing && (
                        <FormSection title="Field Service" description="Limites comerciais aplicados ao tenant (billing master).">
                            <FormGrid>
                                <FormField
                                    label="Teto de licenças de colaborador"
                                    htmlFor="field_max_technician_licenses"
                                    span={6}
                                    error={getFieldError(form.errors, 'field_max_technician_licenses')}
                                    hint="Vazio = sem teto definido pela plataforma."
                                >
                                    <TextInput
                                        id="field_max_technician_licenses"
                                        type="number"
                                        min={0}
                                        className="block w-full"
                                        value={form.data.field_max_technician_licenses}
                                        onChange={(e) => form.setData(
                                            'field_max_technician_licenses',
                                            e.target.value === '' ? '' : Number(e.target.value),
                                        )}
                                    />
                                </FormField>
                            </FormGrid>
                        </FormSection>
                    )}
                    {adminSection}
                </>
            )}

            <FormActions
                formId="tenant-form"
                processing={form.processing}
                onCancel={onCancel}
                submitLabel={isEditing ? 'Salvar alterações' : 'Criar empresa'}
            >
                {isEditing && onDelete && (
                    <button type="button" onClick={onDelete} className="text-sm text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300">
                        Excluir empresa e banco
                    </button>
                )}
            </FormActions>
        </form>
    );
}
