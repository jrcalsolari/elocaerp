import CustomFieldsPanel from '@/Components/CustomFieldsPanel';
import { toCalendarDateInput } from '@/utils/datetime';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import FormSection from '@/Components/FormSection';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormAlert from '@/Components/Form/FormAlert';
import TextInput from '@/Components/TextInput';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { isRequired } from '@/utils/formRequired';
import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useId, useMemo } from 'react';

/**
 * Direções que o perfil pode criar (contas a receber × contas a pagar).
 */
function useAllowedTitleTypes() {
    const permissions = usePage().props.auth?.permissions ?? [];

    return {
        receivable: permissions.includes('financial.receivables.create'),
        payable: permissions.includes('financial.payables.create'),
    };
}

function TitleTypeOptions({ allowed, current }) {
    return (
        <>
            {(allowed.receivable || current === 'receivable') && <option value="receivable">Conta a receber</option>}
            {(allowed.payable || current === 'payable') && <option value="payable">Conta a pagar</option>}
        </>
    );
}

function createFormData(defaults = {}) {
    return {
        type: defaults.type ?? 'receivable',
        partner_id: defaults.partner_id ?? '',
        commercial_document_id: defaults.commercial_document_id ?? '',
        cost_center_id: defaults.cost_center_id ?? '',
        chart_of_account_id: defaults.chart_of_account_id ?? '',
        payment_method_id: defaults.payment_method_id ?? '',
        description: defaults.description ?? '',
        amount: defaults.amount ?? '',
        gross_amount: defaults.gross_amount ?? '',
        withholding_amount: defaults.withholding_amount ?? '',
        interest_amount: defaults.interest_amount ?? '',
        discount_amount: defaults.discount_amount ?? '',
        due_date: defaults.due_date ?? toCalendarDateInput(),
        issue_date: defaults.issue_date ?? toCalendarDateInput(),
        competence_date: defaults.competence_date?.slice?.(0, 10) ?? defaults.competence_date ?? '',
        notes: defaults.notes ?? '',
        settle_now: false,
        financial_account_id: defaults.financial_account_id ?? '',
        settled_at: defaults.settled_at ?? toCalendarDateInput(),
        custom_fields: defaults.custom_fields ?? {},
    };
}

export function FinancialTitleCreateForm({
    partners,
    documents,
    costCenters,
    paymentMethods = [],
    chartOfAccounts = [],
    financialAccounts = [],
    defaults = {},
    duplicateSourceId = null,
    duplicatePartnerOptional = false,
    requiredFields = [],
    requiredFieldsByType = null,
    customFieldDefinitions = [],
    customFieldDefinitionsByType = null,
    relationKey = null,
    onCancel,
    cancelHref,
    onSuccess,
}) {
    const formId = useId();
    const allowedTitleTypes = useAllowedTitleTypes();
    const form = useForm(createFormData(defaults));
    const { data, setData, processing, errors } = form;
    const showEssentialCreate = useEssentialCreateMode(null);
    const fixedType = defaults.type ?? null;

    const activeRequiredFields = useMemo(
        () => requiredFieldsByType?.[data.type] ?? requiredFields,
        [data.type, requiredFields, requiredFieldsByType],
    );

    const activeCustomFieldDefinitions = useMemo(
        () => customFieldDefinitionsByType?.[data.type] ?? customFieldDefinitions,
        [data.type, customFieldDefinitions, customFieldDefinitionsByType],
    );

    const req = (field) => {
        if (field === 'partner_id' && duplicatePartnerOptional) {
            return false;
        }

        return isRequired(field, activeRequiredFields);
    };

    useEffect(() => {
        form.setData(createFormData(defaults));
        form.clearErrors();
    }, [JSON.stringify(defaults)]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);
        form.transform((payload) => ({
            ...payload,
            duplicate_source_id: duplicateSourceId || undefined,
        }));
        form.post(route('financial.titles.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const advancedFields = (
        <>
            <FormGrid>
                {!fixedType && (
                <FormField label="Tipo" htmlFor="type" required={req('type')} span={3} error={errors.type}>
                    <Select id="type" value={data.type} onChange={(e) => setData('type', e.target.value)} required={req('type')} hasError={Boolean(errors.type)}>
                        <TitleTypeOptions allowed={allowedTitleTypes} current={data.type} />
                    </Select>
                </FormField>
                )}
                <FormField label="Documento comercial" htmlFor="commercial_document_id" required={req('commercial_document_id')} span={fixedType ? 12 : 9} error={errors.commercial_document_id}>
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
                <FormField label="Desconto" htmlFor="discount_amount" required={req('discount_amount')} span={3} error={errors.discount_amount}>
                    <CurrencyInput
                        id="discount_amount"
                        className="block w-full"
                        value={data.discount_amount}
                        onChange={(e) => setData('discount_amount', e.target.value)}
                        required={req('discount_amount')}
                        hasError={Boolean(errors.discount_amount)}
                    />
                </FormField>
            </FormGrid>
            <FormGrid>
                <FormField label="Emissão" htmlFor="issue_date" required={req('issue_date')} span={4} error={errors.issue_date}>
                    <TextInput id="issue_date" type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} required={req('issue_date')} hasError={Boolean(errors.issue_date)} />
                </FormField>
                <FormField label="Competência" htmlFor="competence_date" required={req('competence_date')} span={4} error={errors.competence_date}>
                    <TextInput id="competence_date" type="date" className="block w-full" value={data.competence_date} onChange={(e) => setData('competence_date', e.target.value)} required={req('competence_date')} hasError={Boolean(errors.competence_date)} />
                </FormField>
            </FormGrid>
            <FormField label="Observações" htmlFor="notes" required={req('notes')} error={errors.notes}>
                <textarea
                    id="notes"
                    rows={4}
                    className="block w-full rounded-md border-gray-300 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                    required={req('notes')}
                />
            </FormField>
            {data.type === 'payable' ? (
                <FormGrid>
                    <FormField label="Despesa paga agora" htmlFor="settle_now" span={12}>
                        <label className="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input
                                id="settle_now"
                                type="checkbox"
                                checked={Boolean(data.settle_now)}
                                onChange={(e) => setData('settle_now', e.target.checked)}
                            />
                            Registrar pagamento imediato junto com o título
                        </label>
                    </FormField>
                    {data.settle_now ? (
                        <>
                            <FormField label="Conta financeira" htmlFor="financial_account_id" span={6} error={errors.financial_account_id}>
                                <EntityRelationField
                                    relationKey="financialAccount"
                                    id="financial_account_id"
                                    value={data.financial_account_id ?? ''}
                                    onChange={(val) => setData('financial_account_id', val || null)}
                                    options={financialAccounts}
                                    allowEmpty
                                />
                            </FormField>
                            <FormField label="Pago em" htmlFor="settled_at" span={6} error={errors.settled_at}>
                                <TextInput
                                    id="settled_at"
                                    type="date"
                                    className="block w-full"
                                    value={data.settled_at}
                                    onChange={(e) => setData('settled_at', e.target.value)}
                                    hasError={Boolean(errors.settled_at)}
                                />
                            </FormField>
                        </>
                    ) : null}
                </FormGrid>
            ) : null}
            {activeCustomFieldDefinitions.length > 0 && (
                <div className="space-y-3 rounded-lg border border-violet-200 bg-violet-50/40 p-4 dark:border-violet-900/40 dark:bg-violet-950/20">
                    <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-100">Campos extras</h3>
                    <CustomFieldsPanel
                        definitions={activeCustomFieldDefinitions}
                        values={data.custom_fields || {}}
                        onChange={(values) => setData('custom_fields', values)}
                        errors={errors}
                    />
                </div>
            )}
        </>
    );

    return (
        <form id={formId} onSubmit={submit} className="space-y-4">
            {duplicatePartnerOptional ? (
                <FormAlert tone="info">
                    O título original não tinha parceiro vinculado. Informe um parceiro apenas se necessário.
                </FormAlert>
            ) : null}
            {showEssentialCreate ? (
                <>
                    <FormSection title="Título" icon="money-bill" description="Parceiro, descrição, valor e vencimento." collapsible={false}>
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
                            <FormField label="Descrição" htmlFor="description" required={req('description')} span={6} error={errors.description}>
                                <TextInput id="description" className="block w-full" value={data.description} onChange={(e) => setData('description', e.target.value)} required={req('description')} hasError={Boolean(errors.description)} />
                            </FormField>
                            <FormField label="Valor" htmlFor="amount" required={req('amount')} span={4} error={errors.amount}>
                                <CurrencyInput
                                    id="amount"
                                    className="block w-full"
                                    value={data.amount}
                                    onChange={(e) => setData('amount', e.target.value)}
                                    required={req('amount')}
                                    hasError={Boolean(errors.amount)}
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
                    </FormSection>
                    <FormAdvancedSection description="Tipo, plano de contas, impostos e demais campos.">
                        {advancedFields}
                    </FormAdvancedSection>
                </>
            ) : (
                <>
                    <FormGrid>
                        <FormField label="Tipo" htmlFor="type" required={req('type')} span={3} error={errors.type}>
                            <Select id="type" value={data.type} onChange={(e) => setData('type', e.target.value)} required={req('type')} hasError={Boolean(errors.type)}>
                                <TitleTypeOptions allowed={allowedTitleTypes} current={data.type} />
                            </Select>
                        </FormField>
                        <FormField label="Descrição" htmlFor="description" required={req('description')} span={9} error={errors.description}>
                            <TextInput id="description" className="block w-full" value={data.description} onChange={(e) => setData('description', e.target.value)} required={req('description')} hasError={Boolean(errors.description)} />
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
                    {advancedFields}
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
                </>
            )}
            <FormActions formId={formId} processing={processing} onCancel={onCancel} cancelHref={cancelHref} />
        </form>
    );
}
