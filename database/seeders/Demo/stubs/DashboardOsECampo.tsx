import { useCallback, useEffect, useMemo, useState } from 'react';
import { loadAllPages } from '@/utils/apiV1Client';
import { Chart } from '@/Components/Chart';
import { Metric } from '@/Components/Metric';
import InputLabel from '@/Components/InputLabel';
import { groupByPeriod, topNWithOthers } from '@/utils/construtorDataQuality';

const VISIT_STATUS_LABELS = {
    pending: 'Pendente',
    scheduled: 'Agendada',
    in_progress: 'Em andamento',
    completed: 'Concluída',
    cancelled: 'Cancelada',
};

const MONTH_OPTIONS = [
    { value: '', label: 'Todos os meses' },
    { value: '01', label: 'Janeiro' },
    { value: '02', label: 'Fevereiro' },
    { value: '03', label: 'Março' },
    { value: '04', label: 'Abril' },
    { value: '05', label: 'Maio' },
    { value: '06', label: 'Junho' },
    { value: '07', label: 'Julho' },
    { value: '08', label: 'Agosto' },
    { value: '09', label: 'Setembro' },
    { value: '10', label: 'Outubro' },
    { value: '11', label: 'Novembro' },
    { value: '12', label: 'Dezembro' },
];

function visitStatusLabel(status) {
    return VISIT_STATUS_LABELS[status] ?? status ?? '—';
}

function rowDate(row) {
    return row.scheduled_at ?? row.started_at ?? row.completed_at ?? row.created_at ?? null;
}

function matchesFilters(row, { year, month, status }) {
    const raw = rowDate(row);
    if (!raw && row.service_order?.issue_date) {
        const fallback = String(row.service_order.issue_date).slice(0, 10);
        if (year && !fallback.startsWith(String(year))) {
            return false;
        }
        if (month && fallback.slice(5, 7) !== month) {
            return false;
        }
    } else if (raw) {
        const iso = String(raw).slice(0, 10);
        if (year && !iso.startsWith(String(year))) {
            return false;
        }
        if (month && iso.slice(5, 7) !== month) {
            return false;
        }
    }

    if (status && (row.status?.value ?? row.status) !== status) {
        return false;
    }

    return true;
}

function orderMatchesFilters(row, { year, month, status }) {
    const iso = String(row.issue_date ?? row.created_at ?? '').slice(0, 10);
    if (year && iso && !iso.startsWith(String(year))) {
        return false;
    }
    if (month && iso && iso.slice(5, 7) !== month) {
        return false;
    }
    if (status && (row.status?.value ?? row.status) !== status) {
        return false;
    }

    return true;
}

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [orders, setOrders] = useState([]);
    const [visits, setVisits] = useState([]);
    const [yearFilter, setYearFilter] = useState(String(new Date().getFullYear()));
    const [monthFilter, setMonthFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState('');

    const loadData = useCallback(async () => {
        setLoading(true);
        try {
            const [ordersRes, visitsRes] = await Promise.all([
                loadAllPages({ path: '/api/v1/commercial-documents', query: { type: 'service_order' } }),
                loadAllPages({ path: '/api/v1/field/visits' }),
            ]);
            setOrders(ordersRes.data ?? []);
            setVisits(visitsRes.data ?? []);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { loadData(); }, [loadData]);

    const filters = useMemo(() => ({
        year: yearFilter,
        month: monthFilter,
        status: statusFilter,
    }), [yearFilter, monthFilter, statusFilter]);

    const filteredOrders = useMemo(
        () => orders.filter((row) => orderMatchesFilters(row, filters)),
        [orders, filters],
    );

    const filteredVisits = useMemo(
        () => visits.filter((row) => matchesFilters(row, filters)),
        [visits, filters],
    );

    const orderIdsWithVisit = useMemo(() => {
        const set = new Set();
        filteredVisits.forEach((visit) => {
            const id = visit.service_order?.id ?? visit.service_order_id;
            if (id) {
                set.add(id);
            }
        });
        return set;
    }, [filteredVisits]);

    const ordersWithVisits = filteredOrders.filter((order) => orderIdsWithVisit.has(order.id)).length;
    const ordersWithoutVisits = Math.max(0, filteredOrders.length - ordersWithVisits);

    const completedVisits = filteredVisits.filter((v) => (v.status?.value ?? v.status) === 'completed').length;
    const pendingVisits = filteredVisits.filter((v) => {
        const s = v.status?.value ?? v.status;
        return s === 'pending' || s === 'scheduled';
    }).length;

    const orderStatusSeries = useMemo(() => {
        const counts = {};
        filteredOrders.forEach((row) => {
            const label = row.status_label ?? row.status ?? '—';
            counts[label] = (counts[label] ?? 0) + 1;
        });
        return topNWithOthers(Object.entries(counts).map(([label, value]) => ({ label, value })));
    }, [filteredOrders]);

    const visitStatusSeries = useMemo(() => {
        const counts = {};
        filteredVisits.forEach((row) => {
            const label = visitStatusLabel(row.status?.value ?? row.status);
            counts[label] = (counts[label] ?? 0) + 1;
        });
        return topNWithOthers(Object.entries(counts).map(([label, value]) => ({ label, value })));
    }, [filteredVisits]);

    const technicianSeries = useMemo(() => {
        const counts = {};
        filteredVisits.forEach((row) => {
            const label = row.technician_name ?? 'Sem técnico';
            counts[label] = (counts[label] ?? 0) + 1;
        });
        return topNWithOthers(Object.entries(counts).map(([label, value]) => ({ label, value })), 5);
    }, [filteredVisits]);

    const monthlyVisits = useMemo(
        () => groupByPeriod(filteredVisits, (row) => rowDate(row), () => 1, 'month'),
        [filteredVisits],
    );

    const yearOptions = useMemo(() => {
        const years = new Set([new Date().getFullYear()]);
        [...orders, ...visits].forEach((row) => {
            const raw = row.issue_date ?? rowDate(row) ?? row.created_at;
            if (!raw) {
                return;
            }
            years.add(Number(String(raw).slice(0, 4)));
        });
        return Array.from(years).sort((a, b) => b - a);
    }, [orders, visits]);

    return (
        <div className="space-y-8">
            <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">O.S. e visitas de campo</h1>

            <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                <div>
                    <InputLabel value="Ano" />
                    <select
                        id="filter-year"
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900"
                        value={yearFilter}
                        onChange={(e) => setYearFilter(e.target.value)}
                    >
                        {(yearOptions ?? []).map((year) => (
                            <option key={year} value={String(year)}>{year}</option>
                        ))}
                    </select>
                </div>
                <div>
                    <InputLabel value="Mês" />
                    <select
                        id="filter-month"
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900"
                        value={monthFilter}
                        onChange={(e) => setMonthFilter(e.target.value)}
                    >
                        {(MONTH_OPTIONS ?? []).map((opt) => (
                            <option key={opt.value || 'all'} value={opt.value}>{opt.label}</option>
                        ))}
                    </select>
                </div>
                <div>
                    <InputLabel value="Status visita" />
                    <select
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900"
                        value={statusFilter}
                        onChange={(e) => setStatusFilter(e.target.value)}
                    >
                        <option value="">Todos</option>
                        {Object.entries(VISIT_STATUS_LABELS).map(([value, label]) => (
                            <option key={value} value={value}>{label}</option>
                        ))}
                    </select>
                </div>
            </section>

            <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <Metric label="Total de O.S." value={filteredOrders.length} loading={loading} />
                <Metric label="O.S. com visita" value={ordersWithVisits} loading={loading} />
                <Metric label="O.S. sem visita" value={ordersWithoutVisits} loading={loading} />
                <Metric label="Visitas concluídas" value={completedVisits} loading={loading} />
                <Metric label="Visitas pendentes" value={pendingVisits} loading={loading} />
            </section>

            <section className="grid gap-4 lg:grid-cols-2">
                <Chart chartType="bar" title="O.S. por status" loading={loading} series={orderStatusSeries} />
                <Chart
                    chartType="pie"
                    title="O.S. com e sem visita"
                    loading={loading}
                    series={[
                        { label: 'Com visita', value: ordersWithVisits },
                        { label: 'Sem visita', value: ordersWithoutVisits },
                    ]}
                />
                <Chart chartType="pie" title="Visitas por status" loading={loading} series={visitStatusSeries} />
                <Chart chartType="bar" title="Técnicos com mais visitas" loading={loading} series={technicianSeries} />
                <Chart chartType="line" title="Visitas por mês" loading={loading} series={monthlyVisits} />
            </section>
        </div>
    );
}