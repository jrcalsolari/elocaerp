import Icon from '@/Components/Icon';
import ConditionBuilder from '@/Components/Integrations/Inbound/ConditionBuilder';
import MappingBoard, { computeCoverage } from '@/Components/Integrations/Inbound/MappingBoard';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { evaluateCondition, groupTargets } from '@/utils/inboundMapping';
import { useMemo, useState } from 'react';

const PRINCIPAL_KEY = 'principal';
const EMPTY_MAPPING = { fields: [], children: [] };

/**
 * Plano de ações de um evento: um mesmo evento pode alimentar várias entidades.
 *
 * Fluxo exibido: evento → condição geral → destino principal (sempre) → ações condicionais em ordem
 * (cada uma pode "parar aqui", como um switch) → destino principal como "senão".
 */
export default function ActionsBoard({ form, catalog, samplePayload, errors = {}, onCapture, listening }) {
    const [editing, setEditing] = useState(null);
    const [openCondition, setOpenCondition] = useState(null);
    const routes = form.data.routes ?? [];
    const targets = catalog?.targets ?? [];
    const targetMap = useMemo(() => Object.fromEntries(targets.map((target) => [target.key, target])), [targets]);
    const principalTarget = targetMap[form.data.target_key];
    const principalMode = form.data.principal_mode ?? 'always';

    const setRoutes = (next) => form.setData('routes', next);
    const updateRoute = (index, patch) => setRoutes(routes.map((route, current) => (current === index ? { ...route, ...patch } : route)));
    const removeRoute = (index) => {
        setRoutes(routes.filter((_, current) => current !== index));
        setEditing(null);
    };
    const moveRoute = (index, direction) => {
        const next = [...routes];
        const swap = index + direction;
        if (swap < 0 || swap >= next.length) {
            return;
        }
        [next[index], next[swap]] = [next[swap], next[index]];
        setRoutes(next);
    };
    const addRoute = (targetKey) => {
        const target = targetMap[targetKey];
        const next = [
            ...routes,
            {
                key: '',
                name: uniqueName(target?.label ?? 'Ação', routes),
                enabled: true,
                stop_after: false,
                target_key: targetKey,
                operation_mode: 'upsert',
                external_id_path: form.data.external_id_path ?? '',
                conditions: { match: 'all', rules: [] },
                mapping: EMPTY_MAPPING,
            },
        ];
        setRoutes(next);
        setOpenCondition(next.length - 1);
    };

    /** Registros que a ação de índice `index` pode referenciar: o principal (se roda antes) e as anteriores. */
    const refsBefore = (index) => {
        const refs = [];
        if (principalMode === 'always' && principalTarget) {
            refs.push({ key: PRINCIPAL_KEY, name: 'Destino principal', targetLabel: principalTarget.label, icon: principalTarget.icon });
        }
        routes.slice(0, index).forEach((route) => {
            if (route.key) {
                refs.push({ key: route.key, name: route.name, targetLabel: targetMap[route.target_key]?.label, icon: targetMap[route.target_key]?.icon });
            }
        });

        return refs;
    };

    if (editing !== null && routes[editing]) {
        const route = routes[editing];

        return (
            <div className="flex min-h-0 flex-1 flex-col gap-3">
                <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-violet-200 bg-violet-50/60 px-4 py-2.5 dark:border-violet-900 dark:bg-violet-950/30">
                    <button type="button" onClick={() => setEditing(null)} className="inline-flex items-center gap-1.5 text-sm font-medium text-violet-700 hover:text-violet-900 dark:text-violet-200">
                        <Icon name="arrow-left" />
                        Ações
                    </button>
                    <span className="text-gray-300">/</span>
                    <span className="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white">
                        <Icon name={targetMap[route.target_key]?.icon ?? 'cube'} className="text-violet-500" />
                        {route.name}
                    </span>
                    <span className="text-xs text-gray-500">de/para próprio desta ação</span>
                    {!route.key && (
                        <span className="ml-auto text-xs text-amber-700 dark:text-amber-300">
                            <Icon name="circle-info" className="mr-1" />
                            Salve para outras ações poderem usar o registro desta.
                        </span>
                    )}
                </div>
                <MappingBoard
                    target={targetMap[route.target_key]}
                    mapping={route.mapping ?? EMPTY_MAPPING}
                    onChange={(mapping) => updateRoute(editing, { mapping })}
                    samplePayload={samplePayload}
                    catalog={catalog}
                    errors={errors}
                    errorPrefix={`routes.${editing}.`}
                    onCapture={onCapture}
                    listening={listening}
                    actionRefs={refsBefore(editing)}
                />
            </div>
        );
    }

    const generalRules = form.data.filter_rules ?? { match: 'all', rules: [] };
    const generalPasses = evaluateCondition(generalRules, samplePayload);
    let stopped = false;
    let anyConditionalMatched = false;
    const sampleRun = routes.map((route) => {
        if (stopped || route.enabled === false || generalPasses === false) {
            return 'skipped';
        }
        const passes = evaluateCondition(route.conditions, samplePayload);
        const runs = passes !== false;
        if (runs && samplePayload) {
            anyConditionalMatched = true;
            if (route.stop_after) {
                stopped = true;
            }
        }

        return samplePayload ? (runs ? 'runs' : 'no') : null;
    });

    return (
        <div className="flex w-full flex-col gap-4 pb-6">
            <header className="rounded-2xl border border-gray-200 bg-gradient-to-br from-white via-white to-violet-50/60 p-5 dark:border-gray-800 dark:from-gray-950 dark:via-gray-950 dark:to-violet-950/20">
                <h3 className="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white">
                    <Icon name="code-branch" className="text-violet-500" />
                    Um evento, várias ações
                </h3>
                <p className="mt-1 max-w-5xl text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                    Cada ação tem a própria condição, o próprio destino e o próprio de/para. Todas as que atenderem rodam em ordem, numa única
                    transação: se uma falhar, nada do evento é gravado. Marque <strong>parar aqui</strong> para fazer um <em>switch</em> (se for X faz isso,
                    se for Y faz aquilo). Uma ação pode usar o registro gravado por outra anterior (ex.: a venda usa o cliente recém-criado).
                </p>
                {samplePayload && (
                    <p className="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[11px] text-gray-600 ring-1 ring-gray-200 dark:bg-gray-900 dark:text-gray-300 dark:ring-gray-700">
                        <Icon name="flask" className="text-violet-500" />
                        Os selos mostram o que aconteceria com a última amostra recebida.
                    </p>
                )}
            </header>

            <FlowStep icon="bolt" tone="sky" title="Evento recebido" subtitle="Assinatura conferida e evento registrado no log." />

            <FlowStep
                icon="filter"
                tone="gray"
                title="Condição geral"
                subtitle="Eventos que não atendem são ignorados antes de qualquer ação."
                badge={generalPasses === null ? null : generalPasses ? { tone: 'emerald', label: 'amostra passa' } : { tone: 'rose', label: 'amostra é ignorada' }}
            >
                <ConditionBuilder
                    value={generalRules}
                    onChange={(value) => form.setData('filter_rules', value)}
                    operators={catalog?.filterOperators ?? []}
                    matchModes={catalog?.matchModes ?? []}
                    samplePayload={samplePayload}
                    emptyText="Sem condição geral: todo evento segue para as ações."
                    errors={errors}
                    errorPrefix="filter_rules."
                />
            </FlowStep>

            <PrincipalCard
                target={principalTarget}
                mode={principalMode}
                modes={catalog?.principalModes ?? []}
                onModeChange={(value) => form.setData('principal_mode', value)}
                position="top"
                active={principalMode === 'always'}
            />

            <section className="space-y-3">
                {routes.map((route, index) => (
                    <ActionCard
                        key={route.key || `new-${index}`}
                        index={index}
                        route={route}
                        count={routes.length}
                        target={targetMap[route.target_key]}
                        targets={targets}
                        catalog={catalog}
                        samplePayload={samplePayload}
                        sampleState={sampleRun[index]}
                        errors={errors}
                        conditionOpen={openCondition === index}
                        onToggleCondition={() => setOpenCondition(openCondition === index ? null : index)}
                        onChange={(patch) => updateRoute(index, patch)}
                        onRemove={() => removeRoute(index)}
                        onMove={(direction) => moveRoute(index, direction)}
                        onEditMapping={() => setEditing(index)}
                    />
                ))}

                <AddActionButton targets={targets} onAdd={addRoute} />
            </section>

            {principalMode === 'fallback' && (
                <PrincipalCard
                    target={principalTarget}
                    mode={principalMode}
                    modes={catalog?.principalModes ?? []}
                    onModeChange={(value) => form.setData('principal_mode', value)}
                    position="bottom"
                    active
                    sampleRuns={samplePayload && generalPasses !== false ? !anyConditionalMatched : null}
                />
            )}
        </div>
    );
}

function uniqueName(base, routes) {
    const names = new Set(routes.map((route) => route.name));
    if (!names.has(base)) {
        return base;
    }
    let suffix = 2;
    while (names.has(`${base} ${suffix}`)) {
        suffix += 1;
    }

    return `${base} ${suffix}`;
}

const TONES = {
    sky: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-200',
    gray: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
    indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200',
    violet: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200',
};

const BADGE_TONES = {
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-200 dark:ring-emerald-900',
    rose: 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-950/40 dark:text-rose-200 dark:ring-rose-900',
    gray: 'bg-gray-50 text-gray-500 ring-gray-200 dark:bg-gray-900 dark:text-gray-400 dark:ring-gray-700',
};

function FlowStep({ icon, tone, title, subtitle, badge = null, children = null }) {
    return (
        <div className="relative pl-12">
            <span className="absolute bottom-[-1rem] left-[1.2rem] top-10 w-px bg-gray-200 dark:bg-gray-800" aria-hidden />
            <span className={`absolute left-1 top-1 flex h-9 w-9 items-center justify-center rounded-xl ${TONES[tone]}`}>
                <Icon name={icon} />
            </span>
            <div className="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-950">
                <div className="flex flex-wrap items-center gap-2">
                    <h4 className="text-sm font-semibold text-gray-900 dark:text-white">{title}</h4>
                    {badge && <span className={`rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ${BADGE_TONES[badge.tone]}`}>{badge.label}</span>}
                </div>
                {subtitle && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{subtitle}</p>}
                {children && <div className="mt-3">{children}</div>}
            </div>
        </div>
    );
}

function PrincipalCard({ target, mode, modes, onModeChange, position, active, sampleRuns = null }) {
    const current = modes.find((option) => option.value === mode);

    if (position === 'top' && mode === 'fallback') {
        return (
            <FlowStep icon="crosshairs" tone="gray" title="Destino principal" subtitle="Configurado como “senão”: aparece no fim do fluxo.">
                <ModePicker modes={modes} mode={mode} onChange={onModeChange} />
            </FlowStep>
        );
    }

    return (
        <FlowStep
            icon={position === 'bottom' ? 'arrow-turn-down' : target?.icon ?? 'crosshairs'}
            tone={active ? 'indigo' : 'gray'}
            title={position === 'bottom' ? `Senão → ${target?.label ?? 'Destino principal'}` : `Destino principal · ${target?.label ?? '—'}`}
            subtitle={current?.description}
            badge={
                sampleRuns === null
                    ? null
                    : sampleRuns
                        ? { tone: 'emerald', label: 'roda com a amostra' }
                        : { tone: 'gray', label: 'não roda com a amostra' }
            }
        >
            {position === 'top' && <ModePicker modes={modes} mode={mode} onChange={onModeChange} />}
            {position === 'top' && mode === 'always' && (
                <p className="mt-2 text-[11px] text-gray-500 dark:text-gray-400">
                    De/para na aba <strong>Mapeamento</strong>. As ações abaixo podem usar o registro dele em campos como cliente ou produto.
                </p>
            )}
        </FlowStep>
    );
}

function ModePicker({ modes, mode, onChange }) {
    return (
        <div className="grid gap-2 sm:grid-cols-3">
            {modes.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    onClick={() => onChange(option.value)}
                    className={`rounded-xl border px-3 py-2 text-left transition ${
                        mode === option.value
                            ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-500/20 dark:bg-indigo-950/40'
                            : 'border-gray-200 hover:border-indigo-200 dark:border-gray-700'
                    }`}
                >
                    <span className="block text-xs font-semibold text-gray-800 dark:text-gray-100">{option.label}</span>
                </button>
            ))}
        </div>
    );
}

function ActionCard({ index, route, count, target, targets, catalog, samplePayload, sampleState, errors, conditionOpen, onToggleCondition, onChange, onRemove, onMove, onEditMapping }) {
    const coverage = target ? computeCoverage(target, route.mapping ?? EMPTY_MAPPING) : null;
    const rules = route.conditions?.rules ?? [];
    const prefix = `routes.${index}.`;
    const routeErrors = Object.keys(errors).filter((key) => key.startsWith(prefix));
    const operators = Object.fromEntries((catalog?.filterOperators ?? []).map((operator) => [operator.value, operator]));
    const disabled = route.enabled === false;
    const mappedCount = (route.mapping?.fields?.length ?? 0) + (route.mapping?.children?.length ?? 0);

    const sampleBadge = {
        runs: { tone: 'emerald', icon: 'circle-play', label: 'roda com a amostra' },
        no: { tone: 'gray', icon: 'circle-minus', label: 'não atende a amostra' },
        skipped: { tone: 'gray', icon: 'forward', label: 'não chega aqui' },
    }[sampleState];

    return (
        <div className="relative pl-12">
            <span className="absolute bottom-[-1rem] left-[1.2rem] top-10 w-px bg-gray-200 dark:bg-gray-800" aria-hidden />
            <span className={`absolute left-1 top-1 flex h-9 w-9 items-center justify-center rounded-xl text-sm font-bold ${disabled ? TONES.gray : TONES.violet}`}>
                {index + 1}
            </span>
            <article className={`rounded-2xl border bg-white transition dark:bg-gray-950 ${routeErrors.length ? 'border-rose-200 dark:border-rose-900' : 'border-gray-200 dark:border-gray-800'} ${disabled ? 'opacity-60' : ''}`}>
                <div className="flex flex-wrap items-center gap-3 p-4">
                    <div className="min-w-0 flex-1">
                        <input
                            value={route.name}
                            onChange={(event) => onChange({ name: event.target.value })}
                            className="w-full border-0 bg-transparent p-0 text-sm font-semibold text-gray-900 focus:ring-0 dark:text-white"
                            aria-label="Nome da ação"
                        />
                        <button type="button" onClick={onToggleCondition} className="mt-0.5 flex max-w-full items-center gap-1.5 truncate text-left text-xs text-gray-500 hover:text-indigo-600 dark:text-gray-400">
                            <Icon name="code-branch" className="text-violet-400" />
                            {rules.length === 0
                                ? 'Sempre (sem condição)'
                                : rules.map((rule, ruleIndex) => (
                                    <span key={ruleIndex} className="truncate">
                                        {ruleIndex > 0 && <strong className="mx-1 uppercase">{route.conditions.match === 'any' ? 'ou' : 'e'}</strong>}
                                        <code className="font-mono">{rule.path}</code> {operators[rule.operator]?.label ?? rule.operator} {operators[rule.operator]?.valueless ? '' : <strong>{rule.value}</strong>}
                                    </span>
                                ))}
                        </button>
                    </div>

                    {sampleBadge && (
                        <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ${BADGE_TONES[sampleBadge.tone]}`}>
                            <Icon name={sampleBadge.icon} />
                            {sampleBadge.label}
                        </span>
                    )}

                    <select
                        value={route.target_key}
                        onChange={(event) => onChange({ target_key: event.target.value, mapping: EMPTY_MAPPING })}
                        className="rounded-lg border border-gray-200 py-1.5 pl-2.5 pr-8 text-xs font-medium dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100"
                        aria-label="Destino da ação"
                    >
                        {groupTargets(targets).map(([group, items]) => (
                            <optgroup key={group} label={group}>
                                {items.map((item) => (
                                    <option key={item.key} value={item.key} disabled={item.allowed === false}>{item.label}</option>
                                ))}
                            </optgroup>
                        ))}
                    </select>

                    <button
                        type="button"
                        onClick={onEditMapping}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-indigo-500"
                    >
                        <Icon name="diagram-project" />
                        De/para
                        {coverage && (
                            <span className={`rounded px-1 text-[10px] ${coverage.done >= coverage.total ? 'bg-white/20' : 'bg-amber-300 text-amber-900'}`}>
                                {mappedCount === 0 ? 'vazio' : `${coverage.root.mapped}/${coverage.root.required}`}
                            </span>
                        )}
                    </button>

                    <div className="flex items-center gap-0.5">
                        <IconButton icon="arrow-up" title="Subir" onClick={() => onMove(-1)} disabled={index === 0} />
                        <IconButton icon="arrow-down" title="Descer" onClick={() => onMove(1)} disabled={index === count - 1} />
                        <IconButton icon={conditionOpen ? 'chevron-up' : 'gear'} title="Condição e opções" onClick={onToggleCondition} />
                        <IconButton icon="trash" title="Remover ação" onClick={onRemove} danger />
                    </div>
                </div>

                {routeErrors.length > 0 && !conditionOpen && (
                    <p className="px-4 pb-3 text-xs text-rose-600">{errors[routeErrors[0]]}</p>
                )}

                {conditionOpen && (
                    <div className="space-y-4 border-t border-gray-100 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-900/40">
                        <div>
                            <p className="mb-2 text-xs font-semibold text-gray-700 dark:text-gray-200">Executar esta ação quando…</p>
                            <ConditionBuilder
                                value={route.conditions}
                                onChange={(conditions) => onChange({ conditions })}
                                operators={catalog?.filterOperators ?? []}
                                matchModes={catalog?.matchModes ?? []}
                                samplePayload={samplePayload}
                                emptyText="Sem condição: esta ação roda em todo evento."
                                errors={errors}
                                errorPrefix={`${prefix}conditions.`}
                            />
                        </div>

                        <div className="grid gap-3 md:grid-cols-2">
                            <label className="block">
                                <span className="text-xs font-medium text-gray-700 dark:text-gray-200">Modo</span>
                                <select
                                    value={route.operation_mode ?? 'upsert'}
                                    onChange={(event) => onChange({ operation_mode: event.target.value })}
                                    className="mt-1 w-full rounded-lg border border-gray-200 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100"
                                >
                                    {(catalog?.operationModes ?? []).map((mode) => (
                                        <option key={mode.value} value={mode.value}>{mode.label}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                <span className="text-xs font-medium text-gray-700 dark:text-gray-200">Caminho do ID externo desta entidade</span>
                                <input
                                    value={route.external_id_path ?? ''}
                                    onChange={(event) => onChange({ external_id_path: event.target.value })}
                                    placeholder="$.customer.id"
                                    className={`mt-1 w-full rounded-lg border px-2.5 py-1.5 font-mono text-sm dark:bg-gray-900 dark:text-gray-100 ${errors[`${prefix}external_id_path`] ? 'border-rose-300' : 'border-gray-200 dark:border-gray-700'}`}
                                />
                                {errors[`${prefix}external_id_path`] && <span className="text-xs text-rose-600">{errors[`${prefix}external_id_path`]}</span>}
                            </label>
                        </div>

                        <div className="grid gap-3 md:grid-cols-2">
                            <ToggleSwitch
                                checked={Boolean(route.stop_after)}
                                onChange={(checked) => onChange({ stop_after: checked })}
                                label="Parar aqui se executar"
                                description="As ações seguintes não rodam (efeito de switch / senão-se)."
                            />
                            <ToggleSwitch
                                checked={route.enabled !== false}
                                onChange={(checked) => onChange({ enabled: checked })}
                                label="Ação ativa"
                                description="Desligada, é ignorada sem perder a configuração."
                            />
                        </div>
                        {route.key && (
                            <p className="text-[11px] text-gray-500">
                                Chave para outras ações: <code className="rounded bg-white px-1 font-mono dark:bg-gray-800">$actions.{route.key}.id</code>
                            </p>
                        )}
                    </div>
                )}
            </article>
            {route.stop_after && !disabled && (
                <p className="ml-1 mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-amber-700 dark:text-amber-300">
                    <Icon name="hand" />
                    Se esta ação rodar, as seguintes são puladas
                </p>
            )}
        </div>
    );
}

function IconButton({ icon, title, onClick, disabled = false, danger = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            title={title}
            className={`rounded-md p-1.5 text-xs transition disabled:cursor-not-allowed disabled:opacity-30 ${danger ? 'text-gray-400 hover:bg-rose-50 hover:text-rose-600' : 'text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800'}`}
        >
            <Icon name={icon} />
        </button>
    );
}

function AddActionButton({ targets, onAdd }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="relative pl-12">
            <button
                type="button"
                onClick={() => setOpen((current) => !current)}
                className="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-violet-200 px-4 py-3 text-sm font-medium text-violet-700 transition hover:border-violet-400 hover:bg-violet-50 dark:border-violet-900 dark:text-violet-200 dark:hover:bg-violet-950/30"
            >
                <Icon name="plus" />
                Adicionar ação condicional
            </button>
            {open && (
                <div className="mt-2 grid gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-lg dark:border-gray-700 dark:bg-gray-900 sm:grid-cols-2 lg:grid-cols-3">
                    {groupTargets(targets).map(([group, items]) => (
                        <div key={group}>
                            <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400">{group}</p>
                            <div className="space-y-1">
                                {items.map((target) => (
                                    <button
                                        key={target.key}
                                        type="button"
                                        disabled={target.allowed === false}
                                        onClick={() => { onAdd(target.key); setOpen(false); }}
                                        className="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm text-gray-700 hover:bg-violet-50 disabled:opacity-40 dark:text-gray-200 dark:hover:bg-violet-950/40"
                                    >
                                        <Icon name={target.icon} className="w-4 text-violet-500" />
                                        {target.label}
                                    </button>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
