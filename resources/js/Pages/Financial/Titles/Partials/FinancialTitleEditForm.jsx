import AttachmentManager from '@/Components/AttachmentManager';
import CustomFieldsPanel from '@/Components/CustomFieldsPanel';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import TextInput from '@/Components/TextInput';
import { isRequired } from '@/utils/formRequired';
import { useForm } from '@inertiajs/react';
import { useId, useState } from 'react';

const tabs = [
    { id: 'lancamento', label: 'Lançamento', icon: 'file-lines' },
    { id: 'outras', label: 'Outras info', icon: 'circle-info' },
    { id: 'extras', label: 'Campos extras', icon: 'sliders' },
    { id: 'anexos', label: 'Anexos', icon: 'paperclip' },
];

export function FinancialTitleEditForm({
    title,
    partners,
    documents,
    costCenters,
    paymentMethods = [],
    chartOfAccounts = [],
    requiredFields = [],
    customFieldDefinitions = [],
    onCancel,
    onSuccess,
}) {
    const formId = useId();
    const [activeTab, setActiveTab] = useState('lancamento');
    const req = (field) => isRequired(field, requiredFields);
    const form = useForm({
        partner_id: title.partner_id ?? '',
        commercial_document_id: title.commercial_document_id ?? '',
        cost_center_id: title.cost_center_id ?? '',
        chart_of_account_id: title.chart_of_account_id ?? '',
        payment_method_id: title.payment_method_id ?? '',
        description: title.description ?? '',
        notes: title.notes ?? '',
        amount: title.amount ?? '',
        gross_amount: title.gross_amount ?? '',
        withholding_amount: title.withholding_amount ?? '',
        interest_amount: title.interest_amount ?? '',
        discount_amount: title.discount_amount ?? '',
        due_date: title.due_date?.slice?.(0, 10) ?? title.due_date ?? '',
        issue_date: title.issue_date?.slice?.(0, 10) ?? title.issue_date ?? '',
        competence_date: title.competence_date?.slice?.(0, 10) ?? title.competence_date ?? '',
        custom_fields: title.custom_fields ?? {},
    });
    const { data, setData, processing, errors } = form;

    const submit = (event) => {
        event.preventDefault();
        form.put(route('financial.titles.update', title.id), {
            preserveScroll: true,
            onSuccess,
        });
    };

    return (
        <form id={formId} onSubmit={submit} className="space-y-4">
            <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'lancamento' && (
                    <div className="space-y-4">
                        <FormGrid>
                            <FormField label="Descrição" htmlFor="description" required={req('description')} span={12} error={errors.description}>
                                <TextInput
                                    id="description"
                                    className="block w-full"
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                />
                            </FormField>
                        </FormGrid>
                        <FormGrid>
                            <FormField label="Parceiro" htmlFor="partner_id" required={req('partner_id')} span={6} error={errors.partner_id}>
                                <EntityRelationField
                                    relationKey="partner"
                                    id="partner_id"
                                    value={data.partner_id ?? ''}
                                    onChange={(val) => setData('partner_id', val || null)}
                                    options={partners}
                                    allowEmpty={!req('partner_id')}
                                />
                            </FormField>
                            <FormField label="Documento comercial" htmlFor="commercial_document_id" required={req('commercial_document_id')} span={6} error={errors.commercial_document_id}>
                                <EntityRelationField
                                    relationKey="commercialDocument"
                                    id="commercial_document_id"
                                    value={data.commercial_document_id ?? ''}
                                    onChange={(val) => setData('commercial_document_id', val || null)}
                                    options={documents}
                                    allowEmpty={!req('commercial_document_id')}
                                />
                            </FormField>
                        </FormGrid>
                        <FormGrid>
                            <FormField label="Centro de custo" htmlFor="cost_center_id" required={req('cost_center_id')} span={4} error={errors.cost_center_id}>
                                <EntityRelationField
                                    relationKey="costCenter"
                                    id="cost_center_id"
                                    value={data.cost_center_id ?? ''}
                                    onChange={(val) => setData('cost_center_id', val || null)}
                                    options={costCenters}
                                    allowEmpty={!req('cost_center_id')}
                                />
                            </FormField>
                            <FormField label="Plano de contas" htmlFor="chart_of_account_id" required={req('chart_of_account_id')} span={4} error={errors.chart_of_account_id}>
                                <EntityRelationField
                                    relationKey="chartOfAccount"
                                    id="chart_of_account_id"
                                    value={data.chart_of_account_id ?? ''}
                                    onChange={(val) => setData('chart_of_account_id', val || null)}
                                    options={chartOfAccounts}
                                    allowEmpty={!req('chart_of_account_id')}
                                />
                            </FormField>
                            <FormField label="Forma de pagamento" htmlFor="payment_method_id" required={req('payment_method_id')} span={4} error={errors.payment_method_id}>
                                <EntityRelationField
                                    relationKey="paymentMethod"
                                    id="payment_method_id"
                                    value={data.payment_method_id ?? ''}
                                    onChange={(val) => setData('payment_method_id', val || null)}
                                    options={paymentMethods}
                                    allowEmpty={!req('payment_method_id')}
                                    required={req('payment_method_id')}
                                    emptyLabel="Selecione"
                                />
                            </FormField>
                        </FormGrid>
                        <FormGrid>
                            <FormField label="Valor" htmlFor="amount" required={req('amount')} span={3} error={errors.amount}>
                                <CurrencyInput
                                    id="amount"
                                    className="block w-full"
                                    value={data.amount}
                                    onChange={(e) => setData('amount', e.target.value)}
                                    required={req('amount')}
                                    hasError={Boolean(errors.amount)}
                                />
                            </FormField>
                            <FormField label="Valor bruto" htmlFor="gross_amount" required={req('gross_amount')} span={3} error={errors.gross_amount}>
                                <CurrencyInput
                                    id="gross_amount"
                                    className="block w-full"
                                    value={data.gross_amount}
                                    onChange={(e) => setData('gross_amount', e.target.value)}
                                    required={req('gross_amount')}
                                    hasError={Boolean(errors.gross_amount)}
                                />
                            </FormField>
                            <FormField label="Retenção" htmlFor="withholding_amount" required={req('withholding_amount')} span={3} error={errors.withholding_amount}>
                                <CurrencyInput
                                    id="withholding_amount"
                                    className="block w-full"
                                    value={data.withholding_amount}
                                    onChange={(e) => setData('withholding_amount', e.target.value)}
                                    required={req('withholding_amount')}
                                    hasError={Boolean(errors.withholding_amount)}
                                />
                            </FormField>
                            <FormField label="Juros" htmlFor="interest_amount" required={req('interest_amount')} span={3} error={errors.interest_amount}>
                                <CurrencyInput
                                    id="interest_amount"
                                    className="block w-full"
                                    value={data.interest_amount}
                                    onChange={(e) => setData('interest_amount', e.target.value)}
                                    required={req('interest_amount')}
                                    hasError={Boolean(errors.interest_amount)}
                                />
                            </FormField>
                        </FormGrid>
                        <FormGrid>
                            <FormField label="Desconto" htmlFor="discount_amount" required={req('discount_amount')} span={4} error={errors.discount_amount}>
                                <CurrencyInput
                                    id="discount_amount"
                                    className="block w-full"
                                    value={data.discount_amount}
                                    onChange={(e) => setData('discount_amount', e.target.value)}
                                    required={req('discount_amount')}
                                    hasError={Boolean(errors.discount_amount)}
                                />
                            </FormField>
                            <FormField label="Emissão" htmlFor="issue_date" required={req('issue_date')} span={4} error={errors.issue_date}>
                                <TextInput
                                    id="issue_date"
                                    type="date"
                                    className="block w-full"
                                    value={data.issue_date}
                                    onChange={(e) => setData('issue_date', e.target.value)}
                                    required={req('issue_date')}
                                    hasError={Boolean(errors.issue_date)}
                                />
                            </FormField>
                            <FormField label="Vencimento" htmlFor="due_date" required={req('due_date')} span={4} error={errors.due_date}>
                                <TextInput
                                    id="due_date"
                                    type="date"
                                    className="block w-full"
                                    value={data.due_date}
                                    onChange={(e) => setData('due_date', e.target.value)}
                                    required={req('due_date')}
                                    hasError={Boolean(errors.due_date)}
                                />
                            </FormField>
                        </FormGrid>
                    </div>
                )}

                {activeTab === 'outras' && (
                    <div className="space-y-4">
                        <FormGrid>
                            <FormField label="Competência" htmlFor="competence_date" required={req('competence_date')} span={4} error={errors.competence_date}>
                                <TextInput
                                    id="competence_date"
                                    type="date"
                                    className="block w-full"
                                    value={data.competence_date}
                                    onChange={(e) => setData('competence_date', e.target.value)}
                                    required={req('competence_date')}
                                    hasError={Boolean(errors.competence_date)}
                                />
                            </FormField>
                        </FormGrid>
                        <FormField label="Observações" htmlFor="notes" required={req('notes')} error={errors.notes}>
                            <textarea
                                id="notes"
                                rows={5}
                                className="block w-full rounded-md border-gray-300 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                required={req('notes')}
                            />
                        </FormField>
                    </div>
                )}

                {activeTab === 'extras' && (
                    <CustomFieldsPanel
                        definitions={customFieldDefinitions}
                        values={data.custom_fields || {}}
                        onChange={(values) => setData('custom_fields', values)}
                        errors={errors}
                    />
                )}

                {activeTab === 'anexos' && (
                    <AttachmentManager
                        attachments={title.attachments ?? []}
                        storeRoute="financial.titles.attachments.store"
                        storeParams={{ financialTitle: title.id }}
                        reloadOnly={['modalProps']}
                        modalType="edit-title"
                    />
                )}
            </ModuleTabsShell>

            <FormActions formId={formId} processing={processing} onCancel={onCancel} submitLabel="Salvar" />
        </form>
    );
}
