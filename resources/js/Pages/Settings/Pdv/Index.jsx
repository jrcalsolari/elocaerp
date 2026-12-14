import PdvSettingsAssistant from '@/Components/Ai/PdvSettingsAssistant';
import AppShell from '@/Layouts/AppShell';
import ListPageHeader from '@/Components/ListPageHeader';
import FormSection from '@/Components/FormSection';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';

const tabs = [
    { id: 'financeiro', label: 'Financeiro', icon: 'coins' },
    { id: 'balcao', label: 'Balcão', icon: 'store' },
    { id: 'impressao', label: 'Impressão', icon: 'print' },
];

const cashMovementChartFields = [
    { key: 'opening_chart_of_account_id', label: 'Abertura de caixa', hint: 'Fundo de troco ao abrir turno.' },
    { key: 'supply_chart_of_account_id', label: 'Reforço de caixa', hint: 'Entrada de numerário durante o turno.' },
    { key: 'withdrawal_chart_of_account_id', label: 'Sangria / retirada', hint: 'Retirada de numerário durante o turno.' },
    { key: 'surplus_chart_of_account_id', label: 'Sobra de caixa', hint: 'Diferença positiva na conferência ao fechar.' },
    { key: 'shortage_chart_of_account_id', label: 'Falta de caixa', hint: 'Quebra de caixa na conferência ao fechar.' },
    { key: 'closing_chart_of_account_id', label: 'Fechamento de caixa', hint: 'Encerramento e transferência do saldo.' },
];

export default function Index({
    settings,
    partners = [],
    chartOfAccounts = [],
    costCenters = [],
    salesChannels = [],
    scales = [],
    nfceBranches = [],
}) {
    const [activeTab, setActiveTab] = useState('financeiro');

    const form = useForm({
        default_consumer_partner_id: settings.default_consumer_partner_id ?? '',
        sale_chart_of_account_id: settings.sale_chart_of_account_id ?? '',
        sale_return_chart_of_account_id: settings.sale_return_chart_of_account_id ?? '',
        opening_chart_of_account_id: settings.opening_chart_of_account_id ?? '',
        supply_chart_of_account_id: settings.supply_chart_of_account_id ?? '',
        withdrawal_chart_of_account_id: settings.withdrawal_chart_of_account_id ?? '',
        surplus_chart_of_account_id: settings.surplus_chart_of_account_id ?? '',
        shortage_chart_of_account_id: settings.shortage_chart_of_account_id ?? '',
        closing_chart_of_account_id: settings.closing_chart_of_account_id ?? '',
        cost_center_id: settings.cost_center_id ?? '',
        default_sales_channel_id: settings.default_sales_channel_id ?? '',
        default_scale_id: settings.default_scale_id ?? '',
        auto_post_opening_to_financial: Boolean(settings.auto_post_opening_to_financial),
        require_salesperson: Boolean(settings.require_salesperson),
        require_partner: Boolean(settings.require_partner),
        receipt_footer_text: settings.receipt_footer_text ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.put(route('settings.pdv-settings.update'), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Configurações PDV" />
            <AppShell
                header={
                    <ListPageHeader
                        showSearch={false}
                        leading={(
                            <div>
                                <h1 className="text-base font-semibold text-gray-900 dark:text-gray-100">Configurações PDV</h1>
                                <p className="text-xs text-gray-500 dark:text-gray-400">
                                    Financeiro, regras do balcão e texto do recibo.
                                </p>
                            </div>
                        )}
                    />
                }
            >
                <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab}>
                    <form onSubmit={submit}>
                        {activeTab === 'financeiro' && (
                            <FormSection
                                title="Lançamentos automáticos"
                                description="Planos de contas usados nas movimentações geradas pelo PDV."
                            >
                                <FormGrid>
                                    <FormField
                                        label="Plano de contas — vendas PDV"
                                        span={6}
                                        error={getFieldError(form.errors, 'sale_chart_of_account_id')}
                                    >
                                        <EntityRelationField
                                            relationKey="chartOfAccount"
                                            value={form.data.sale_chart_of_account_id ?? ''}
                                            onChange={(val) => form.setData('sale_chart_of_account_id', val ?? '')}
                                            options={chartOfAccounts}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(form.errors, 'sale_chart_of_account_id'))}
                                        />
                                    </FormField>
                                    <FormField
                                        label="Plano de contas — devoluções PDV"
                                        span={6}
                                        error={getFieldError(form.errors, 'sale_return_chart_of_account_id')}
                                    >
                                        <EntityRelationField
                                            relationKey="chartOfAccount"
                                            value={form.data.sale_return_chart_of_account_id ?? ''}
                                            onChange={(val) => form.setData('sale_return_chart_of_account_id', val ?? '')}
                                            options={chartOfAccounts}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(form.errors, 'sale_return_chart_of_account_id'))}
                                        />
                                    </FormField>
                                    {cashMovementChartFields.map((field) => (
                                        <FormField
                                            key={field.key}
                                            label={`Plano de contas — ${field.label}`}
                                            span={6}
                                            hint={field.hint}
                                            error={getFieldError(form.errors, field.key)}
                                        >
                                            <EntityRelationField
                                                relationKey="chartOfAccount"
                                                value={form.data[field.key] ?? ''}
                                                onChange={(val) => form.setData(field.key, val ?? '')}
                                                options={chartOfAccounts}
                                                allowEmpty
                                                hasError={Boolean(getFieldError(form.errors, field.key))}
                                            />
                                        </FormField>
                                    ))}
                                    <FormField
                                        label="Centro de custo padrão"
                                        span={6}
                                        error={getFieldError(form.errors, 'cost_center_id')}
                                    >
                                        <EntityRelationField
                                            relationKey="costCenter"
                                            value={form.data.cost_center_id ?? ''}
                                            onChange={(val) => form.setData('cost_center_id', val ?? '')}
                                            options={costCenters}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(form.errors, 'cost_center_id'))}
                                        />
                                    </FormField>
                                </FormGrid>

                                <div className="mt-4 border-t border-gray-100 pt-4 dark:border-gray-800">
                                    <ToggleSwitch
                                        label="Lançar abertura de caixa no financeiro por padrão"
                                        description='Marca a opção "Lançar no financeiro" ao abrir turno.'
                                        checked={form.data.auto_post_opening_to_financial}
                                        onChange={(checked) => form.setData('auto_post_opening_to_financial', checked)}
                                    />
                                </div>
                            </FormSection>
                        )}

                        {activeTab === 'balcao' && (
                            <FormSection
                                title="Terminal e operação"
                                description="Cliente padrão, canal de venda, balança e regras do balcão."
                            >
                                <FormGrid>
                                    <FormField
                                        label="Cliente padrão (AO CONSUMIDOR)"
                                        span={6}
                                        error={getFieldError(form.errors, 'default_consumer_partner_id')}
                                    >
                                        <EntityRelationField
                                            relationKey="partner"
                                            value={form.data.default_consumer_partner_id ?? ''}
                                            onChange={(val) => form.setData('default_consumer_partner_id', val ?? '')}
                                            options={partners}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(form.errors, 'default_consumer_partner_id'))}
                                        />
                                    </FormField>
                                    <FormField
                                        label="Canal de venda padrão"
                                        span={6}
                                        error={getFieldError(form.errors, 'default_sales_channel_id')}
                                    >
                                        <EntityRelationField
                                            relationKey="salesChannel"
                                            value={form.data.default_sales_channel_id ?? ''}
                                            onChange={(val) => form.setData('default_sales_channel_id', val ?? '')}
                                            options={salesChannels}
                                            allowEmpty
                                            hasError={Boolean(getFieldError(form.errors, 'default_sales_channel_id'))}
                                        />
                                    </FormField>
                                    <FormField
                                        label="Balança padrão do PDV"
                                        span={6}
                                        error={getFieldError(form.errors, 'default_scale_id')}
                                    >
                                        <Select
                                            className="block w-full"
                                            value={form.data.default_scale_id ?? ''}
                                            onChange={(e) => form.setData('default_scale_id', e.target.value)}
                                            hasError={Boolean(getFieldError(form.errors, 'default_scale_id'))}
                                        >
                                            <option value="">Não utilizar balança</option>
                                            {scales.map((scale) => (
                                                <option key={scale.id} value={scale.id}>
                                                    {scale.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </FormField>
                                    <FormField label="Emitir NFC-e no PDV" span={6}>
                                        <div className="rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-300">
                                            <p>
                                                Configurado por filial, no cadastro da filial (área fiscal). Todos os
                                                caixas da filial seguem a filial e usam a mesma numeração de NFC-e.
                                            </p>
                                            {nfceBranches.length > 0 && (
                                                <ul className="mt-2 space-y-0.5 text-xs">
                                                    {nfceBranches.map((branch) => (
                                                        <li key={branch.id}>
                                                            {branch.name}:{' '}
                                                            <span
                                                                className={
                                                                    branch.nfce_emission_enabled
                                                                        ? 'font-medium text-emerald-700 dark:text-emerald-400'
                                                                        : 'text-gray-500'
                                                                }
                                                            >
                                                                {branch.nfce_emission_enabled ? 'emite NFC-e' : 'sem NFC-e'}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </div>
                                    </FormField>
                                </FormGrid>

                                <div className="mt-4 space-y-4 border-t border-gray-100 pt-4 dark:border-gray-800">
                                    <ToggleSwitch
                                        label="Sempre indicar vendedor ao iniciar venda"
                                        checked={form.data.require_salesperson}
                                        onChange={(checked) => form.setData('require_salesperson', checked)}
                                    />
                                    <ToggleSwitch
                                        label="Sempre indicar cliente"
                                        description="Desmarca consumidor final automático."
                                        checked={form.data.require_partner}
                                        onChange={(checked) => form.setData('require_partner', checked)}
                                    />
                                </div>
                            </FormSection>
                        )}

                        {activeTab === 'impressao' && (
                            <FormSection
                                title="Cupom e impressão"
                                description="Texto exibido no rodapé do recibo PDV (layout editável em Layouts de impressão)."
                            >
                                <FormField
                                    label="Texto no final da impressão"
                                    span={12}
                                    error={getFieldError(form.errors, 'receipt_footer_text')}
                                >
                                    <TextInput
                                        className="block w-full"
                                        value={form.data.receipt_footer_text}
                                        onChange={(e) => form.setData('receipt_footer_text', e.target.value)}
                                        placeholder="Obrigado pela preferência!"
                                        hasError={Boolean(getFieldError(form.errors, 'receipt_footer_text'))}
                                    />
                                </FormField>
                            </FormSection>
                        )}

                        <div className="mt-4">
                            <PrimaryButton type="submit" disabled={form.processing}>
                                Salvar configurações
                            </PrimaryButton>
                        </div>
                    </form>
                </ModuleTabsShell>
            </AppShell>

            <PdvSettingsAssistant />
        </>
    );
}
