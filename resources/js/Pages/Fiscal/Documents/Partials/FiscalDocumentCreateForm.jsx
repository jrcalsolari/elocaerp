import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import { toCalendarDateInput } from '@/utils/datetime';
import FormActions from '@/Components/Form/FormActions';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import SecondaryButton from '@/Components/SecondaryButton';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { commercialDocumentTypeLabels } from '@/config/constants';
import { formatMoney } from '@/utils/money';
import { hideWhenSingleOption, useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo, useState } from 'react';

const documentTypes = [
    { value: 'nfe', label: 'NF-e' },
    { value: 'nfse', label: 'NFS-e' },
    { value: 'nfce', label: 'NFC-e' },
    { value: 'nf_purchase', label: 'NF Compra' },
];

function partnerFromDocument(document) {
    const party = document?.parties?.find((entry) => ['customer', 'client', 'supplier'].includes(entry.role));

    return party?.partner_id ?? party?.partner?.id ?? null;
}

function documentOptionLabel(document) {
    const typeLabel = commercialDocumentTypeLabels[document.type] ?? document.type;

    return `${document.number ?? document.id} · ${typeLabel}${document.total != null ? ` · ${formatMoney(document.total)}` : ''}`;
}

export function FiscalDocumentCreateForm({ documents, partners, branches, defaults = {}, onCancel, cancelHref }) {
    const formId = useId();
    const showEssentialCreate = useEssentialCreateMode(null);
    const [showPicker, setShowPicker] = useState(!defaults.commercial_document_id);
    const [selectedDocument, setSelectedDocument] = useState(null);

    const documentOptions = useMemo(
        () => documents.map((document) => ({
            id: document.id,
            name: documentOptionLabel(document),
            ...document,
        })),
        [documents],
    );

    const { data, setData, post, processing, errors } = useForm({
        type: defaults.type ?? 'nfe',
        commercial_document_id: defaults.commercial_document_id ?? '',
        partner_id: defaults.partner_id ?? '',
        branch_id: defaults.branch_id ?? branches[0]?.id ?? '',
        issue_date: defaults.issue_date ?? toCalendarDateInput(),
        subtotal: defaults.subtotal ?? '',
        tax_total: defaults.tax_total ?? '',
        total: defaults.total ?? '',
        financial_title_id: defaults.financial_title_id ?? '',
    });

    useEffect(() => {
        if (!defaults.commercial_document_id || !documents.length) {
            return;
        }

        const document = documents.find((entry) => String(entry.id) === String(defaults.commercial_document_id));

        if (document) {
            setSelectedDocument(document);
            setShowPicker(false);
        }
    }, [defaults.commercial_document_id, documents]);

    const applyCommercialDocument = (document) => {
        if (!document) {
            setSelectedDocument(null);
            setData((current) => ({
                ...current,
                commercial_document_id: '',
            }));
            setShowPicker(true);
            return;
        }

        setSelectedDocument(document);
        setShowPicker(false);
        setData((current) => ({
            ...current,
            commercial_document_id: document.id,
            partner_id: partnerFromDocument(document) ?? current.partner_id,
            branch_id: document.branch_id ?? current.branch_id,
            issue_date: document.issue_date?.slice?.(0, 10) ?? current.issue_date,
            subtotal: document.total ?? current.subtotal,
            total: document.total ?? current.total,
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('fiscal.documents.store'), { preserveScroll: true });
    };

    if (showPicker) {
        return (
            <form id={formId} onSubmit={(e) => e.preventDefault()} className="space-y-4">
                <FormSection
                    title="Origem"
                    icon="search"
                    description="Selecione o documento comercial que originará a nota fiscal."
                    collapsible={false}
                >
                    <FormField label="Documento comercial" htmlFor="commercial_document_id" required span={12}>
                        <EntityRelationField
                            relationKey="commercialDocument"
                            id="commercial_document_id"
                            value={data.commercial_document_id ?? ''}
                            onChange={(val) => {
                                const document = documentOptions.find((entry) => String(entry.id) === String(val));
                                applyCommercialDocument(document ?? null);
                            }}
                            options={documentOptions}
                            allowEmpty
                            placeholder="Buscar pedido, locação ou compra…"
                        />
                    </FormField>
                </FormSection>
                <FormActions formId={formId} processing={false} submitLabel="Continuar" onCancel={onCancel} cancelHref={cancelHref} />
            </form>
        );
    }

    const fiscalTypeForAlert = ['nfe', 'nfce', 'nfse'].includes(data.type) ? data.type : null;

    return (
        <form id={formId} onSubmit={submit} className="space-y-4">
            {fiscalTypeForAlert && <FiscalEmissionSetupAlert documentType={fiscalTypeForAlert} />}
            <div className="flex items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900/40">
                <div>
                    <p className="text-xs uppercase tracking-wide text-gray-500">Documento de origem</p>
                    <p className="font-medium text-gray-900 dark:text-gray-100">
                        {selectedDocument ? documentOptionLabel(selectedDocument) : data.commercial_document_id || 'Sem vínculo'}
                    </p>
                </div>
                <SecondaryButton type="button" onClick={() => applyCommercialDocument(null)}>
                    Trocar origem
                </SecondaryButton>
            </div>

            <FormSection title="Nota fiscal" icon="file-invoice" description="Tipo e total; demais campos fiscais no modo avançado." collapsible={false}>
                <FormGrid>
                    <FormField label="Tipo" htmlFor="type" required span={4} error={errors.type}>
                        <Select id="type" value={data.type} onChange={(e) => setData('type', e.target.value)} required hasError={Boolean(errors.type)}>
                            {documentTypes.map((t) => (
                                <option key={t.value} value={t.value}>{t.label}</option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Total" htmlFor="total" required span={4} error={errors.total}>
                        <TextInput
                            id="total"
                            type="number"
                            step="0.01"
                            min="0"
                            className="block w-full"
                            value={data.total}
                            onChange={(e) => setData('total', e.target.value)}
                            required
                            hasError={Boolean(errors.total)}
                        />
                    </FormField>
                </FormGrid>
            </FormSection>

            <FormAdvancedSection description="Emissão, filial, parceiro e valores detalhados.">
                <FormGrid>
                    <FormField label="Data de emissão" htmlFor="issue_date" span={4}>
                        <TextInput id="issue_date" type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                    </FormField>
                    {!hideWhenSingleOption(branches, showEssentialCreate) && (
                        <FormField label="Filial" htmlFor="branch_id" span={4}>
                            <EntityRelationField
                                relationKey="branch"
                                id="branch_id"
                                value={data.branch_id ?? ''}
                                onChange={(val) => setData('branch_id', val || null)}
                                options={branches}
                            />
                        </FormField>
                    )}
                    <FormField label="Parceiro" htmlFor="partner_id" span={4}>
                        <EntityRelationField
                            relationKey="partner"
                            id="partner_id"
                            value={data.partner_id ?? ''}
                            onChange={(val) => setData('partner_id', val || null)}
                            options={partners}
                            allowEmpty
                        />
                    </FormField>
                    <FormField label="Subtotal" htmlFor="subtotal" span={4}>
                        <TextInput id="subtotal" type="number" step="0.01" min="0" className="block w-full" value={data.subtotal} onChange={(e) => setData('subtotal', e.target.value)} />
                    </FormField>
                    <FormField label="Impostos" htmlFor="tax_total" span={4}>
                        <TextInput id="tax_total" type="number" step="0.01" min="0" className="block w-full" value={data.tax_total} onChange={(e) => setData('tax_total', e.target.value)} />
                    </FormField>
                </FormGrid>
            </FormAdvancedSection>

            <input type="hidden" name="financial_title_id" value={data.financial_title_id} readOnly />
            <FormActions formId={formId} processing={processing} submitLabel="Salvar rascunho" onCancel={onCancel} cancelHref={cancelHref} />
        </form>
    );
}
