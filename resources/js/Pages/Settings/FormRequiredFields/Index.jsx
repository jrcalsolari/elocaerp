import FormRequiredFieldAssistant from '@/Components/Ai/FormRequiredFieldAssistant';
import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import FormAlert from '@/Components/Form/FormAlert';
import ListPageHeader from '@/Components/ListPageHeader';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { ICONS } from '@/config/icons';
import { partnerRoles } from '@/config/partnerRoles';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

const scopeIcons = Object.fromEntries(
    partnerRoles.map((role) => [role.kind, role.icon]),
);

scopeIcons.generic = 'user-tag';

const entityTabs = [
    { id: 'partner', label: 'Parceiros', icon: 'users' },
    { id: 'product', label: 'Produtos', icon: 'box' },
    { id: 'asset', label: 'Bens seriados', icon: 'barcode' },
    { id: 'financial_title', label: 'Financeiro', icon: 'coins' },
    { id: 'commercial_document', label: 'Comercial', icon: 'file-signature' },
    { id: 'shipment', label: 'Envios', icon: 'truck' },
    { id: 'stock_return', label: 'Retornos', icon: 'rotate-left' },
    { id: 'inspection', label: 'Vistorias', icon: 'clipboard-check' },
    { id: 'ticket', label: 'Chamados', icon: 'headset' },
];

const commercialScopeIcons = {
    quotation: 'file-invoice',
    rental: 'file-signature',
    sale: 'cash-register',
    purchase_order: 'cart-shopping',
    purchase_quote: 'file-invoice-dollar',
    service_order: 'screwdriver-wrench',
    sale_return: 'rotate-left',
};

const singleScopeEntities = new Set(['product', 'asset', 'shipment', 'stock_return', 'inspection', 'ticket']);

const financialScopeIcons = {
    receivable: 'arrow-down',
    payable: 'arrow-up',
};

function openNewCustomField() {
    queueWorkspaceModal({
        routeName: 'settings.custom-fields.index',
        type: 'create',
    });
    router.visit(workspacePathname(route('settings.custom-fields.index')), {
        preserveState: true,
        preserveScroll: true,
    });
}

function FieldsTable({ columns, fields, emptyMessage }) {
    return (
        <DataTable
            columns={columns}
            paginator={{ data: fields }}
            emptyState={{
                icon: 'asterisk',
                title: 'Nenhum campo disponível',
                message: emptyMessage,
                actionLabel: 'Novo campo extra',
                onAction: openNewCustomField,
            }}
        />
    );
}

function EntityTabNav({ tabs, activeTab, onTabChange }) {
    return (
        <nav className="flex gap-1.5 overflow-x-auto" aria-label="Módulo" data-tour="tour-entity-tabs">
            {tabs.map((tab) => {
                const isActive = activeTab === tab.id;

                return (
                    <button
                        key={tab.id}
                        type="button"
                        onClick={() => onTabChange(tab.id)}
                        className={`flex shrink-0 items-center gap-2 rounded-full px-3.5 py-2 text-sm font-medium transition ${
                            isActive
                                ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-500/25 dark:bg-indigo-500'
                                : 'text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-gray-400 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200'
                        }`}
                    >
                        {tab.icon && (
                            <span
                                className={`flex h-6 w-6 items-center justify-center rounded-full text-[11px] ${
                                    isActive
                                        ? 'bg-white/20 text-white'
                                        : 'bg-indigo-50 text-indigo-500 dark:bg-gray-800 dark:text-indigo-300'
                                }`}
                            >
                                <i className={`fa-solid fa-${tab.icon}`} />
                            </span>
                        )}
                        {tab.label}
                    </button>
                );
            })}
        </nav>
    );
}

function lockBadge(field) {
    if (field.lock === 'always') {
        return (
            <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                Sistema
            </span>
        );
    }

    if (field.lock === 'conditional') {
        return (
            <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                Condicional
            </span>
        );
    }

    return (
        <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-200">
            Configurável
        </span>
    );
}

export default function Index({
    entityType = 'partner',
    scope = 'generic',
    partnerScopes = [],
    financialTitleScopes = [],
    commercialDocumentScopes = [],
    fields = [],
}) {
    const resolvedScope = singleScopeEntities.has(entityType)
        ? entityType === 'product'
            ? 'product'
            : entityType === 'asset'
              ? 'asset'
              : entityType
        : entityType === 'financial_title'
          ? (scope === 'product' || scope === 'generic' ? 'receivable' : scope)
          : entityType === 'commercial_document'
            ? (['product', 'asset', 'generic', 'receivable', 'payable'].includes(scope) ? 'quotation' : scope)
            : scope;

    const form = useForm({
        entity_type: entityType,
        scope: resolvedScope,
        fields: fields.filter((field) => field.required && field.configurable).map((field) => field.key),
    });

    useEffect(() => {
        form.setData({
            entity_type: entityType,
            scope: resolvedScope,
            fields: fields.filter((field) => field.required && field.configurable).map((field) => field.key),
        });
        form.clearErrors();
    }, [entityType, resolvedScope, fields]);

    const partnerScopeTabs = useMemo(
        () => partnerScopes.map((option) => ({
            id: option.value,
            label: option.label,
            icon: scopeIcons[option.value] ?? 'user',
        })),
        [partnerScopes],
    );

    const financialScopeTabs = useMemo(
        () => financialTitleScopes.map((option) => ({
            id: option.value,
            label: option.label,
            icon: financialScopeIcons[option.value] ?? 'coins',
        })),
        [financialTitleScopes],
    );

    const commercialScopeTabs = useMemo(
        () => commercialDocumentScopes.map((option) => ({
            id: option.value,
            label: option.label,
            icon: commercialScopeIcons[option.value] ?? 'file',
        })),
        [commercialDocumentScopes],
    );

    const navigate = (nextEntity, nextScope) => {
        const scopeForEntity = singleScopeEntities.has(nextEntity)
            ? (nextEntity === 'product'
                ? 'product'
                : nextEntity === 'asset'
                  ? 'asset'
                  : nextEntity)
            : nextEntity === 'financial_title'
              ? (nextScope === 'product' || nextScope === 'generic' ? 'receivable' : nextScope)
              : nextEntity === 'commercial_document'
                ? (['product', 'asset', 'generic', 'receivable', 'payable', 'clients', 'leads'].includes(nextScope) ? 'quotation' : nextScope)
                : nextScope;

        reloadListData({
            entity: nextEntity,
            scope: scopeForEntity,
        }, undefined, {
            preserveState: false,
            preserveScroll: true,
        });
    };

    const handleEntityChange = (nextEntity) => {
        if (singleScopeEntities.has(nextEntity)) {
            navigate(nextEntity, nextEntity === 'product' ? 'product' : nextEntity === 'asset' ? 'asset' : nextEntity);
            return;
        }

        if (nextEntity === 'financial_title') {
            navigate('financial_title', 'receivable');
            return;
        }

        if (nextEntity === 'commercial_document') {
            navigate('commercial_document', 'quotation');
            return;
        }

        navigate('partner', ['product', 'asset', 'receivable', 'payable', 'quotation', 'rental', 'sale'].includes(scope) ? 'generic' : scope);
    };

    const handlePartnerScopeChange = (nextScope) => {
        navigate('partner', nextScope);
    };

    const handleFinancialScopeChange = (nextScope) => {
        navigate('financial_title', nextScope);
    };

    const handleCommercialScopeChange = (nextScope) => {
        navigate('commercial_document', nextScope);
    };

    const toggleField = (field) => {
        if (!field.configurable) {
            return;
        }

        const current = form.data.fields ?? [];
        if (current.includes(field.key)) {
            form.setData('fields', current.filter((key) => key !== field.key));
            return;
        }

        form.setData('fields', [...current, field.key]);
    };

    const isFieldChecked = (field) => (
        field.lock !== 'none'
            ? field.required
            : (form.data.fields ?? []).includes(field.key)
    );

    const columns = useMemo(
        () => [
            { key: 'label', label: 'Campo' },
            { key: 'groupLabel', label: 'Aba' },
            {
                key: 'lock',
                label: 'Origem',
                render: (row) => lockBadge(row),
            },
            {
                key: 'lockHint',
                label: 'Regra',
                defaultVisible: false,
                render: (row) => row.lockHint ?? '—',
            },
            {
                key: 'required',
                label: 'Obrigatório',
                render: (row) => (
                    <ToggleSwitch
                        checked={isFieldChecked(row)}
                        onChange={() => toggleField(row)}
                        disabled={row.lock !== 'none'}
                        aria-label={`Obrigatório: ${row.label}`}
                    />
                ),
            },
        ],
        [form.data.fields, fields],
    );

    const submit = (event) => {
        event.preventDefault();
        form.put(route('settings.form-required-fields.update'), {
            preserveScroll: true,
        });
    };

    const scopeLabel = singleScopeEntities.has(entityType)
        ? entityTabs.find((tab) => tab.id === entityType)?.label ?? entityType
        : entityType === 'financial_title'
          ? financialTitleScopes.find((option) => option.value === resolvedScope)?.label ?? resolvedScope
          : entityType === 'commercial_document'
            ? commercialDocumentScopes.find((option) => option.value === resolvedScope)?.label ?? resolvedScope
            : partnerScopes.find((option) => option.value === resolvedScope)?.label ?? resolvedScope;

    return (
        <>
            <Head title="Campos obrigatórios" />
            <AppShell
                header={(
                    <ListPageHeader
                        showSearch={false}
                        leading={(
                            <EntityTabNav
                                tabs={entityTabs}
                                activeTab={entityType}
                                onTabChange={handleEntityChange}
                            />
                        )}
                        actions={(
                            <>
                                <SecondaryButton type="button" icon={ICONS.create} onClick={openNewCustomField}>
                                    Novo campo extra
                                </SecondaryButton>
                                <PrimaryButton type="submit" form="form-required-fields" disabled={form.processing}>
                                    Salvar
                                </PrimaryButton>
                            </>
                        )}
                    />
                )}
            >
                <form id="form-required-fields" onSubmit={submit} className="space-y-4">
                    <p className="text-sm text-gray-500 dark:text-gray-400">
                        Defina quais campos o tenant exige em cada cadastro. Campos de sistema permanecem sempre obrigatórios.
                    </p>

                    {form.errors.fields && (
                        <FormAlert>{form.errors.fields}</FormAlert>
                    )}

                    {entityType === 'partner' && (
                        <ModuleTabsShell
                            tabs={partnerScopeTabs}
                            activeTab={resolvedScope}
                            onTabChange={handlePartnerScopeChange}
                        >
                            <FieldsTable
                                columns={columns}
                                fields={fields}
                                emptyMessage={`Não há campos configuráveis para ${scopeLabel}. Cadastre um campo extra para este módulo.`}
                            />
                        </ModuleTabsShell>
                    )}

                    {entityType === 'product' && (
                        <FieldsTable
                            columns={columns}
                            fields={fields}
                            emptyMessage="Não há campos configuráveis para produto. Cadastre um campo extra para este módulo."
                        />
                    )}

                    {entityType === 'asset' && (
                        <FieldsTable
                            columns={columns}
                            fields={fields}
                            emptyMessage="Não há campos configuráveis para bem seriado. Cadastre um campo extra para este módulo."
                        />
                    )}

                    {entityType === 'financial_title' && (
                        <ModuleTabsShell
                            tabs={financialScopeTabs}
                            activeTab={resolvedScope}
                            onTabChange={handleFinancialScopeChange}
                        >
                            <FieldsTable
                                columns={columns}
                                fields={fields}
                                emptyMessage={`Não há campos configuráveis para ${scopeLabel}. Cadastre um campo extra para este módulo.`}
                            />
                        </ModuleTabsShell>
                    )}

                    {entityType === 'commercial_document' && (
                        <ModuleTabsShell
                            tabs={commercialScopeTabs}
                            activeTab={resolvedScope}
                            onTabChange={handleCommercialScopeChange}
                        >
                            <FieldsTable
                                columns={columns}
                                fields={fields}
                                emptyMessage={`Não há campos configuráveis para ${scopeLabel}. Cadastre um campo extra para este módulo.`}
                            />
                        </ModuleTabsShell>
                    )}

                    {['shipment', 'stock_return', 'inspection', 'ticket'].includes(entityType) && (
                        <FieldsTable
                            columns={columns}
                            fields={fields}
                            emptyMessage={`Não há campos configuráveis para ${scopeLabel}. Cadastre um campo extra para este módulo.`}
                        />
                    )}
                </form>
            </AppShell>

            <FormRequiredFieldAssistant entityType={entityType} scope={resolvedScope} />
        </>
    );
}
