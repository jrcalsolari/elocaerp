import AppShell from '@/Layouts/AppShell';
import DangerButton from '@/Components/DangerButton';
import FileDropzone from '@/Components/FileDropzone';
import FormAlert from '@/Components/Form/FormAlert';
import FormSection from '@/Components/FormSection';
import InputLabel from '@/Components/InputLabel';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Select from '@/Components/Form/Select';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { useConfirm } from '@/Components/ConfirmDialog';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { tenantDomainSuffix } from '@/utils/tenantHost';
import { toAbsoluteUrl } from '@/Components/PrintPreviewModal';
import { fiscalDocumentTypeLabels } from '@/config/constants';
import { useState } from 'react';

const fiscalEnvironmentLabels = {
    homologation: 'Homologação',
    production: 'Produção',
};

const defaultFiscalSeries = (type) => (type === 'nfse' ? '900' : '1');

const tabs = [
    { id: 'dados', label: 'Dados gerais', icon: 'building' },
    { id: 'numeracoes', label: 'Numerações', icon: 'hashtag' },
    { id: 'movimentacoes', label: 'Movimentações', icon: 'arrows-left-right' },
    { id: 'fiscal', label: 'Fiscal', icon: 'percent' },
    { id: 'notificacoes', label: 'Notificações', icon: 'bell' },
    { id: 'smtp', label: 'SMTP', icon: 'envelope' },
    { id: 'dominio', label: 'Domínio próprio', icon: 'globe' },
];

const sequencePrefixHints = {
    quotation: 'ORC-',
    proposal: 'PRO-',
    negotiation: 'NEG-',
    rental: 'LOC-',
    sale: 'VEN-',
    sale_return: 'DEV-',
    purchase_order: 'PC-',
    purchase_quote: 'COT-',
    service_order: 'OS-',
    ticket: 'CH-',
};

const emptySequence = (documentTypes) => ({
    id: null,
    branch_id: '',
    document_type: documentTypes[0]?.value ?? 'quotation',
    prefix: '',
    next_number: 1,
});

const emptyFiscalSequence = (branches, types) => {
    const type = types[0]?.value ?? 'nfe';

    return {
        id: null,
        branch_id: branches[0]?.id ?? '',
        type,
        series: defaultFiscalSeries(type),
        next_number: 1,
    };
};

const timezoneOptions = [
    { value: 'America/Sao_Paulo', label: 'America/Sao_Paulo (Brasília)' },
    { value: 'America/Manaus', label: 'America/Manaus' },
    { value: 'America/Belem', label: 'America/Belem' },
    { value: 'America/Fortaleza', label: 'America/Fortaleza' },
    { value: 'UTC', label: 'UTC' },
];

const nfceModeOptions = [
    { value: '0', label: 'Desabilitado' },
    { value: '1', label: 'Confirmar antes de emitir' },
];

// RN-REC-06/07 (decisão de 2026-12-14): início e fim da cobrança da locação.
const rentalBillingPeriodOptions = [
    { value: 'contract', label: 'Datas do contrato (do início ao fim da vigência)' },
    { value: 'shipment_return', label: 'Saída até a volta (do envio ao retorno real)' },
];

// RN-REC-02 a 05: o que "Renovar" faz na locação.
const rentalRenewalModeOptions = [
    { value: 'extend', label: 'Estender a data de fim do contrato' },
    { value: 'addendum', label: 'Gerar termo aditivo (o contrato assinado fica preservado)' },
];

const serviceOrderModeOptions = [
    { value: 'off', label: 'Não gerar' },
    { value: 'manual', label: 'Ação manual' },
    { value: 'auto', label: 'Gerar ao salvar' },
];

const serviceOrderGroupingOptions = [
    { value: 'all', label: 'Uma O.S. com todos os equipamentos' },
    { value: 'per_equipment', label: 'Uma O.S. por equipamento' },
];

function visibleFiscalEmitMode(mode) {
    return mode === '1' ? '1' : '0';
}

export default function Index({
    settings,
    fiscalSettings = {},
    mailSettings = {},
    notificationSettings = { events: [], channels: {} },
    documentSequences = [],
    fiscalNumberSequences = [],
    fiscalDocumentTypes = [],
    branches = [],
    documentTypes = [],
}) {
    const confirm = useConfirm();
    const tenantSuffix = tenantDomainSuffix(usePage().props);
    const [activeTab, setActiveTab] = useState('dados');
    const [selectedLogo, setSelectedLogo] = useState(null);
    const logoForm = useForm({ company_logo: null });
    const form = useForm({
        company_name: settings.company_name ?? '',
        timezone: settings.timezone ?? 'America/Sao_Paulo',
        rental_asset_selection_enabled: Boolean(settings.rental_asset_selection_enabled),
        rental_asset_selection_required: Boolean(settings.rental_asset_selection_required),
        shipment_service_order_mode: settings.shipment_service_order_mode ?? 'off',
        shipment_service_order_grouping: settings.shipment_service_order_grouping ?? 'all',
        rental_return_service_order_mode: settings.rental_return_service_order_mode ?? 'off',
        rental_return_service_order_grouping: settings.rental_return_service_order_grouping ?? 'all',
        rental_billing_period_model: settings.rental_billing_period_model ?? 'contract',
        rental_renewal_mode: settings.rental_renewal_mode ?? 'extend',
        auto_emit_sale_nfe_mode: visibleFiscalEmitMode(fiscalSettings.auto_emit_sale_nfe_mode),
        auto_emit_service_order_nfse_mode: visibleFiscalEmitMode(fiscalSettings.auto_emit_service_order_nfse_mode),
        smtp_host: mailSettings.smtp_host ?? '',
        smtp_port: mailSettings.smtp_port ?? '587',
        smtp_username: mailSettings.smtp_username ?? '',
        smtp_password: '',
        smtp_encryption: mailSettings.smtp_encryption ?? 'tls',
        smtp_from_address: mailSettings.smtp_from_address ?? '',
        smtp_from_name: mailSettings.smtp_from_name ?? '',
        notification_channels: notificationSettings.channels ?? {},
    });

    const sequencesForm = useForm({
        sequences: documentSequences.length
            ? documentSequences.map((row) => ({
                id: row.id,
                branch_id: row.branch_id ?? '',
                document_type: row.document_type,
                prefix: row.prefix ?? '',
                next_number: row.next_number ?? 1,
            }))
            : [emptySequence(documentTypes)],
    });

    const fiscalSequencesForm = useForm({
        sequences: fiscalNumberSequences.length
            ? fiscalNumberSequences.map((row) => ({
                id: row.id,
                branch_id: row.branch_id ?? '',
                type: row.type,
                series: row.series ?? defaultFiscalSeries(row.type),
                next_number: row.next_number ?? 1,
            }))
            : [],
    });

    const submit = (e) => {
        e.preventDefault();
        form.put(route('settings.general.update'), { preserveScroll: true });
    };

    const submitLogo = (e) => {
        e.preventDefault();

        if (!selectedLogo) {
            return;
        }

        logoForm.transform(() => ({ company_logo: selectedLogo }));
        logoForm.post(route('settings.general.logo.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                logoForm.reset();
                setSelectedLogo(null);
            },
        });
    };

    const removeLogo = async () => {
        const accepted = await confirm({
            title: 'Remover logotipo?',
            message: 'Os layouts de impressão voltarão a exibir o placeholder até você enviar um novo logo.',
            confirmLabel: 'Remover',
            tone: 'danger',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('settings.general.logo.destroy'), { preserveScroll: true });
    };

    const submitRentalSettings = (e) => {
        e.preventDefault();
        form.transform((payload) => ({
            rental_asset_selection_enabled: payload.rental_asset_selection_enabled,
            rental_asset_selection_required: payload.rental_asset_selection_required,
            shipment_service_order_mode: payload.shipment_service_order_mode,
            shipment_service_order_grouping: payload.shipment_service_order_grouping,
            rental_return_service_order_mode: payload.rental_return_service_order_mode,
            rental_return_service_order_grouping: payload.rental_return_service_order_grouping,
            rental_billing_period_model: payload.rental_billing_period_model,
            rental_renewal_mode: payload.rental_renewal_mode,
        }));
        form.put(route('settings.general.update'), { preserveScroll: true });
    };

    const submitFiscalSettings = (e) => {
        e.preventDefault();
        form.transform((payload) => ({
            auto_emit_sale_nfe_mode: payload.auto_emit_sale_nfe_mode,
            auto_emit_service_order_nfse_mode: payload.auto_emit_service_order_nfse_mode,
        }));
        form.put(route('settings.general.update'), { preserveScroll: true });
    };

    const submitMailSettings = (e) => {
        e.preventDefault();
        form.transform((payload) => ({
            smtp_host: payload.smtp_host,
            smtp_port: payload.smtp_port,
            smtp_username: payload.smtp_username,
            smtp_password: payload.smtp_password || undefined,
            smtp_encryption: payload.smtp_encryption,
            smtp_from_address: payload.smtp_from_address,
            smtp_from_name: payload.smtp_from_name,
        }));
        form.put(route('settings.general.update'), {
            preserveScroll: true,
            onSuccess: () => form.setData('smtp_password', ''),
        });
    };

    const submitNotificationSettings = (e) => {
        e.preventDefault();
        form.transform((payload) => ({
            notification_channels: payload.notification_channels,
        }));
        form.put(route('settings.general.update'), { preserveScroll: true });
    };

    const patchNotificationChannel = (eventKey, channel, checked) => {
        form.setData('notification_channels', {
            ...form.data.notification_channels,
            [eventKey]: {
                ...(form.data.notification_channels?.[eventKey] ?? {}),
                [channel]: checked,
            },
        });
    };

    const submitSequences = (e) => {
        e.preventDefault();
        sequencesForm.put(route('settings.document-sequences.sync'), { preserveScroll: true });
    };

    const submitFiscalSequences = (e) => {
        e.preventDefault();
        fiscalSequencesForm.put(route('settings.fiscal-number-sequences.sync'), { preserveScroll: true });
    };

    const addSequence = () => {
        sequencesForm.setData('sequences', [...sequencesForm.data.sequences, emptySequence(documentTypes)]);
    };

    const updateSequence = (index, field, value) => {
        const sequences = [...sequencesForm.data.sequences];
        sequences[index] = { ...sequences[index], [field]: value };
        sequencesForm.setData('sequences', sequences);
    };

    const removeSequence = (index) => {
        sequencesForm.setData(
            'sequences',
            sequencesForm.data.sequences.filter((_, i) => i !== index),
        );
    };

    const addFiscalSequence = () => {
        fiscalSequencesForm.setData('sequences', [
            ...fiscalSequencesForm.data.sequences,
            emptyFiscalSequence(branches, fiscalDocumentTypes),
        ]);
    };

    const updateFiscalSequence = (index, field, value) => {
        const sequences = [...fiscalSequencesForm.data.sequences];
        sequences[index] = { ...sequences[index], [field]: value };
        if (field === 'type' && !sequences[index].id) {
            sequences[index].series = defaultFiscalSeries(value);
        }
        fiscalSequencesForm.setData('sequences', sequences);
    };

    const removeFiscalSequence = (index) => {
        fiscalSequencesForm.setData(
            'sequences',
            fiscalSequencesForm.data.sequences.filter((_, i) => i !== index),
        );
    };

    const fiscalTypeLabel = (value) =>
        fiscalDocumentTypes.find((type) => type.value === value)?.label
        ?? fiscalDocumentTypeLabels[value]
        ?? value;

    const branchFiscalEnvironment = (branchId) => {
        const branch = branches.find((item) => String(item.id) === String(branchId));

        return branch?.fiscal_environment ?? 'homologation';
    };

    const fiscalEnvironmentLabel = (branchId) => {
        const environment = branchFiscalEnvironment(branchId);

        return fiscalEnvironmentLabels[environment] ?? environment;
    };

    const selectedTimezone = form.data.timezone || 'America/Sao_Paulo';
    const timezoneSelectOptions = timezoneOptions.some((option) => option.value === selectedTimezone)
        ? timezoneOptions
        : [{ value: selectedTimezone, label: selectedTimezone }, ...timezoneOptions];

    const documentTypeLabel = (value) =>
        documentTypes.find((type) => type.value === value)?.label ?? value;

    const branchLabel = (branchId) =>
        branches.find((branch) => String(branch.id) === String(branchId))?.name ?? 'Global (tenant)';

    return (
        <>
            <Head title="Configurações gerais" />
            <AppShell>
                <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab}>
                    {activeTab === 'dados' && (
                        <div className="space-y-6">
                            <form onSubmit={submit}>
                                <FormSection title="Empresa">
                                    {form.data.timezone === 'UTC' && (
                                        <FormAlert tone="warning">
                                            Fuso UTC pode deslocar datas de calendário. Prefira America/Sao_Paulo.
                                        </FormAlert>
                                    )}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <InputLabel value="Nome da empresa" />
                                            <TextInput className="mt-1 block w-full" value={form.data.company_name} onChange={(e) => form.setData('company_name', e.target.value)} />
                                        </div>
                                        <div>
                                            <InputLabel value="Fuso horário" />
                                            <Select
                                                className="mt-1 block w-full"
                                                value={selectedTimezone}
                                                onChange={(e) => form.setData('timezone', e.target.value)}
                                            >
                                                {timezoneSelectOptions.map((option) => (
                                                    <option key={option.value} value={option.value}>{option.label}</option>
                                                ))}
                                            </Select>
                                        </div>
                                    </div>
                                </FormSection>
                                <div className="mt-4">
                                    <PrimaryButton type="submit" disabled={form.processing}>Salvar configurações</PrimaryButton>
                                </div>
                            </form>

                            <form onSubmit={submitLogo}>
                                <FormSection
                                    title="Logotipo da empresa"
                                    description="Usado automaticamente nos layouts de impressão (faturas, orçamentos, recibos etc.) via {{empresa.logo}}."
                                >
                                    {settings.company_logo_url ? (
                                        <div className="mb-4 flex items-center gap-4">
                                            <img
                                                src={toAbsoluteUrl(settings.company_logo_url)}
                                                alt="Logotipo atual"
                                                className="max-h-20 max-w-[220px] rounded border border-gray-200 bg-white object-contain p-2 dark:border-gray-700"
                                            />
                                            <DangerButton type="button" onClick={removeLogo}>
                                                Remover logo
                                            </DangerButton>
                                        </div>
                                    ) : (
                                        <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
                                            Nenhum logotipo configurado. Envie PNG, JPG, WEBP ou GIF (até 2 MB).
                                        </p>
                                    )}

                                    <FileDropzone
                                        accept="image/png,image/jpeg,image/webp,image/gif"
                                        multiple={false}
                                        uploading={logoForm.processing}
                                        hint="Arraste a imagem do logo ou clique para selecionar"
                                        onFiles={(files) => setSelectedLogo(files[0] ?? null)}
                                    />

                                    {selectedLogo ? (
                                        <p className="mt-2 text-sm text-gray-600 dark:text-gray-300">
                                            Arquivo selecionado: <strong>{selectedLogo.name}</strong>
                                        </p>
                                    ) : null}
                                </FormSection>
                                <div className="mt-4">
                                    <PrimaryButton type="submit" disabled={logoForm.processing || !selectedLogo}>
                                        {settings.company_logo_url ? 'Substituir logotipo' : 'Enviar logotipo'}
                                    </PrimaryButton>
                                </div>
                            </form>
                        </div>
                    )}
                    {activeTab === 'numeracoes' && (
                        <>
                        <form onSubmit={submitSequences}>
                            <FormSection
                                title="Numerações de documentos"
                                description="Prefixo e próximo número por tipo de documento. Filial vazia = sequência global do tenant."
                            >
                                <div className="space-y-3">
                                    {sequencesForm.data.sequences.map((row, index) => (
                                        <div key={row.id ?? `new-${index}`} className="grid gap-3 rounded-lg border border-gray-100 p-3 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,0.8fr)_minmax(0,0.8fr)_auto] dark:border-gray-800">
                                            <div>
                                                <InputLabel value="Tipo" />
                                                <Select
                                                    className="mt-1 block w-full"
                                                    value={row.document_type}
                                                    onChange={(e) => updateSequence(index, 'document_type', e.target.value)}
                                                >
                                                    {documentTypes.map((type) => (
                                                        <option key={type.value} value={type.value}>{type.label}</option>
                                                    ))}
                                                </Select>
                                            </div>
                                            <div>
                                                <InputLabel value="Filial" />
                                                <Select
                                                    className="mt-1 block w-full"
                                                    value={row.branch_id ?? ''}
                                                    onChange={(e) => updateSequence(index, 'branch_id', e.target.value)}
                                                    allowEmpty
                                                    emptyLabel="Global (tenant)"
                                                >
                                                    {branches.map((branch) => (
                                                        <option key={branch.id} value={branch.id}>{branch.name}</option>
                                                    ))}
                                                </Select>
                                            </div>
                                            <div>
                                                <InputLabel value="Prefixo" />
                                                <TextInput
                                                    className="mt-1 block w-full"
                                                    value={row.prefix ?? ''}
                                                    onChange={(e) => updateSequence(index, 'prefix', e.target.value)}
                                                    placeholder={sequencePrefixHints[row.document_type] ?? ''}
                                                />
                                            </div>
                                            <div>
                                                <InputLabel value="Próximo nº" />
                                                <TextInput
                                                    type="number"
                                                    min="1"
                                                    className="mt-1 block w-full"
                                                    value={row.next_number}
                                                    onChange={(e) => updateSequence(index, 'next_number', Number(e.target.value) || 1)}
                                                />
                                            </div>
                                            <div className="flex items-end">
                                                <SecondaryButton type="button" onClick={() => removeSequence(index)}>Remover</SecondaryButton>
                                            </div>
                                            <p className="md:col-span-5 text-xs text-gray-500">
                                                Próximo código: <strong>{row.prefix ?? ''}{row.next_number}</strong>
                                                {' · '}
                                                {documentTypeLabel(row.document_type)}
                                                {' · '}
                                                {branchLabel(row.branch_id)}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <SecondaryButton type="button" onClick={addSequence}>Adicionar sequência</SecondaryButton>
                                    <PrimaryButton type="submit" disabled={sequencesForm.processing}>Salvar numerações</PrimaryButton>
                                </div>
                            </FormSection>
                        </form>
                        <form onSubmit={submitFiscalSequences} className="mt-8">
                            <FormSection
                                title="Numeração fiscal (NF-e, NFC-e, NFS-e)"
                                description="Próximo número por filial, tipo, série e ambiente da filial. A transmissão consome este número; não defina um valor já usado em documento da mesma série."
                            >
                                {fiscalSequencesForm.data.sequences.length === 0 ? (
                                    <p className="text-sm text-gray-500 dark:text-gray-400">
                                        Nenhuma sequência fiscal cadastrada ainda. Adicione uma linha ou emita a primeira nota para a filial.
                                    </p>
                                ) : null}
                                <div className="space-y-3">
                                    {fiscalSequencesForm.data.sequences.map((row, index) => {
                                        const locked = Boolean(row.id);

                                        return (
                                            <div
                                                key={row.id ?? `new-fiscal-${index}`}
                                                className="grid gap-3 rounded-lg border border-gray-100 p-3 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,0.6fr)_minmax(0,0.8fr)_minmax(0,0.8fr)_auto] dark:border-gray-800"
                                            >
                                                <div>
                                                    <InputLabel value="Filial" />
                                                    <Select
                                                        className="mt-1 block w-full"
                                                        value={row.branch_id ?? ''}
                                                        onChange={(e) => updateFiscalSequence(index, 'branch_id', e.target.value)}
                                                        disabled={locked}
                                                    >
                                                        {branches.map((branch) => (
                                                            <option key={branch.id} value={branch.id}>{branch.name}</option>
                                                        ))}
                                                    </Select>
                                                </div>
                                                <div>
                                                    <InputLabel value="Tipo" />
                                                    <Select
                                                        className="mt-1 block w-full"
                                                        value={row.type}
                                                        onChange={(e) => updateFiscalSequence(index, 'type', e.target.value)}
                                                        disabled={locked}
                                                    >
                                                        {fiscalDocumentTypes.map((type) => (
                                                            <option key={type.value} value={type.value}>{type.label}</option>
                                                        ))}
                                                    </Select>
                                                </div>
                                                <div>
                                                    <InputLabel value="Série" />
                                                    <TextInput
                                                        className="mt-1 block w-full"
                                                        value={row.series ?? ''}
                                                        onChange={(e) => updateFiscalSequence(index, 'series', e.target.value)}
                                                        disabled={locked}
                                                    />
                                                </div>
                                                <div>
                                                    <InputLabel value="Ambiente" />
                                                    <p className="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                                        {fiscalEnvironmentLabel(row.branch_id)}
                                                    </p>
                                                </div>
                                                <div>
                                                    <InputLabel value="Próximo nº" />
                                                    <TextInput
                                                        type="number"
                                                        min="1"
                                                        className="mt-1 block w-full"
                                                        value={row.next_number}
                                                        onChange={(e) => updateFiscalSequence(index, 'next_number', Number(e.target.value) || 1)}
                                                    />
                                                </div>
                                                <div className="flex items-end">
                                                    <SecondaryButton type="button" onClick={() => removeFiscalSequence(index)}>Remover</SecondaryButton>
                                                </div>
                                                <p className="md:col-span-6 text-xs text-gray-500">
                                                    Próxima NF: <strong>{row.next_number}</strong>
                                                    {' · '}
                                                    {fiscalTypeLabel(row.type)}
                                                    {' · '}
                                                    Série {row.series}
                                                    {' · '}
                                                    {branchLabel(row.branch_id)}
                                                    {' · '}
                                                    {fiscalEnvironmentLabel(row.branch_id)}
                                                </p>
                                            </div>
                                        );
                                    })}
                                </div>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <SecondaryButton type="button" onClick={addFiscalSequence}>Adicionar sequência fiscal</SecondaryButton>
                                    <PrimaryButton type="submit" disabled={fiscalSequencesForm.processing}>Salvar numeração fiscal</PrimaryButton>
                                </div>
                            </FormSection>
                        </form>
                        </>
                    )}
                    {activeTab === 'movimentacoes' && (
                        <form onSubmit={submitRentalSettings}>
                            <FormSection
                                title="Locação"
                                description="Defina se a equipe pode informar o bem seriado já na abertura da locação."
                            >
                                <div className="space-y-4">
                                    <label className="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-200">
                                        <input
                                            type="checkbox"
                                            className="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                            checked={Boolean(form.data.rental_asset_selection_enabled)}
                                            onChange={(e) => {
                                                const enabled = e.target.checked;
                                                form.setData({
                                                    rental_asset_selection_enabled: enabled,
                                                    rental_asset_selection_required: enabled
                                                        ? form.data.rental_asset_selection_required
                                                        : false,
                                                });
                                            }}
                                        />
                                        <span>
                                            <strong>Permitir informar o bem na locação</strong>
                                            <span className="mt-1 block text-gray-500 dark:text-gray-400">
                                                Ao adicionar produto seriado, exibe seleção de bem na tela de locações.
                                            </span>
                                        </span>
                                    </label>

                                    {form.data.rental_asset_selection_enabled ? (
                                        <label className="ml-7 flex items-start gap-3 text-sm text-gray-700 dark:text-gray-200">
                                            <input
                                                type="checkbox"
                                                className="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                                checked={Boolean(form.data.rental_asset_selection_required)}
                                                onChange={(e) => form.setData('rental_asset_selection_required', e.target.checked)}
                                            />
                                            <span>
                                                <strong>Obrigatório escolher o bem na abertura</strong>
                                                <span className="mt-1 block text-gray-500 dark:text-gray-400">
                                                    Se desmarcado, o bem pode ficar em aberto e ser definido depois da aprovação.
                                                </span>
                                            </span>
                                        </label>
                                    ) : null}
                                </div>
                            </FormSection>
                            <FormSection
                                title="Cobrança e renovação"
                                description="Os ciclos de cobrança têm no máximo 30 dias; o último cobra só os dias usados, pelo valor diário do contrato."
                                className="mt-6"
                            >
                                <div className="grid gap-6 lg:grid-cols-2">
                                    <div>
                                        <InputLabel htmlFor="rental_billing_period_model" value="Período cobrado" />
                                        <Select
                                            id="rental_billing_period_model"
                                            className="mt-1 block w-full"
                                            value={form.data.rental_billing_period_model}
                                            onChange={(e) => form.setData('rental_billing_period_model', e.target.value)}
                                        >
                                            {rentalBillingPeriodOptions.map((option) => (
                                                <option key={option.value} value={option.value}>{option.label}</option>
                                            ))}
                                        </Select>
                                        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Envio e retorno recalculam os ciclos ainda não faturados; ciclo faturado não muda.
                                        </p>
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="rental_renewal_mode" value="Ao renovar" />
                                        <Select
                                            id="rental_renewal_mode"
                                            className="mt-1 block w-full"
                                            value={form.data.rental_renewal_mode}
                                            onChange={(e) => form.setData('rental_renewal_mode', e.target.value)}
                                        >
                                            {rentalRenewalModeOptions.map((option) => (
                                                <option key={option.value} value={option.value}>{option.label}</option>
                                            ))}
                                        </Select>
                                        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            A renovação pede a nova data de fim (e, se quiser, o valor do período renovado) e devolve a locação a Ativo.
                                        </p>
                                    </div>
                                </div>
                            </FormSection>
                            <FormSection
                                title="Ordens de serviço"
                                description="Geração de O.S. a partir de envios e retornos de locação."
                                className="mt-6"
                            >
                                <div className="grid gap-6 lg:grid-cols-2">
                                    <div className="space-y-4">
                                        <p className="text-sm font-medium text-gray-900 dark:text-gray-100">Envio</p>
                                        <div>
                                            <InputLabel value="Quando gerar" />
                                            <Select
                                                className="mt-1 block w-full"
                                                value={form.data.shipment_service_order_mode}
                                                onChange={(e) => form.setData('shipment_service_order_mode', e.target.value)}
                                            >
                                                {serviceOrderModeOptions.map((option) => (
                                                    <option key={option.value} value={option.value}>{option.label}</option>
                                                ))}
                                            </Select>
                                        </div>
                                        <div>
                                            <InputLabel value="Como agrupar" />
                                            <Select
                                                className="mt-1 block w-full"
                                                value={form.data.shipment_service_order_grouping}
                                                onChange={(e) => form.setData('shipment_service_order_grouping', e.target.value)}
                                            >
                                                {serviceOrderGroupingOptions.map((option) => (
                                                    <option key={option.value} value={option.value}>{option.label}</option>
                                                ))}
                                            </Select>
                                        </div>
                                    </div>
                                    <div className="space-y-4">
                                        <p className="text-sm font-medium text-gray-900 dark:text-gray-100">Retorno</p>
                                        <div>
                                            <InputLabel value="Quando gerar" />
                                            <Select
                                                className="mt-1 block w-full"
                                                value={form.data.rental_return_service_order_mode}
                                                onChange={(e) => form.setData('rental_return_service_order_mode', e.target.value)}
                                            >
                                                {serviceOrderModeOptions.map((option) => (
                                                    <option key={option.value} value={option.value}>{option.label}</option>
                                                ))}
                                            </Select>
                                        </div>
                                        <div>
                                            <InputLabel value="Como agrupar" />
                                            <Select
                                                className="mt-1 block w-full"
                                                value={form.data.rental_return_service_order_grouping}
                                                onChange={(e) => form.setData('rental_return_service_order_grouping', e.target.value)}
                                            >
                                                {serviceOrderGroupingOptions.map((option) => (
                                                    <option key={option.value} value={option.value}>{option.label}</option>
                                                ))}
                                            </Select>
                                        </div>
                                    </div>
                                </div>
                            </FormSection>
                            <div className="mt-4">
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    Salvar regras de locação
                                </PrimaryButton>
                            </div>
                        </form>
                    )}
                    {activeTab === 'fiscal' && (
                        <form onSubmit={submitFiscalSettings}>
                            <FormSection
                                title="Emissão automática de documentos fiscais"
                                description="Define se NF-e (vendas) e NFS-e (ordens de serviço) são geradas ao concretizar o documento comercial."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="NF-e em vendas aprovadas" />
                                        <Select
                                            className="mt-1 block w-full"
                                            value={form.data.auto_emit_sale_nfe_mode}
                                            onChange={(e) => form.setData('auto_emit_sale_nfe_mode', e.target.value)}
                                        >
                                            {nfceModeOptions.map((option) => (
                                                <option key={option.value} value={option.value}>{option.label}</option>
                                            ))}
                                        </Select>
                                        <p className="mt-1 text-xs text-gray-500">
                                            Disparado ao salvar venda com situação aprovada.
                                        </p>
                                    </div>
                                    <div>
                                        <InputLabel value="NFS-e ao concretizar O.S." />
                                        <Select
                                            className="mt-1 block w-full"
                                            value={form.data.auto_emit_service_order_nfse_mode}
                                            onChange={(e) => form.setData('auto_emit_service_order_nfse_mode', e.target.value)}
                                        >
                                            {nfceModeOptions.map((option) => (
                                                <option key={option.value} value={option.value}>{option.label}</option>
                                            ))}
                                        </Select>
                                        <p className="mt-1 text-xs text-gray-500">
                                            Disparado na transição para Concretizada.
                                        </p>
                                    </div>
                                </div>
                            </FormSection>
                            <div className="mt-4">
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    Salvar configurações fiscais
                                </PrimaryButton>
                            </div>
                        </form>
                    )}
                    {activeTab === 'notificacoes' && (
                        <form onSubmit={submitNotificationSettings}>
                            <FormSection
                                title="Alertas por evento"
                                description="Escolha quais eventos disparam alerta in-app e e-mail."
                            >
                                <div className="space-y-4">
                                    {(notificationSettings.events ?? []).map((event) => (
                                        <div key={event.key} className="rounded-lg border border-gray-100 p-4 dark:border-gray-800">
                                            <p className="font-medium text-gray-900 dark:text-gray-100">{event.label}</p>
                                            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">{event.description}</p>
                                            <div className="mt-3 flex flex-wrap gap-6">
                                                <ToggleSwitch
                                                    label="In-app"
                                                    checked={Boolean(form.data.notification_channels?.[event.key]?.in_app)}
                                                    onChange={(checked) => patchNotificationChannel(event.key, 'in_app', checked)}
                                                />
                                                <ToggleSwitch
                                                    label="E-mail"
                                                    checked={Boolean(form.data.notification_channels?.[event.key]?.email)}
                                                    onChange={(checked) => patchNotificationChannel(event.key, 'email', checked)}
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </FormSection>
                            <div className="mt-4">
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    Salvar notificações
                                </PrimaryButton>
                            </div>
                        </form>
                    )}
                    {activeTab === 'smtp' && (
                        <form onSubmit={submitMailSettings}>
                            <FormSection
                                title="Servidor SMTP"
                                description="Credenciais usadas para envio de e-mails transacionais do tenant."
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Host SMTP" />
                                        <TextInput className="mt-1 block w-full" value={form.data.smtp_host} onChange={(e) => form.setData('smtp_host', e.target.value)} />
                                    </div>
                                    <div>
                                        <InputLabel value="Porta" />
                                        <TextInput className="mt-1 block w-full" value={form.data.smtp_port} onChange={(e) => form.setData('smtp_port', e.target.value)} />
                                    </div>
                                    <div>
                                        <InputLabel value="Usuário" />
                                        <TextInput className="mt-1 block w-full" value={form.data.smtp_username} onChange={(e) => form.setData('smtp_username', e.target.value)} />
                                    </div>
                                    <div>
                                        <InputLabel value="Senha" />
                                        <TextInput type="password" className="mt-1 block w-full" value={form.data.smtp_password} onChange={(e) => form.setData('smtp_password', e.target.value)} placeholder={mailSettings.smtp_password_set ? '•••••••• (mantida)' : 'Informe a senha'} />
                                    </div>
                                    <div>
                                        <InputLabel value="Criptografia" />
                                        <Select className="mt-1 block w-full" value={form.data.smtp_encryption} onChange={(e) => form.setData('smtp_encryption', e.target.value)}>
                                            <option value="tls">TLS</option>
                                            <option value="ssl">SSL</option>
                                            <option value="none">Nenhuma</option>
                                        </Select>
                                    </div>
                                    <div>
                                        <InputLabel value="Remetente (e-mail)" />
                                        <TextInput type="email" className="mt-1 block w-full" value={form.data.smtp_from_address} onChange={(e) => form.setData('smtp_from_address', e.target.value)} />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <InputLabel value="Remetente (nome)" />
                                        <TextInput className="mt-1 block w-full max-w-md" value={form.data.smtp_from_name} onChange={(e) => form.setData('smtp_from_name', e.target.value)} />
                                    </div>
                                </div>
                            </FormSection>
                            <div className="mt-4">
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    Salvar SMTP
                                </PrimaryButton>
                            </div>
                        </form>
                    )}
                    {activeTab === 'dominio' && (
                        <FormAlert tone="info">
                            Domínio personalizado ainda não está disponível nesta versão. Use o endereço padrão provisionado
                            para cada empresa (identificador.{tenantSuffix}).
                        </FormAlert>
                    )}
                </ModuleTabsShell>
            </AppShell>
        </>
    );
}
