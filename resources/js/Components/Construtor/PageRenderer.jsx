import { useConfirm } from '@/Components/ConfirmDialog';
import { Chart } from '@/Components/Chart';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import {
    ensureApiCsrf,
    filtersToQuery,
    normalizeListResponse,
    requestApi,
} from '@/utils/apiV1Client';
import { formatMoney } from '@/utils/money';
import { useCallback, useEffect, useMemo, useState } from 'react';

const EMPTY_RUNTIME_CONTEXT = Object.freeze({ filters: {}, form: {}, params: {} });

function getNestedValue(row, path) {
    return path.split('.').reduce((acc, key) => (acc == null ? acc : acc[key]), row);
}

function formatCellValue(value, column = {}) {
    if (value == null) {
        return '—';
    }

    const field = column.field ?? '';
    const format = column.format;

    if (format === 'currency' || (format == null && /total|price|amount|valor/i.test(field))) {
        return formatMoney(value);
    }

    if (format === 'date' || (format == null && /date|_at$/i.test(field) && typeof value === 'string')) {
        const isoMatch = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);

        if (isoMatch) {
            return `${isoMatch[3]}/${isoMatch[2]}/${isoMatch[1]}`;
        }
    }

    if (typeof value === 'number') {
        return new Intl.NumberFormat('pt-BR').format(value);
    }

    return String(value);
}

function buildApiQuery(component, runtimeContext, page = 1) {
    const api = component.dataSource?.api ?? {};
    const filterQuery = filtersToQuery(runtimeContext.filters ?? {});

    return {
        ...(api.query ?? {}),
        ...filterQuery,
        page,
        per_page: api.query?.per_page ?? 15,
    };
}

function MetricCard({ component, runtimeContext }) {
    const [state, setState] = useState({ loading: true, error: null, value: null });

    useEffect(() => {
        let cancelled = false;

        async function load() {
            setState({ loading: true, error: null, value: null });

            const api = component.dataSource?.api;

            if (!api?.method || !api?.path) {
                setState({ loading: false, error: 'Indicador sem API configurada.', value: null });

                return;
            }

            try {
                await ensureApiCsrf();
                const result = await requestApi({
                    method: api.method,
                    path: api.path,
                    query: buildApiQuery(component, runtimeContext, 1),
                    context: runtimeContext,
                });
                const normalized = normalizeListResponse(result);
                const rawValue = normalized.meta?.total ?? normalized.data?.length ?? 0;
                let value = rawValue;

                if (component.aggregation?.type === 'sum' || component.aggregation?.format === 'currency') {
                    const field = component.aggregation?.field ?? 'total';
                    const sum = normalized.data.reduce(
                        (acc, row) => acc + Number(getNestedValue(row, field) ?? 0),
                        0,
                    );
                    value = formatMoney(sum);
                } else if (component.aggregation?.format === 'currency') {
                    value = formatMoney(rawValue);
                }

                if (!cancelled) {
                    setState({ loading: false, error: null, value });
                }
            } catch (error) {
                if (!cancelled) {
                    setState({
                        loading: false,
                        error: error.response?.data?.message ?? 'Não foi possível carregar este indicador.',
                        value: null,
                    });
                }
            }
        }

        load();

        return () => {
            cancelled = true;
        };
    }, [component, runtimeContext]);

    if (state.loading) {
        return (
            <div className="rounded-lg bg-white p-4 shadow dark:bg-gray-900">
                <p className="text-sm text-gray-500">Carregando...</p>
            </div>
        );
    }

    if (state.error) {
        return (
            <div className="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950">
                <p className="text-sm text-red-700 dark:text-red-300">{state.error}</p>
            </div>
        );
    }

    return (
        <div className="rounded-lg bg-white p-4 shadow dark:bg-gray-900">
            <p className="text-sm text-gray-500 dark:text-gray-400">{component.label ?? component.title}</p>
            <p className="mt-1 text-3xl font-semibold text-gray-900 dark:text-gray-100">{state.value}</p>
        </div>
    );
}

async function loadSeriesValue(seriesItem, runtimeContext) {
    const api = seriesItem.dataSource?.api;

    if (!api?.method || !api?.path) {
        return 0;
    }

    const result = await requestApi({
        method: api.method,
        path: api.path,
        query: {
            ...(api.query ?? {}),
            ...filtersToQuery(runtimeContext.filters ?? {}),
        },
        context: runtimeContext,
    });
    const normalized = normalizeListResponse(result);

    if (seriesItem.aggregation?.type === 'sum') {
        const field = seriesItem.aggregation?.field ?? 'total';

        return normalized.data.reduce(
            (acc, row) => acc + Number(getNestedValue(row, field) ?? 0),
            0,
        );
    }

    return normalized.meta?.total ?? normalized.data?.length ?? 0;
}

async function loadLinePoints(component, runtimeContext) {
    const api = component.lineSource?.api;

    if (!api?.method || !api?.path) {
        return [];
    }

    const result = await requestApi({
        method: api.method,
        path: api.path,
        query: {
            per_page: 100,
            ...(api.query ?? {}),
        },
        context: runtimeContext,
    });
    const normalized = normalizeListResponse(result);
    const field = component.lineSource?.field ?? 'created_at';
    const buckets = {};

    normalized.data.forEach((row) => {
        const raw = getNestedValue(row, field);

        if (!raw) {
            return;
        }

        const match = String(raw).match(/^(\d{4})-(\d{2})/);

        if (!match) {
            return;
        }

        const key = `${match[2]}/${match[1]}`;
        buckets[key] = (buckets[key] ?? 0) + 1;
    });

    return Object.entries(buckets)
        .sort(([a], [b]) => {
            const [ma, ya] = a.split('/');
            const [mb, yb] = b.split('/');

            return Number(yb + mb) - Number(ya + ma) || Number(mb) - Number(ma);
        })
        .slice(-6)
        .map(([label, value]) => ({ label, value }));
}

function ChartBlock({ component, runtimeContext }) {
    const [state, setState] = useState({ loading: true, error: null, series: [], linePoints: [] });
    const chartType = component.chartType ?? 'bar';

    useEffect(() => {
        let cancelled = false;

        async function load() {
            setState({ loading: true, error: null, series: [], linePoints: [] });

            try {
                await ensureApiCsrf();

                const series = await Promise.all(
                    (component.series ?? []).map(async (item) => ({
                        label: item.label ?? '—',
                        color: item.color ?? 'blue',
                        value: await loadSeriesValue(item, runtimeContext),
                    })),
                );

                let linePoints = [];

                if (chartType === 'line' && component.lineSource?.api) {
                    linePoints = await loadLinePoints(component, runtimeContext);
                }

                if (!cancelled) {
                    setState({ loading: false, error: null, series, linePoints });
                }
            } catch (error) {
                if (!cancelled) {
                    setState({
                        loading: false,
                        error: error.response?.data?.message ?? 'Não foi possível carregar o gráfico.',
                        series: [],
                        linePoints: [],
                    });
                }
            }
        }

        load();

        return () => {
            cancelled = true;
        };
    }, [component, runtimeContext, chartType]);

    if (state.loading) {
        return (
            <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <p className="text-sm text-gray-500">Carregando gráfico...</p>
            </div>
        );
    }

    if (state.error) {
        return (
            <div className="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950">
                <p className="text-sm text-red-700 dark:text-red-300">{state.error}</p>
            </div>
        );
    }

    const title = component.title ?? component.label ?? 'Gráfico';
    const points = chartType === 'line' && state.linePoints.length > 0 ? state.linePoints : state.series;
    const format = ((component.format ?? component.aggregation?.type) === 'sum' || /valor|amount|r\$/i.test(title))
        ? 'currency'
        : 'number';

    return <Chart chartType={chartType} title={title} series={points} format={format} />;
}

function isActionsColumn(column) {
    return column?.type === 'actions' || (column?.field === 'actions' && Array.isArray(column?.actions));
}

function RowActionsCell({ actions, row, runtimeContext, onUiChange, onFormSet, onReload }) {
    const [pendingId, setPendingId] = useState(null);
    const confirm = useConfirm();

    const handleAction = async (actionDef) => {
        const action = actionDef.action ?? {};

        if (action.type === 'editRow') {
            const uiKey = action.uiKey ?? action.key;

            if (typeof uiKey === 'string' && uiKey !== '') {
                onUiChange(uiKey, true);
            }

            const fields = Array.isArray(action.fields) ? action.fields : Object.keys(row ?? {});
            const nextForm = {};

            fields.forEach((fieldName) => {
                if (typeof fieldName === 'string' && fieldName !== '') {
                    nextForm[fieldName] = getNestedValue(row, fieldName) ?? '';
                }
            });

            onFormSet(nextForm);

            return;
        }

        if (action.type === 'api') {
            const api = action.api ?? {};

            if (!api.method || !api.path) {
                return;
            }

            if (action.confirm) {
                const method = String(action.api?.method ?? '').toUpperCase();
                const accepted = await confirm({
                    title: method === 'DELETE' ? 'Excluir registro?' : 'Confirmar ação?',
                    message: action.confirm,
                    confirmLabel: method === 'DELETE' ? 'Excluir' : 'Confirmar',
                    variant: method === 'DELETE' ? 'danger' : 'default',
                });

                if (!accepted) {
                    return;
                }
            }

            setPendingId(row?.id ?? 'pending');

            try {
                await ensureApiCsrf();
                await requestApi({
                    method: api.method,
                    path: api.path,
                    body: api.body ?? undefined,
                    context: { ...runtimeContext, row },
                });
                onReload?.();
            } catch (error) {
                const message = error.response?.data?.message ?? 'Não foi possível concluir a ação.';

                window.alert(message);
            } finally {
                setPendingId(null);
            }
        }
    };

    return (
        <div className="flex flex-wrap gap-2">
            {actions.map((actionDef) => {
                const isPending = pendingId != null && actionDef.action?.type === 'api';
                const ButtonComponent = actionDef.variant === 'primary' ? PrimaryButton : SecondaryButton;

                return (
                    <ButtonComponent
                        key={actionDef.id ?? actionDef.label}
                        type="button"
                        disabled={isPending}
                        className="!px-2 !py-1 text-xs"
                        onClick={() => handleAction(actionDef)}
                    >
                        {actionDef.icon ? <i className={`fa-solid fa-${actionDef.icon} mr-1`} aria-hidden /> : null}
                        {actionDef.label}
                    </ButtonComponent>
                );
            })}
        </div>
    );
}

function TableBlock({ component, runtimeContext, device, onUiChange, onFormSet, dataRefreshKey }) {
    const [state, setState] = useState({ loading: true, error: null, rows: [], meta: null, page: 1 });

    const load = useCallback(async (page = 1) => {
        setState((current) => ({ ...current, loading: true, error: null }));

        const api = component.dataSource?.api;

        if (!api?.method || !api?.path) {
            setState((current) => ({
                ...current,
                loading: false,
                error: 'Tabela sem API configurada.',
            }));

            return;
        }

        try {
            await ensureApiCsrf();
            const result = await requestApi({
                method: api.method,
                path: api.path,
                query: buildApiQuery(component, runtimeContext, page),
                context: runtimeContext,
            });
            const normalized = normalizeListResponse(result);

            setState({
                loading: false,
                error: null,
                rows: normalized.data,
                meta: normalized.meta,
                page,
            });
        } catch (error) {
            setState((current) => ({
                ...current,
                loading: false,
                error: error.response?.data?.message ?? 'Não foi possível carregar os dados.',
            }));
        }
    }, [component, runtimeContext]);

    useEffect(() => {
        load(1);
    }, [load, dataRefreshKey]);

    const columns = useMemo(() => {
        return (component.columns ?? []).map((column, index) => {
            if (isActionsColumn(column)) {
                return {
                    key: column.field ?? column.id ?? `actions-${index}`,
                    label: column.label ?? 'Ações',
                    render: (row) => (
                        <RowActionsCell
                            actions={column.actions ?? []}
                            row={row}
                            runtimeContext={runtimeContext}
                            onUiChange={onUiChange}
                            onFormSet={onFormSet}
                            onReload={() => load(state.page)}
                        />
                    ),
                };
            }

            return {
                key: column.field,
                label: column.label,
                render: (row) => formatCellValue(getNestedValue(row, column.field), column),
            };
        });
    }, [component.columns, runtimeContext, onUiChange, onFormSet, load, state.page]);

    if (state.loading && state.rows.length === 0) {
        return <p className="text-sm text-gray-500">Carregando...</p>;
    }

    if (state.error) {
        return (
            <div className="space-y-3">
                <p className="text-sm text-red-600 dark:text-red-400">{state.error}</p>
                <SecondaryButton type="button" onClick={() => load(state.page)}>
                    Tentar novamente
                </SecondaryButton>
            </div>
        );
    }

    const paginator = state.meta
        ? {
              data: state.rows,
              links: [],
              current_page: state.meta.current_page ?? state.page,
              last_page: state.meta.last_page ?? 1,
          }
        : { data: state.rows, links: [] };

    return (
        <div className="space-y-3">
            {component.title && (
                <h3
                    className={`font-semibold text-gray-900 dark:text-gray-100 ${
                        device === 'mobile' ? 'text-sm' : 'text-base'
                    }`}
                >
                    {component.title}
                </h3>
            )}
            <div className={device === 'mobile' ? '-mx-1 overflow-x-auto' : undefined}>
                <DataTable
                    columns={columns}
                    paginator={paginator}
                    emptyState={<EmptyState title="Nenhum registro encontrado" />}
                    onPageChange={(nextPage) => load(Number(nextPage))}
                />
            </div>
        </div>
    );
}

function getBindKey(bindTo) {
    if (!bindTo) {
        return null;
    }

    const [scope, ...rest] = bindTo.split('.');

    if (scope === 'filters' || scope === 'form') {
        return rest.join('.') || null;
    }

    return bindTo;
}

function FiltersBlock({ component, filterValues, onFilterChange, device }) {
    const [selectOptions, setSelectOptions] = useState({});

    useEffect(() => {
        let cancelled = false;

        async function loadSelectOptions() {
            const selects = (component.fields ?? []).filter((field) => field.type === 'select' && field.api);

            await Promise.all(
                selects.map(async (field) => {
                    try {
                        await ensureApiCsrf();
                        const result = await requestApi({
                            method: field.api.method,
                            path: field.api.path,
                            query: field.api.query ?? { per_page: 100 },
                        });
                        const normalized = normalizeListResponse(result);

                        if (!cancelled) {
                            setSelectOptions((current) => ({
                                ...current,
                                [field.id]: normalized.data.map((row) => ({
                                    value: row.id,
                                    label: row.name ?? row.number ?? row.id,
                                })),
                            }));
                        }
                    } catch {
                        if (!cancelled) {
                            setSelectOptions((current) => ({ ...current, [field.id]: [] }));
                        }
                    }
                }),
            );
        }

        loadSelectOptions();

        return () => {
            cancelled = true;
        };
    }, [component.fields]);

    if ((component.fields ?? []).length === 0) {
        return null;
    }

    return (
        <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <p className="mb-3 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Filtros</p>
            <div className={`grid gap-3 ${getFieldGridClass(device, component.columns)}`}>
                {(component.fields ?? []).map((field) => {
                    const bindKey = getBindKey(field.bindTo);
                    const currentValue = bindKey ? (filterValues[bindKey]?.value ?? filterValues[bindKey] ?? '') : '';

                    if (field.type === 'select') {
                        const options = field.options ?? selectOptions[field.id] ?? [];

                        return (
                            <label key={field.id} className="block text-sm">
                                <span className="mb-1 block text-gray-700 dark:text-gray-300">{field.label}</span>
                                <select
                                    value={currentValue}
                                    onChange={(event) => onFilterChange(field.bindTo, event.target.value, field.type)}
                                    className="w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                                >
                                    <option value="">Todos</option>
                                    {options.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        );
                    }

                    return (
                        <label key={field.id} className="block text-sm">
                            <span className="mb-1 block text-gray-700 dark:text-gray-300">{field.label}</span>
                            <input
                                type="text"
                                value={currentValue}
                                placeholder={field.placeholder}
                                onChange={(event) => onFilterChange(field.bindTo, event.target.value, field.type ?? 'text')}
                                className="w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                            />
                        </label>
                    );
                })}
            </div>
        </div>
    );
}

function extractFieldErrors(apiError) {
    const errors = apiError?.response?.data?.errors;

    if (!errors || typeof errors !== 'object') {
        return {};
    }

    return Object.fromEntries(
        Object.entries(errors).map(([field, messages]) => [
            field,
            Array.isArray(messages) ? messages[0] : String(messages),
        ]),
    );
}

function resolveFieldError(fieldErrors, field) {
    const bindKey = getBindKey(field.bindTo);

    if (!bindKey) {
        return null;
    }

    return fieldErrors[bindKey] ?? fieldErrors[field.id] ?? null;
}

function FormBlock({ component, formValues, onFormChange, runtimeContext, device, onRecordSaved }) {
    const [state, setState] = useState({
        submitting: false,
        error: null,
        fieldErrors: {},
        success: null,
    });

    const handleSubmit = async (event) => {
        event.preventDefault();

        const api = component.submit?.action?.api;

        if (!api?.path) {
            return;
        }

        const hasId = formValues.id != null && String(formValues.id).trim() !== '';
        const method = hasId ? (api.update?.method ?? 'PATCH') : (api.method ?? 'POST');
        let path = hasId ? (api.update?.path ?? api.path) : api.path;

        if (hasId && !path.includes('{{')) {
            path = `${path.replace(/\/$/, '')}/{{form.id}}`;
        }

        setState({ submitting: true, error: null, fieldErrors: {}, success: null });

        try {
            await ensureApiCsrf();
            const result = await requestApi({
                method,
                path,
                body: api.body ?? {},
                context: { ...runtimeContext, form: formValues },
            });

            setState({
                submitting: false,
                error: null,
                fieldErrors: {},
                success: result.message ?? 'Registro salvo com sucesso.',
            });
            onRecordSaved?.({ component, isEdit: hasId });
        } catch (error) {
            const fieldErrors = extractFieldErrors(error);

            setState({
                submitting: false,
                fieldErrors,
                error: Object.keys(fieldErrors).length === 0
                    ? (error.response?.data?.message ?? 'Não foi possível salvar os dados.')
                    : null,
                success: null,
            });
        }
    };

    return (
        <form
            onSubmit={handleSubmit}
            className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900"
        >
            {component.title && (
                <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">{component.title}</h3>
            )}
            <div className={`grid gap-3 ${getFieldGridClass(device, component.columns)}`}>
                {(component.fields ?? []).map((field) => {
                    const bindKey = getBindKey(field.bindTo);
                    const value = bindKey ? (formValues[bindKey] ?? '') : '';
                    const fieldError = resolveFieldError(state.fieldErrors, field);

                    if (field.type === 'hidden') {
                        return (
                            <input
                                key={field.id}
                                type="hidden"
                                value={value}
                                onChange={(event) => onFormChange(field.bindTo, event.target.value)}
                            />
                        );
                    }

                    return (
                        <label key={field.id} className="block text-sm">
                            <span className={`mb-1 block ${fieldError ? 'text-red-600 dark:text-red-400' : 'text-gray-700 dark:text-gray-300'}`}>
                                {field.label}
                                {field.required ? ' *' : ''}
                            </span>
                            <input
                                type={field.type ?? 'text'}
                                value={value}
                                required={field.required}
                                placeholder={field.placeholder}
                                aria-invalid={fieldError ? 'true' : undefined}
                                onChange={(event) => {
                                    if (fieldError) {
                                        setState((current) => ({
                                            ...current,
                                            fieldErrors: Object.fromEntries(
                                                Object.entries(current.fieldErrors).filter(([key]) => key !== bindKey && key !== field.id),
                                            ),
                                        }));
                                    }

                                    onFormChange(field.bindTo, event.target.value);
                                }}
                                className={`w-full rounded-md text-sm dark:bg-gray-800 ${
                                    fieldError
                                        ? 'border-red-500 text-red-900 focus:border-red-500 focus:ring-red-500 dark:border-red-500 dark:text-red-100'
                                        : 'border-gray-300 dark:border-gray-600'
                                }`}
                            />
                            {fieldError && (
                                <p className="mt-1 text-xs text-red-600 dark:text-red-400">{fieldError}</p>
                            )}
                        </label>
                    );
                })}
            </div>
            {state.error && <p className="text-sm text-red-600 dark:text-red-400">{state.error}</p>}
            {state.success && <p className="text-sm text-green-700 dark:text-green-300">{state.success}</p>}
            <PrimaryButton type="submit" disabled={state.submitting}>
                {state.submitting ? 'Salvando...' : (component.submit?.label ?? 'Salvar')}
            </PrimaryButton>
        </form>
    );
}

function isComponentVisible(component, ui) {
    const visibleWhen = component.visibleWhen;

    if (!visibleWhen) {
        return true;
    }

    const key = visibleWhen.ui ?? visibleWhen.key;

    if (!key) {
        return true;
    }

    if (Object.prototype.hasOwnProperty.call(visibleWhen, 'equals')) {
        return ui[key] === visibleWhen.equals;
    }

    return Boolean(ui[key]);
}

function ButtonBlock({ component, ui, onUiChange, onFormReset }) {
    const action = component.action ?? {};

    const handleClick = () => {
        if (action.type === 'toggleUi' && action.key) {
            const next = !ui[action.key];
            onUiChange(action.key, next);

            if (next && action.resetForm) {
                onFormReset?.();
            }
        }

        if (action.type === 'setUi' && action.key) {
            onUiChange(action.key, action.value ?? true);

            if ((action.value ?? true) && action.resetForm) {
                onFormReset?.();
            }
        }
    };

    const ButtonComponent = component.variant === 'secondary' ? SecondaryButton : PrimaryButton;

    return (
        <ButtonComponent type="button" onClick={handleClick}>
            {component.label ?? 'Ação'}
        </ButtonComponent>
    );
}

function getGridColumnClass(columns, device) {
    const count = columns ?? 1;

    if (device === 'mobile') {
        return 'grid-cols-1';
    }

    if (device === 'tablet') {
        if (count >= 3) {
            return 'grid-cols-2';
        }

        if (count === 2) {
            return 'grid-cols-2';
        }

        return 'grid-cols-1';
    }

    return {
        1: 'grid-cols-1',
        2: 'grid-cols-1 md:grid-cols-2',
        3: 'grid-cols-1 md:grid-cols-3',
    }[count] ?? 'grid-cols-1';
}

function getFieldGridClass(device, columns = 2) {
    const requestedColumns = Number(columns) || 2;

    if (device === 'mobile' || device === 'tablet') {
        return 'grid-cols-1';
    }

    if (requestedColumns <= 1) {
        return 'grid-cols-1';
    }

    return requestedColumns >= 3 ? 'grid-cols-1 md:grid-cols-3' : 'grid-cols-1 md:grid-cols-2';
}

function ComponentRenderer({ component, runtimeContext, device, onFilterChange, onFormChange, onFormSet, onFormReset, onUiChange, onRecordSaved, dataRefreshKey }) {
    if (!isComponentVisible(component, runtimeContext.ui ?? {})) {
        return null;
    }

    switch (component.type) {
        case 'heading':
            return (
                <div>
                    {(component.text ?? component.content) ? (
                        component.level === 1 ? (
                            <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">{component.text ?? component.content}</h1>
                        ) : (
                            <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{component.text ?? component.content}</h2>
                        )
                    ) : null}
                </div>
            );
        case 'text':
            return <p className="text-sm text-gray-600 dark:text-gray-300">{component.text}</p>;
        case 'metric':
            return <MetricCard component={component} runtimeContext={runtimeContext} />;
        case 'chart':
            return <ChartBlock component={component} runtimeContext={runtimeContext} />;
        case 'table':
            return (
                <TableBlock
                    component={component}
                    runtimeContext={runtimeContext}
                    device={device}
                    onUiChange={onUiChange}
                    onFormSet={onFormSet}
                    dataRefreshKey={dataRefreshKey}
                />
            );
        case 'card':
            return (
                <div className="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    {(component.components ?? []).map((child) => (
                        <ComponentRenderer key={child.id} component={child} runtimeContext={runtimeContext} device={device} onFilterChange={onFilterChange} onFormChange={onFormChange} onFormSet={onFormSet} onFormReset={onFormReset} onUiChange={onUiChange} onRecordSaved={onRecordSaved} dataRefreshKey={dataRefreshKey} />
                    ))}
                </div>
            );
        case 'grid': {
            const columnClass = getGridColumnClass(component.columns, device);

            return (
                <div className={`grid gap-4 ${columnClass}`}>
                    {(component.components ?? []).map((child) => (
                        <ComponentRenderer key={child.id} component={child} runtimeContext={runtimeContext} device={device} onFilterChange={onFilterChange} onFormChange={onFormChange} onFormSet={onFormSet} onFormReset={onFormReset} onUiChange={onUiChange} onRecordSaved={onRecordSaved} dataRefreshKey={dataRefreshKey} />
                    ))}
                </div>
            );
        }
        case 'section':
            return (
                <section className="space-y-4">
                    {(component.components ?? []).map((child) => (
                        <ComponentRenderer key={child.id} component={child} runtimeContext={runtimeContext} device={device} onFilterChange={onFilterChange} onFormChange={onFormChange} onFormSet={onFormSet} onFormReset={onFormReset} onUiChange={onUiChange} onRecordSaved={onRecordSaved} dataRefreshKey={dataRefreshKey} />
                    ))}
                </section>
            );
        case 'filters':
            return (
                <FiltersBlock
                    component={component}
                    filterValues={runtimeContext.filters ?? {}}
                    onFilterChange={onFilterChange}
                    device={device}
                />
            );
        case 'form':
            return (
                <FormBlock
                    component={component}
                    formValues={runtimeContext.form ?? {}}
                    onFormChange={onFormChange}
                    runtimeContext={runtimeContext}
                    device={device}
                    onRecordSaved={onRecordSaved}
                />
            );
        case 'emptyState':
            return <EmptyState title={component.title ?? 'Nada por aqui'} description={component.description} />;
        case 'button':
            return (
                <ButtonBlock
                    component={component}
                    ui={runtimeContext.ui ?? {}}
                    onUiChange={onUiChange}
                    onFormReset={onFormReset}
                />
            );
        default:
            return null;
    }
}

export default function PageRenderer({ schema, runtimeContext: externalContext = EMPTY_RUNTIME_CONTEXT, device }) {
    const [filters, setFilters] = useState({});
    const [form, setForm] = useState({});
    const [ui, setUi] = useState({});
    const [dataRefreshKey, setDataRefreshKey] = useState(0);

    const handleFilterChange = useCallback((bindTo, value) => {
        const bindKey = getBindKey(bindTo);

        if (!bindKey) {
            return;
        }

        setFilters((current) => {
            const next = { ...current };

            if (!value) {
                delete next[bindKey];

                return next;
            }

            next[bindKey] = value;

            return next;
        });
    }, []);

    const handleFormChange = useCallback((bindTo, value) => {
        const bindKey = getBindKey(bindTo);

        if (!bindKey) {
            return;
        }

        setForm((current) => ({ ...current, [bindKey]: value }));
    }, []);

    const handleUiChange = useCallback((key, value) => {
        setUi((current) => ({ ...current, [key]: value }));
    }, []);

    const handleFormSet = useCallback((values) => {
        setForm(values ?? {});
    }, []);

    const handleFormReset = useCallback(() => {
        setForm({});
    }, []);

    const handleRecordSaved = useCallback(({ component }) => {
        setDataRefreshKey((current) => current + 1);
        setForm({});

        const visibleWhen = component?.visibleWhen;

        if (!visibleWhen || typeof visibleWhen !== 'object') {
            return;
        }

        const uiKey = visibleWhen.ui ?? visibleWhen.key;

        if (typeof uiKey === 'string' && uiKey !== '') {
            setUi((current) => ({ ...current, [uiKey]: false }));
        }
    }, []);

    const runtimeContext = useMemo(
        () => ({
            filters: { ...(externalContext.filters ?? {}), ...filters },
            form: { ...(externalContext.form ?? {}), ...form },
            ui: { ...(externalContext.ui ?? {}), ...ui },
            params: externalContext.params ?? {},
        }),
        [externalContext, filters, form, ui],
    );

    const components = schema?.layout?.components ?? [];

    if (components.length === 0) {
        return (
            <EmptyState
                title="Sua tela aparecerá aqui"
                description="Descreva o que você gostaria de criar no chat ao lado."
            />
        );
    }

    return (
        <div className={`space-y-4 ${device === 'mobile' ? 'text-sm' : ''}`}>
            {components.map((component) => (
                <ComponentRenderer
                    key={component.id}
                    component={component}
                    runtimeContext={runtimeContext}
                    device={device}
                    onFilterChange={handleFilterChange}
                    onFormChange={handleFormChange}
                    onFormSet={handleFormSet}
                    onFormReset={handleFormReset}
                    onUiChange={handleUiChange}
                    onRecordSaved={handleRecordSaved}
                    dataRefreshKey={dataRefreshKey}
                />
            ))}
        </div>
    );
}
