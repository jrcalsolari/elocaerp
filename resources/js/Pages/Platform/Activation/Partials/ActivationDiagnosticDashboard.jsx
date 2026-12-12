import ModuleTabsShell from '@/Components/ModuleTabsShell';
import ActivationDiagnosticTabIntelligence from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabIntelligence';
import ActivationDiagnosticTabLogistics from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabLogistics';
import ActivationDiagnosticTabNfs from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabNfs';
import ActivationDiagnosticTabPartners from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabPartners';
import ActivationDiagnosticTabPassivo from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabPassivo';
import ActivationDiagnosticTabPayments from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabPayments';
import ActivationDiagnosticTabProducts from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabProducts';
import ActivationDiagnosticTabServices from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabServices';
import ActivationDiagnosticTabTaxation from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabTaxation';
import ActivationDiagnosticTabTransport from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticTabTransport';
import { formatMoney } from '@/utils/money';
import { useMemo, useState } from 'react';

const TAB_STORAGE_KEY = 'activation_diagnostic_tab';

function KpiCard({ label, value, sub }) {
    return (
        <div className="rounded-xl border border-slate-200/80 bg-white px-3 py-2.5 dark:border-slate-800 dark:bg-slate-900/60">
            <p className="text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{label}</p>
            <p className="mt-1 text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{value}</p>
            {sub && <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{sub}</p>}
        </div>
    );
}

export default function ActivationDiagnosticDashboard({
    diagnosticDashboard,
    diagnosticSlice,
    diagnosticFilters,
    fiscalAnalysisReport,
    onSliceChange,
}) {
    const emission = diagnosticDashboard?.emission_dashboard;
    const items = diagnosticDashboard?.item_analytics;
    const logistics = diagnosticDashboard?.logistics_analytics;
    const strategic = diagnosticDashboard?.strategic_insights;
    const company = diagnosticDashboard?.company_profile;
    const passivo = diagnosticDashboard?.passivo_dashboard;
    const catalog = diagnosticDashboard?.metric_catalog ?? {};
    const narrative = diagnosticDashboard?.company_context_narrative;

    const showTransport =
        catalog.transport_cte === true ||
        (items?.transport?.cte_notes ?? 0) > 0 ||
        (logistics?.cte?.notes ?? 0) > 0;

    const tabs = useMemo(() => {
        const base = [
            { id: 'nfs', label: 'Notas fiscais' },
            { id: 'products', label: 'Produtos' },
            { id: 'services', label: 'Serviços' },
            { id: 'payments', label: 'Pagamentos' },
            { id: 'logistics', label: 'Logística' },
            { id: 'taxation', label: 'Tributação' },
            { id: 'partners', label: 'Parceiros' },
            { id: 'passivo', label: 'Riscos' },
            { id: 'intelligence', label: 'Visão executiva' },
        ];
        if (showTransport) {
            base.splice(7, 0, { id: 'transport', label: 'Transporte' });
        }

        return base;
    }, [showTransport]);

    const [activeTab, setActiveTab] = useState(() => {
        if (typeof window === 'undefined') {
            return 'nfs';
        }

        return sessionStorage.getItem(TAB_STORAGE_KEY) ?? 'nfs';
    });

    const onTabChange = (tab) => {
        setActiveTab(tab);
        if (typeof window !== 'undefined') {
            sessionStorage.setItem(TAB_STORAGE_KEY, tab);
        }
    };

    const sliceColumns = useMemo(() => {
        const slice = diagnosticFilters?.slice ?? 'tax_matrix';
        if (slice === 'nfs') {
            return [
                { key: 'title', label: 'Nota', render: (row) => row.display?.title ?? row.original_name },
                { key: 'freight', label: 'Frete', render: (row) => formatMoney(row.composition?.freight ?? '0') },
                { key: 'total', label: 'Total', render: (row) => formatMoney(row.composition?.total ?? '0') },
            ];
        }
        if (slice === 'products') {
            return [
                { key: 'label', label: 'Produto' },
                { key: 'total', label: 'Valor', render: (row) => formatMoney(row.total) },
            ];
        }
        if (slice === 'ncm') {
            return [
                { key: 'key', label: 'NCM' },
                { key: 'count', label: 'Ocorrências' },
                { key: 'total', label: 'Valor', render: (row) => formatMoney(row.total) },
            ];
        }

        return [
            {
                key: 'product_label',
                label: 'Produto (XML)',
                render: (row) => row.product_label || row.product_key || '—',
            },
            { key: 'ncm', label: 'NCM' },
            { key: 'cfop', label: 'CFOP' },
            {
                key: 'direction',
                label: 'Direção',
                render: (row) => {
                    const dir = row.direction;
                    if (dir === 'entrada') {
                        return 'Entrada';
                    }
                    if (dir === 'saida') {
                        return 'Saída';
                    }

                    return dir ?? '—';
                },
            },
        ];
    }, [diagnosticFilters?.slice]);

    if (!emission && !items) {
        return null;
    }

    const wfCategories = logistics?.charts?.waterfall?.categories ?? [];
    const wfData = logistics?.charts?.waterfall?.data ?? [];
    const findingsCount = passivo?.findings_total ?? fiscalAnalysisReport?.findings?.length ?? 0;
    const period =
        emission?.period?.min && emission?.period?.max
            ? `${emission.period.min} a ${emission.period.max}`
            : null;

    return (
        <div className="space-y-4">
            <div>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    Leitura do lote <strong>como os XML foram emitidos</strong>. Use as abas para gráficos; listas longas abrem
                    com paginação na aba Notas fiscais e Tributação.
                </p>
                {period && <p className="mt-1 text-xs text-slate-500">Período das notas: {period}</p>}
            </div>

            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <KpiCard label="Notas no lote" value={emission?.note_count ?? diagnosticDashboard?.note_count ?? 0} />
                <KpiCard label="Valor total" value={formatMoney(emission?.total_value ?? '0')} />
                <KpiCard label="Achados fiscais" value={findingsCount} />
                <KpiCard
                    label="ICMS (passivo sombra)"
                    value={formatMoney(passivo?.passivo_sombra ?? diagnosticDashboard?.icms?.prejuizo_estimado ?? '0')}
                    sub={logistics?.freight_avg ? `Frete médio ${formatMoney(logistics.freight_avg)}` : undefined}
                />
            </div>

            <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={onTabChange} contentClassName="pt-3">
                {activeTab === 'nfs' && (
                    <ActivationDiagnosticTabNfs
                        emission={emission}
                        wfCategories={wfCategories}
                        wfData={wfData}
                        diagnosticSlice={diagnosticSlice}
                        diagnosticFilters={diagnosticFilters}
                        sliceColumns={sliceColumns}
                        onSliceChange={onSliceChange}
                    />
                )}
                {activeTab === 'products' && <ActivationDiagnosticTabProducts items={items} />}
                {activeTab === 'services' && <ActivationDiagnosticTabServices items={items} />}
                {activeTab === 'payments' && <ActivationDiagnosticTabPayments items={items} />}
                {activeTab === 'logistics' && (
                    <ActivationDiagnosticTabLogistics logistics={logistics} wfCategories={wfCategories} wfData={wfData} />
                )}
                {activeTab === 'taxation' && (
                    <ActivationDiagnosticTabTaxation
                        diagnosticSlice={diagnosticSlice}
                        diagnosticFilters={diagnosticFilters}
                        sliceColumns={sliceColumns}
                        onSliceChange={onSliceChange}
                    />
                )}
                {activeTab === 'partners' && <ActivationDiagnosticTabPartners items={items} />}
                {activeTab === 'transport' && <ActivationDiagnosticTabTransport logistics={logistics} items={items} />}
                {activeTab === 'passivo' && (
                    <ActivationDiagnosticTabPassivo passivo={passivo} diagnosticDashboard={diagnosticDashboard} />
                )}
                {activeTab === 'intelligence' && (
                    <ActivationDiagnosticTabIntelligence strategic={strategic} company={company} narrative={narrative} />
                )}
            </ModuleTabsShell>
        </div>
    );
}