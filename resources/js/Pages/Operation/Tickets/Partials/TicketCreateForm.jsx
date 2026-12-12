import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import PersonPicker from '@/Components/Form/PersonPicker';
import Select from '@/Components/Form/Select';
import FormSection from '@/Components/FormSection';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FileDropzone from '@/Components/FileDropzone';
import TextInput from '@/Components/TextInput';
import { hideWhenSingleOption, useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import TicketSummaryPanel from '@/Pages/Operation/Tickets/Partials/TicketSummaryPanel';
import {
    ticketCategoryLabels,
    ticketPriorityLabels,
} from '@/config/constants';
import { textareaClasses } from '@/config/formClasses';
import axios from 'axios';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';

const channelOptions = [
    { value: 'internal', label: 'Interno' },
    { value: 'phone', label: 'Telefone' },
    { value: 'email', label: 'E-mail' },
    { value: 'portal', label: 'Portal' },
];

export function TicketCreateForm({
    partners = [],
    branches = [],
    users = [],
    defaultBranchId = null,
    onCancel,
    onSuccess,
}) {
    const formId = useId();
    const [files, setFiles] = useState([]);
    const [rentals, setRentals] = useState([]);
    const [equipment, setEquipment] = useState([]);
    const [loadingRentals, setLoadingRentals] = useState(false);
    const [loadingEquipment, setLoadingEquipment] = useState(false);

    const form = useForm({
        branch_id: defaultBranchId ?? branches[0]?.id ?? '',
        partner_id: '',
        parent_id: '',
        asset_id: '',
        product_id: '',
        subject: '',
        description: '',
        category: 'other',
        priority: 'medium',
        channel: 'internal',
        assigned_to: '',
        requester_name: '',
        requester_email: '',
    });

    const { data, setData, processing, errors, clearErrors } = form;
    const showEssentialCreate = useEssentialCreateMode(null);

    useEffect(() => {
        if (!data.partner_id) {
            setRentals([]);
            setEquipment([]);
            setData('parent_id', '');
            setData('asset_id', '');
            setData('product_id', '');
            return;
        }

        let cancelled = false;
        setLoadingRentals(true);

        axios.get(route('api.lookup.partners.active-rentals', data.partner_id))
            .then((response) => {
                if (cancelled) {
                    return;
                }
                setRentals(response.data.rentals ?? []);
            })
            .finally(() => {
                if (!cancelled) {
                    setLoadingRentals(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [data.partner_id]);

    useEffect(() => {
        if (!data.parent_id) {
            setEquipment([]);
            setData('asset_id', '');
            setData('product_id', '');
            return;
        }

        const rental = rentals.find((entry) => String(entry.id) === String(data.parent_id));
        if (rental?.branch_id && !data.branch_id) {
            setData('branch_id', rental.branch_id);
        }

        let cancelled = false;
        setLoadingEquipment(true);

        axios.get(route('api.lookup.commercial-documents.involved-equipment', data.parent_id))
            .then((response) => {
                if (cancelled) {
                    return;
                }
                setEquipment(response.data.equipment ?? []);
            })
            .finally(() => {
                if (!cancelled) {
                    setLoadingEquipment(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [data.parent_id, rentals]);

    const handleEquipmentChange = (value) => {
        const selected = equipment.find((entry) => {
            if (entry.type === 'asset') {
                return String(entry.asset_id) === String(value);
            }
            return String(entry.product_id) === String(value);
        });

        if (!selected) {
            setData((current) => ({ ...current, asset_id: '', product_id: '' }));
            return;
        }

        if (selected.type === 'asset') {
            setData((current) => ({
                ...current,
                asset_id: selected.asset_id,
                product_id: selected.product_id ?? '',
            }));
            return;
        }

        setData((current) => ({
            ...current,
            asset_id: '',
            product_id: selected.product_id,
        }));
    };

    const equipmentValue = data.asset_id || data.product_id || '';

    const submit = (e) => {
        e.preventDefault();
        form.transform((payload) => ({
            ...payload,
            assigned_to: payload.assigned_to || null,
            parent_id: payload.parent_id || null,
            asset_id: payload.asset_id || null,
            product_id: payload.product_id || null,
            files,
        }));
        form.post(route('operation.tickets.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        });
    };

    const partnerName = partners.find((p) => String(p.id) === String(data.partner_id))?.name ?? '';

    return (
        <form id={formId} onSubmit={submit}>
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="space-y-4">
                    {showEssentialCreate ? (
                        <>
                            <FormSection title="Chamado" icon="headset" dataTourSection="dados" description="Cliente, assunto e descrição para abrir o chamado." collapsible={false}>
                                <FormGrid>
                                    {!hideWhenSingleOption(branches, showEssentialCreate) && (
                                    <FormField label="Filial" htmlFor="branch_id" required span={6} error={errors.branch_id}>
                                        <EntityRelationField
                                            relationKey="branch"
                                            value={data.branch_id ?? ''}
                                            onChange={(val) => setData('branch_id', val || '')}
                                            options={branches}
                                            hasError={Boolean(errors.branch_id)}
                                        />
                                    </FormField>
                                    )}
                                    <FormField label="Cliente" htmlFor="partner_id" required span={hideWhenSingleOption(branches, showEssentialCreate) ? 12 : 6} error={errors.partner_id}>
                                        <EntityRelationField
                                            relationKey="client"
                                            value={data.partner_id ?? ''}
                                            onChange={(val) => {
                                                setData('partner_id', val || '');
                                                if (val) {
                                                    clearErrors('partner_id');
                                                }
                                            }}
                                            options={partners}
                                            hasError={Boolean(errors.partner_id)}
                                        />
                                    </FormField>
                                    <FormField label="Assunto" htmlFor="subject" required span={12} error={errors.subject}>
                                        <TextInput
                                            id="subject"
                                            className="block w-full"
                                            value={data.subject}
                                            onChange={(e) => setData('subject', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField label="Descrição" htmlFor="description" span={12} error={errors.description}>
                                        <textarea
                                            id="description"
                                            rows={4}
                                            className={textareaClasses}
                                            value={data.description}
                                            onChange={(e) => setData('description', e.target.value)}
                                        />
                                    </FormField>
                                </FormGrid>
                            </FormSection>

                            <FormAdvancedSection description="Filial, locação, equipamento, classificação e anexos.">
                                <div className="space-y-4">
                                    <FormGrid>
                                        {hideWhenSingleOption(branches, showEssentialCreate) && (
                                        <FormField label="Filial" htmlFor="branch_id" required span={12} error={errors.branch_id}>
                                            <EntityRelationField
                                                relationKey="branch"
                                                value={data.branch_id ?? ''}
                                                onChange={(val) => setData('branch_id', val || '')}
                                                options={branches}
                                                hasError={Boolean(errors.branch_id)}
                                            />
                                        </FormField>
                                        )}
                                        <FormField label="Contrato / locação ativa" span={6} error={errors.parent_id}>
                                            <Select
                                                value={data.parent_id ?? ''}
                                                onChange={(e) => setData('parent_id', e.target.value)}
                                                disabled={!data.partner_id || loadingRentals}
                                            >
                                                <option value="">
                                                    {loadingRentals ? 'Carregando…' : 'Nenhum (avulso)'}
                                                </option>
                                                {rentals.map((rental) => (
                                                    <option key={rental.id} value={rental.id}>
                                                        {rental.label ?? rental.number}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        <FormField label="Equipamento" span={6} error={errors.asset_id || errors.product_id}>
                                            <Select
                                                value={equipmentValue}
                                                onChange={(e) => handleEquipmentChange(e.target.value)}
                                                disabled={!data.parent_id || loadingEquipment}
                                            >
                                                <option value="">
                                                    {loadingEquipment ? 'Carregando…' : 'Não informado'}
                                                </option>
                                                {equipment.map((entry) => {
                                                    const value = entry.type === 'asset' ? entry.asset_id : entry.product_id;
                                                    return (
                                                        <option key={`${entry.type}-${value}`} value={value}>
                                                            {entry.label}
                                                        </option>
                                                    );
                                                })}
                                            </Select>
                                        </FormField>
                                        <FormField label="Categoria" htmlFor="category" span={4} error={errors.category}>
                                            <Select value={data.category} onChange={(e) => setData('category', e.target.value)}>
                                                {Object.entries(ticketCategoryLabels).map(([value, label]) => (
                                                    <option key={value} value={value}>{label}</option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        <FormField label="Prioridade" htmlFor="priority" span={4} error={errors.priority}>
                                            <Select value={data.priority} onChange={(e) => setData('priority', e.target.value)}>
                                                {Object.entries(ticketPriorityLabels).map(([value, label]) => (
                                                    <option key={value} value={value}>{label}</option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        <FormField label="Canal" htmlFor="channel" span={4} error={errors.channel}>
                                            <Select value={data.channel} onChange={(e) => setData('channel', e.target.value)}>
                                                {channelOptions.map((option) => (
                                                    <option key={option.value} value={option.value}>{option.label}</option>
                                                ))}
                                            </Select>
                                        </FormField>
                                        <FormField label="Responsável" htmlFor="assigned_to" span={6} error={errors.assigned_to}>
                                            <PersonPicker
                                                value={data.assigned_to ?? ''}
                                                onChange={(val) => setData('assigned_to', val || '')}
                                                options={users}
                                                allowEmpty
                                            />
                                        </FormField>
                                        <FormField label="Solicitante" span={6} error={errors.requester_name}>
                                            <TextInput
                                                className="block w-full"
                                                value={data.requester_name}
                                                onChange={(e) => setData('requester_name', e.target.value)}
                                                placeholder="Nome de quem abriu"
                                            />
                                        </FormField>
                                        <FormField label="E-mail solicitante" span={6} error={errors.requester_email}>
                                            <TextInput
                                                type="email"
                                                className="block w-full"
                                                value={data.requester_email}
                                                onChange={(e) => setData('requester_email', e.target.value)}
                                            />
                                        </FormField>
                                    </FormGrid>
                                    <FileDropzone
                                        accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"
                                        multiple
                                        onFiles={(incoming) => setFiles((current) => [...current, ...incoming])}
                                        hint="Anexe fotos, PDFs ou documentos relacionados ao chamado"
                                    />
                                    {files.length > 0 && (
                                        <ul className="space-y-1 text-sm text-gray-600 dark:text-gray-300">
                                            {files.map((file, index) => (
                                                <li key={`${file.name}-${index}`} className="flex items-center justify-between gap-2">
                                                    <span className="truncate">{file.name}</span>
                                                    <button
                                                        type="button"
                                                        className="text-red-600 hover:underline"
                                                        onClick={() => setFiles((current) => current.filter((_, i) => i !== index))}
                                                    >
                                                        Remover
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {errors.files && <p className="text-sm text-red-600">{errors.files}</p>}
                                </div>
                            </FormAdvancedSection>
                        </>
                    ) : (
                        <>
                    <FormSection title="Identificação" icon="headset" dataTourSection="dados" collapsible={false}>
                        <FormGrid>
                            <FormField label="Filial" htmlFor="branch_id" required span={6} error={errors.branch_id}>
                                <EntityRelationField
                                    relationKey="branch"
                                    value={data.branch_id ?? ''}
                                    onChange={(val) => setData('branch_id', val || '')}
                                    options={branches}
                                    hasError={Boolean(errors.branch_id)}
                                />
                            </FormField>
                            <FormField label="Cliente" htmlFor="partner_id" required span={6} error={errors.partner_id}>
                                <EntityRelationField
                                    relationKey="client"
                                    value={data.partner_id ?? ''}
                                    onChange={(val) => {
                                        setData('partner_id', val || '');
                                        if (val) {
                                            clearErrors('partner_id');
                                        }
                                    }}
                                    options={partners}
                                    hasError={Boolean(errors.partner_id)}
                                />
                            </FormField>
                            <FormField label="Contrato / locação ativa" span={6} error={errors.parent_id}>
                                <Select
                                    value={data.parent_id ?? ''}
                                    onChange={(e) => setData('parent_id', e.target.value)}
                                    disabled={!data.partner_id || loadingRentals}
                                >
                                    <option value="">
                                        {loadingRentals ? 'Carregando…' : 'Nenhum (avulso)'}
                                    </option>
                                    {rentals.map((rental) => (
                                        <option key={rental.id} value={rental.id}>
                                            {rental.label ?? rental.number}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Equipamento" span={6} error={errors.asset_id || errors.product_id}>
                                <Select
                                    value={equipmentValue}
                                    onChange={(e) => handleEquipmentChange(e.target.value)}
                                    disabled={!data.parent_id || loadingEquipment}
                                >
                                    <option value="">
                                        {loadingEquipment ? 'Carregando…' : 'Não informado'}
                                    </option>
                                    {equipment.map((entry) => {
                                        const value = entry.type === 'asset' ? entry.asset_id : entry.product_id;
                                        return (
                                            <option key={`${entry.type}-${value}`} value={value}>
                                                {entry.label}
                                            </option>
                                        );
                                    })}
                                </Select>
                            </FormField>
                            <FormField label="Assunto" htmlFor="subject" required span={12} error={errors.subject}>
                                <TextInput
                                    id="subject"
                                    className="block w-full"
                                    value={data.subject}
                                    onChange={(e) => setData('subject', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Descrição" htmlFor="description" span={12} error={errors.description}>
                                <textarea
                                    id="description"
                                    rows={4}
                                    className={textareaClasses}
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="Classificação" icon="tags" collapsible={false}>
                        <FormGrid>
                            <FormField label="Categoria" htmlFor="category" span={4} error={errors.category}>
                                <Select value={data.category} onChange={(e) => setData('category', e.target.value)}>
                                    {Object.entries(ticketCategoryLabels).map(([value, label]) => (
                                        <option key={value} value={value}>{label}</option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Prioridade" htmlFor="priority" span={4} error={errors.priority}>
                                <Select value={data.priority} onChange={(e) => setData('priority', e.target.value)}>
                                    {Object.entries(ticketPriorityLabels).map(([value, label]) => (
                                        <option key={value} value={value}>{label}</option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Canal" htmlFor="channel" span={4} error={errors.channel}>
                                <Select value={data.channel} onChange={(e) => setData('channel', e.target.value)}>
                                    {channelOptions.map((option) => (
                                        <option key={option.value} value={option.value}>{option.label}</option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Responsável" htmlFor="assigned_to" span={6} error={errors.assigned_to}>
                                <PersonPicker
                                    value={data.assigned_to ?? ''}
                                    onChange={(val) => setData('assigned_to', val || '')}
                                    options={users}
                                    allowEmpty
                                />
                            </FormField>
                            <FormField label="Solicitante" span={6} error={errors.requester_name}>
                                <TextInput
                                    className="block w-full"
                                    value={data.requester_name}
                                    onChange={(e) => setData('requester_name', e.target.value)}
                                    placeholder="Nome de quem abriu"
                                />
                            </FormField>
                            <FormField label="E-mail solicitante" span={6} error={errors.requester_email}>
                                <TextInput
                                    type="email"
                                    className="block w-full"
                                    value={data.requester_email}
                                    onChange={(e) => setData('requester_email', e.target.value)}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="Anexos da abertura" icon="paperclip" collapsible={false}>
                        <FileDropzone
                            accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"
                            multiple
                            onFiles={(incoming) => setFiles((current) => [...current, ...incoming])}
                            hint="Anexe fotos, PDFs ou documentos relacionados ao chamado"
                        />
                        {files.length > 0 && (
                            <ul className="mt-3 space-y-1 text-sm text-gray-600 dark:text-gray-300">
                                {files.map((file, index) => (
                                    <li key={`${file.name}-${index}`} className="flex items-center justify-between gap-2">
                                        <span className="truncate">{file.name}</span>
                                        <button
                                            type="button"
                                            className="text-red-600 hover:underline"
                                            onClick={() => setFiles((current) => current.filter((_, i) => i !== index))}
                                        >
                                            Remover
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {errors.files && <p className="mt-2 text-sm text-red-600">{errors.files}</p>}
                    </FormSection>
                        </>
                    )}
                </div>

                <aside className="lg:sticky lg:top-4 lg:self-start">
                    <TicketSummaryPanel
                        branch={branches.find((b) => String(b.id) === String(data.branch_id))}
                        partnerName={partnerName}
                        subject={data.subject}
                        category={data.category}
                        priority={data.priority}
                        fileCount={files.length}
                    />
                </aside>
            </div>

            <FormActions
                formId={formId}
                processing={processing}
                submitLabel="Abrir chamado"
                onCancel={onCancel}
            />
        </form>
    );
}
