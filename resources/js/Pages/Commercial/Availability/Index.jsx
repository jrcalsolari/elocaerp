import AvailabilityCalendarMonth from '@/Pages/Commercial/Availability/Partials/AvailabilityCalendarMonth';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import AvailabilityDayCell from '@/Pages/Commercial/Availability/Partials/AvailabilityDayCell';
import AvailabilityPeriodBar from '@/Pages/Commercial/Availability/Partials/AvailabilityPeriodBar';
import AvailabilitySummaryCards from '@/Pages/Commercial/Availability/Partials/AvailabilitySummaryCards';
import ModuleListPage from '@/Components/ModuleListPage';
import SecondaryButton from '@/Components/SecondaryButton';
import PrimaryButton from '@/Components/PrimaryButton';
import { ICONS } from '@/config/icons';
import { controlModeLabels } from '@/config/constants';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { addCalendarDays, toCalendarDateInput } from '@/utils/datetime';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';

const listOnly = ['view', 'filters', 'tqlSchema', 'fieldLabels', 'warehouses', 'matrix'];

function monthFromDate(value) {
    return String(value ?? '').slice(0, 7);
}

function inPeriod(date, start, end) {
    return Boolean(date && start && end && date >= start && date <= end);
}

function isUnavailable(cell) {
    return Boolean(cell?.tracks_stock && (cell.tone === 'unavailable' || Number(cell.available) <= 0));
}

function formatListHeader(date) {
    return new Date(`${date}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}

function headerPeriodClass(highlighted) {
    return highlighted
        ? 'shadow-[inset_0_2px_0_0_#6366f1] font-semibold text-gray-800 dark:text-gray-100'
        : 'font-normal text-gray-500 dark:text-gray-400';
}

export default function Index({
    view = 'list',
    filters = {},
    tqlSchema = null,
    fieldLabels = {},
    warehouses = [],
    matrix = null,
}) {
    const [localView, setLocalView] = useState(view);
    const [processingMonth, setProcessingMonth] = useState(false);
    const isCalendar = localView === 'calendar';

    useEffect(() => {
        setLocalView(view);
    }, [view]);

    const reload = useCallback((overrides = {}) => {
        reloadListData({ ...filters, ...overrides }, listOnly);
    }, [filters]);

    const handleRealtime = useCallback(() => {
        router.reload({ only: listOnly, preserveState: true, preserveScroll: true, preserveUrl: true });
    }, []);

    useTenantChannel('availability', '.availability.updated', handleRealtime);

    const applyPeriod = (days) => {
        const start = toCalendarDateInput(new Date());
        const end = addCalendarDays(start, days - 1);

        reload({
            start_date: start,
            end_date: end,
            month: monthFromDate(start),
            page: 1,
        });
    };

    const changeView = (nextView) => {
        setLocalView(nextView);
        reload({
            view: nextView,
            month: monthFromDate(filters.start_date) || filters.month,
            page: 1,
        });
    };

    const changeMonth = (month) => {
        setProcessingMonth(true);
        reloadListData({ ...filters, view: 'calendar', month, page: 1 }, listOnly, {
            onFinish: () => setProcessingMonth(false),
        });
    };

    const paginator = useMemo(() => {
        if (!matrix?.paginator) {
            return { data: [] };
        }

        return {
            ...matrix.paginator,
            data: matrix.rows ?? [],
        };
    }, [matrix]);

    const openRentalForPeriod = useCallback((productId = null) => {
        const startDate = filters.rent_start ?? filters.start_date;
        const endDate = filters.rent_end ?? filters.end_date;

        if (!startDate || !endDate) {
            return;
        }

        queueWorkspaceModal({
            routeName: 'commercial.rentals.index',
            type: 'rental',
            reloadOnly: ['documentFormProps', 'modalProps'],
            data: {
                product_id: productId,
                start_date: startDate,
                end_date: endDate,
                warehouse_id: filters.warehouse_id ?? undefined,
            },
        });

        router.visit(workspacePathname(route('commercial.rentals.index')), {
            preserveState: true,
            preserveScroll: true,
        });
    }, [filters.rent_end, filters.rent_start, filters.start_date, filters.end_date, filters.warehouse_id]);

    const columns = useMemo(() => {
        const dates = matrix?.dates ?? [];

        return [
            {
                key: 'name',
                label: 'Produto',
                sortable: true,
                sticky: true,
                headerClassName: 'min-w-[14rem]',
                cellClassName: 'min-w-[14rem]',
                render: (row) => (
                    <div>
                        <p className="font-medium text-gray-900 dark:text-gray-100">{row.name}</p>
                        <p className="text-xs text-gray-500">
                            {row.sku ? `${row.sku} · ` : ''}
                            {controlModeLabels[row.control_mode] ?? row.control_mode}
                        </p>
                    </div>
                ),
            },
            ...dates.map((date) => {
                const highlighted = inPeriod(date, filters.rent_start, filters.rent_end);

                return {
                    key: `day-${date}`,
                    label: formatListHeader(date),
                    headerClassName: `min-w-[8.5rem] ${headerPeriodClass(highlighted)}`,
                    cellClassName: '!px-2 whitespace-nowrap',
                    render: (row) => {
                        const cell = row.days?.find((day) => day.date === date);
                        const blocked = highlighted && isUnavailable(cell);

                        return (
                            <div className={blocked ? 'border-l-2 border-red-500 pl-1.5 dark:border-red-400' : 'pl-1.5'}>
                                <AvailabilityDayCell cell={cell} />
                            </div>
                        );
                    },
                };
            }),
            ...(filters.rent_start && filters.rent_end ? [{
                key: 'rent',
                label: '',
                sticky: 'right',
                render: (row) => (
                    <PrimaryButton
                        type="button"
                        className="!py-1.5 !text-xs"
                        onClick={() => openRentalForPeriod(row.id)}
                    >
                        Locar
                    </PrimaryButton>
                ),
            }] : []),
        ];
    }, [filters.rent_end, filters.rent_start, matrix?.dates, openRentalForPeriod]);

    const headerActions = (
        <>
            {filters.rent_start && filters.rent_end ? (
                <PrimaryButton type="button" onClick={() => openRentalForPeriod()}>
                    Nova locação neste período
                </PrimaryButton>
            ) : null}
            <SecondaryButton
            type="button"
            icon={isCalendar ? ICONS.list : ICONS.calendar}
            onClick={() => changeView(isCalendar ? 'list' : 'calendar')}
        >
            {isCalendar ? 'Ver listagem' : 'Ver calendário'}
            </SecondaryButton>
            <SpecListAssistant
                route="availability.index"
                entityType="asset"
                title="Assistente de disponibilidade"
                subtitle="Equipamentos livres, locados e em manutenção"
                suggestions={['Quantos equipamentos estão disponíveis agora?', 'Quais equipamentos estão em manutenção?', 'Equipamentos locados por produto']}
                emptyHint="Pergunte o que está livre, locado ou parado; eu consulto a situação real dos equipamentos."
                onReloadList={handleRealtime}
            />
        </>
    );

    const leading = warehouses.length > 0 ? (
        <select
            value={filters.warehouse_id ?? ''}
            onChange={(event) => reload({ warehouse_id: event.target.value || null, page: 1 })}
            className="min-w-[12rem] rounded-md border-gray-300 py-1.5 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
            aria-label="Depósito"
        >
            <option value="">Todos os depósitos</option>
            {warehouses.map((warehouse) => (
                <option key={warehouse.id} value={warehouse.id}>{warehouse.name}</option>
            ))}
        </select>
    ) : null;

    return (
        <ModuleListPage
            title="Disponibilidade"
            columns={columns}
            paginator={paginator}
            paginatorKey="matrix"
            filters={filters}
            listOnly={listOnly}
            search
            searchPlaceholder="Buscar produto ou SKU..."
            tqlSchema={tqlSchema}
            fieldLabels={fieldLabels}
            headerActions={headerActions}
            leading={leading}
            hideTable={isCalendar}
            emptyTitle="Nenhum produto"
            emptyDescription="Cadastre produtos de catálogo para acompanhar estoque, comprometido e disponível por dia."
            topContent={(
                <div className={isCalendar ? 'mb-4 flex min-h-0 flex-1 flex-col gap-3' : 'mb-4 space-y-3'}>
                    {!isCalendar && <AvailabilitySummaryCards summary={matrix?.summary} />}
                    <AvailabilityPeriodBar
                        showConsultedPeriod={!isCalendar}
                        startDate={filters.start_date}
                        endDate={filters.end_date}
                        rentStart={filters.rent_start}
                        rentEnd={filters.rent_end}
                        onConsultedPeriod={applyPeriod}
                        onConsultedStart={(start_date) => reload({
                            start_date,
                            month: monthFromDate(start_date),
                            page: 1,
                        })}
                        onConsultedEnd={(end_date) => reload({ end_date, page: 1 })}
                        onApplyRental={(rent_start, rent_end) => {
                            const start = !filters.start_date || rent_start < filters.start_date
                                ? rent_start
                                : filters.start_date;
                            const end = !filters.end_date || rent_end > filters.end_date
                                ? rent_end
                                : filters.end_date;

                            reload({
                                rent_start,
                                rent_end,
                                start_date: start,
                                end_date: end,
                                month: monthFromDate(rent_start),
                                page: 1,
                            });
                        }}
                        onClearRental={() => reload({ rent_start: null, rent_end: null })}
                    />
                    {isCalendar && (
                        <div className="flex min-h-0 flex-1 flex-col">
                            <AvailabilityCalendarMonth
                                month={filters.month}
                                rows={matrix?.rows ?? []}
                                summary={matrix?.summary}
                                periodStart={filters.rent_start}
                                periodEnd={filters.rent_end}
                                onMonthChange={changeMonth}
                                processing={processingMonth}
                                canRent={Boolean(filters.rent_start && filters.rent_end)}
                                onRentProduct={openRentalForPeriod}
                            />
                        </div>
                    )}
                </div>
            )}
        />
    );
}
