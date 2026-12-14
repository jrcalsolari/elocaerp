import ColorInput, { normalizeHexColor } from '@/Components/Form/ColorInput';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormModalTabBar from '@/Components/Form/FormModalTabBar';
import Select from '@/Components/Form/Select';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import Icon from '@/Components/Icon';
import IconPicker from '@/Components/Status/IconPicker';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import StatusSituationFlow from '@/Pages/Settings/Statuses/Partials/StatusSituationFlow';
import StatusSituationUsage from '@/Pages/Settings/Statuses/Partials/StatusSituationUsage';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { getFieldError } from '@/utils/formErrors';
import { isHexColor } from '@/utils/statusTones';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

export const CATEGORY_META = {
    todo: { label: 'A fazer', hint: 'Ainda não começou', icon: 'circle-dot', color: '#6B7280' },
    in_progress: { label: 'Em andamento', hint: 'Está sendo trabalhado', icon: 'spinner', color: '#2563EB' },
    done: { label: 'Concluído', hint: 'Terminou com sucesso', icon: 'circle-check', color: '#16A34A' },
    cancelled: { label: 'Cancelado', hint: 'Não vai seguir', icon: 'circle-xmark', color: '#DC2626' },
};

const CATEGORY_ORDER = ['todo', 'in_progress', 'done', 'cancelled'];

const QUICK_COLORS = ['#6B7280', '#3B82F6', '#6366F1', '#8B5CF6', '#EC4899', '#EF4444', '#F97316', '#F59E0B', '#22C55E', '#14B8A6'];

/** Comportamentos que não precisam aparecer: o sistema decide sozinho. */
const HIDDEN_BEHAVIORS = ['show_in_kanban'];

function slugify(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 40);
}

function fromRecord(record, entityType, module) {
    const initialBase = module?.bases?.find((item) => item.is_initial) ?? module?.bases?.[0];

    return {
        entity_type: record?.entity_type ?? entityType ?? '',
        base_status: record?.base_status ?? initialBase?.key ?? '',
        key: record?.key ?? '',
        label: record?.label ?? '',
        description: record?.description ?? '',
        color: record?.color ? (isHexColor(record.color) ? record.color : normalizeHexColor(record.color)) : '',
        icon: record?.icon ?? null,
        is_active: record?.is_active ?? true,
        is_initial: record?.is_initial ?? false,
        behaviors: record?.behaviors ?? {},
    };
}

/** Frase simples com o que o sistema faz nesta situação. */
function effectSentence(base) {
    const effects = (base?.capabilities ?? []).map((capability) => capability.label.toLowerCase());

    if (effects.length === 0) {
        return 'Sem efeito automático no estoque ou no financeiro.';
    }

    const last = effects.pop();

    return `${effects.length ? `${effects.join(', ')} e ` : ''}${last}.`.replace(/^./, (char) => char.toUpperCase());
}

function CategoryPicker({ value, onChange, available, disabled }) {
    return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="Etapa">
            {CATEGORY_ORDER.filter((category) => available.includes(category)).map((category) => {
                const meta = CATEGORY_META[category];
                const selected = value === category;

                return (
                    <button
                        key={category}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        disabled={disabled && !selected}
                        onClick={() => onChange(category)}
                        className={`flex flex-col items-start gap-1 rounded-xl border p-3 text-left transition focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-40 ${
                            selected
                                ? 'border-indigo-500 bg-indigo-50 dark:border-indigo-400 dark:bg-indigo-950/40'
                                : 'border-gray-200 bg-white hover:border-indigo-300 dark:border-gray-700 dark:bg-gray-900'
                        }`}
                    >
                        <span className="flex items-center gap-1.5 text-sm font-semibold text-gray-800 dark:text-gray-100">
                            <Icon name={meta.icon} style={{ color: meta.color }} />
                            {meta.label}
                        </span>
                        <span className="text-xs text-gray-500 dark:text-gray-400">{meta.hint}</span>
                    </button>
                );
            })}
        </div>
    );
}

function ColorPicker({ value, onChange, error }) {
    const [custom, setCustom] = useState(false);
    const current = (value || '').toUpperCase();

    return (
        <div>
            <div className="flex flex-wrap items-center gap-2">
                {QUICK_COLORS.map((color) => (
                    <button
                        key={color}
                        type="button"
                        aria-label={`Cor ${color}`}
                        aria-pressed={current === color}
                        onClick={() => onChange(color)}
                        className={`h-8 w-8 rounded-full border-2 transition ${
                            current === color ? 'border-gray-900 ring-2 ring-indigo-500/40 dark:border-white' : 'border-white shadow-sm ring-1 ring-gray-200 hover:scale-110 dark:border-gray-800 dark:ring-gray-600'
                        }`}
                        style={{ backgroundColor: color }}
                    />
                ))}
                <button
                    type="button"
                    onClick={() => setCustom((open) => !open)}
                    className="inline-flex h-8 items-center gap-1.5 rounded-full border border-dashed border-gray-300 px-3 text-xs text-gray-600 hover:border-indigo-400 hover:text-indigo-600 dark:border-gray-600 dark:text-gray-300"
                >
                    <Icon name="palette" /> Outra cor
                </button>
            </div>
            {custom && (
                <ColorInput className="mt-3 max-w-sm" value={value || '#6B7280'} onChange={onChange} hasError={Boolean(error)} presets={[]} />
            )}
        </div>
    );
}

/** Painel lateral: como a situação vai aparecer e o que ela faz. */
function PreviewAside({ label, color, icon, base, moduleLabel, category }) {
    const name = label?.trim() || 'Nova situação';
    const meta = CATEGORY_META[category];

    return (
        <aside className="space-y-4 self-start lg:sticky lg:top-4">
            <div className="rounded-2xl border border-gray-200 bg-gradient-to-br from-gray-50 to-white p-5 dark:border-gray-700 dark:from-gray-900 dark:to-gray-950">
                <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">Vai aparecer assim</p>
                <div className="mt-4 space-y-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <StatusBadge label={name} color={color} icon={icon} />
                        <StatusBadge label={name} color={color} icon={icon} size="lg" />
                    </div>
                    <div className="overflow-hidden rounded-lg border border-gray-200 border-l-[3px] bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900" style={{ borderLeftColor: color }}>
                        <div className="space-y-1.5 p-3">
                            <p className="text-xs font-semibold text-gray-800 dark:text-gray-100">{moduleLabel ?? 'Registro'} nº 1024</p>
                            <p className="text-[0.7rem] text-gray-500">Cliente exemplo · R$ 1.250,00</p>
                            <StatusBadge label={name} color={color} icon={icon} />
                        </div>
                    </div>
                    <div className="dark rounded-lg bg-gray-900 px-3 py-2.5">
                        <span className="mr-2 text-[0.7rem] text-gray-400">Tema escuro</span>
                        <StatusBadge label={name} color={color} icon={icon} />
                    </div>
                </div>
            </div>

            {base && (
                <div className="rounded-2xl border border-gray-200 p-5 text-sm dark:border-gray-700">
                    <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">O que ela faz</p>
                    {meta && (
                        <p className="mt-3 flex items-center gap-1.5 font-medium text-gray-800 dark:text-gray-100">
                            <Icon name={meta.icon} style={{ color: meta.color }} /> {meta.label}
                        </p>
                    )}
                    <p className="mt-1 text-gray-600 dark:text-gray-300">{effectSentence(base)}</p>
                    {base.system_only && <p className="mt-1 text-xs text-gray-500">O registro chega aqui sozinho, por uma ação do sistema.</p>}
                </div>
            )}
        </aside>
    );
}

/** Bloco com título da aba Opções. */
function OptionGroup({ icon, title, description, children }) {
    return (
        <section className="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
            <header className="mb-4 flex items-start gap-3">
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300">
                    <Icon name={icon} />
                </span>
                <div>
                    <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{title}</h3>
                    {description && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{description}</p>}
                </div>
            </header>
            <div className="space-y-4">{children}</div>
        </section>
    );
}

/** Opção liga/desliga em um cartão próprio. */
function OptionToggle({ label, description, checked, onChange, disabled = false }) {
    return (
        <div className={`rounded-xl border p-4 transition ${checked ? 'border-indigo-200 bg-indigo-50/40 dark:border-indigo-900 dark:bg-indigo-950/20' : 'border-gray-200 dark:border-gray-700'}`}>
            <ToggleSwitch label={label} description={description} checked={Boolean(checked)} onChange={onChange} disabled={disabled} />
        </div>
    );
}

/** Aba Opções: extras em linguagem simples, agrupados por assunto. */
function OptionsTab({ form, module, base, record, roleOptions, onKeyEdited }) {
    const locked = base?.locked_behaviors ?? {};
    const available = (key) => base?.behavior_keys?.includes(key)
        && !HIDDEN_BEHAVIORS.includes(key)
        && !Object.prototype.hasOwnProperty.call(locked, key);
    const behavior = (key) => (available(key) ? (module?.behaviors ?? []).find((item) => item.key === key) : null);
    const valueOf = (item) => form.data.behaviors?.[item.key] ?? item.default;
    const setBehavior = (key, value) => form.setData('behaviors', { ...(form.data.behaviors ?? {}), [key]: value });
    const isEdit = Boolean(record?.id);

    const blocksEditing = behavior('blocks_editing');
    const requiresComment = behavior('requires_comment');
    const notifyRoles = behavior('notify_roles');
    const slaHours = behavior('sla_hours');
    const showInListing = behavior('show_in_listing');
    const extra = (module?.behaviors ?? []).filter((item) => available(item.key)
        && !['blocks_editing', 'requires_comment', 'notify_roles', 'sla_hours', 'show_in_listing'].includes(item.key)
        && item.type === 'bool');
    const lockOn = blocksEditing && (record?.records_count ?? 0) > 0 && valueOf(blocksEditing) && !record?.behaviors?.blocks_editing;
    const selectedRoles = notifyRoles ? (valueOf(notifyRoles) ?? []) : [];

    return (
        <div className="space-y-6">
            <OptionGroup icon="toggle-on" title="Uso" description="Quando esta situação é usada.">
                <div className="grid gap-3 lg:grid-cols-2">
                    <OptionToggle
                        label="Novos registros começam nesta situação"
                        description="Vira a situação inicial do módulo."
                        checked={form.data.is_initial}
                        disabled={record?.is_initial || base?.is_terminal || base?.system_only}
                        onChange={(checked) => form.setData('is_initial', checked)}
                    />
                    <OptionToggle
                        label="Disponível para uso"
                        description="Desligue para esconder sem perder o histórico."
                        checked={form.data.is_active}
                        disabled={record?.is_initial}
                        onChange={(checked) => form.setData('is_active', checked)}
                    />
                </div>
            </OptionGroup>

            {(blocksEditing || requiresComment || extra.length > 0) && (
                <OptionGroup icon="shield-halved" title="Regras" description="O que vale enquanto o registro está aqui.">
                    <div className="grid gap-3 lg:grid-cols-2">
                        {blocksEditing && (
                            <OptionToggle label={blocksEditing.label} description={blocksEditing.description} checked={valueOf(blocksEditing)} onChange={(checked) => setBehavior('blocks_editing', checked)} />
                        )}
                        {requiresComment && (
                            <OptionToggle label={requiresComment.label} description={requiresComment.description} checked={valueOf(requiresComment)} onChange={(checked) => setBehavior('requires_comment', checked)} />
                        )}
                        {extra.map((item) => (
                            <OptionToggle key={item.key} label={item.label} description={item.description} checked={valueOf(item)} onChange={(checked) => setBehavior(item.key, checked)} />
                        ))}
                    </div>
                    {lockOn && (
                        <p className="flex items-center gap-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                            <Icon name="triangle-exclamation" />
                            {record.records_count} registro(s) estão nesta situação e ficarão travados para edição.
                        </p>
                    )}
                </OptionGroup>
            )}

            {(notifyRoles || slaHours) && (
                <OptionGroup icon="bell" title="Avisos" description="Quem fica sabendo e quando.">
                    {notifyRoles && (
                        <div>
                            <p className="text-sm font-medium text-gray-800 dark:text-gray-100">{notifyRoles.label}</p>
                            <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{notifyRoles.description}</p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                {roleOptions.length === 0 && <span className="text-xs text-gray-500">Nenhum perfil cadastrado.</span>}
                                {roleOptions.map((role) => {
                                    const on = selectedRoles.includes(role.value);

                                    return (
                                        <button
                                            key={role.value}
                                            type="button"
                                            aria-pressed={on}
                                            onClick={() => setBehavior('notify_roles', on ? selectedRoles.filter((item) => item !== role.value) : [...selectedRoles, role.value])}
                                            className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition ${on ? 'border-indigo-500 bg-indigo-600 text-white' : 'border-gray-300 text-gray-600 hover:border-indigo-300 dark:border-gray-600 dark:text-gray-300'}`}
                                        >
                                            {on && <Icon name="check" className="text-[0.65rem]" />}
                                            {role.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    {notifyRoles && slaHours && <hr className="border-gray-100 dark:border-gray-800" />}
                    {slaHours && (
                        <FormField span={12} label={slaHours.label} hint={slaHours.description} error={getFieldError(form.errors, 'behaviors.sla_hours')}>
                            <div className="flex items-center gap-2">
                                <div className="w-32 shrink-0">
                                    <TextInput
                                        type="number"
                                        min={slaHours.min ?? undefined}
                                        max={slaHours.max ?? undefined}
                                        className="block w-full"
                                        placeholder="—"
                                        value={valueOf(slaHours) ?? ''}
                                        onChange={(event) => setBehavior('sla_hours', event.target.value === '' ? null : Number(event.target.value))}
                                    />
                                </div>
                                <span className="text-sm text-gray-500">horas</span>
                            </div>
                        </FormField>
                    )}
                </OptionGroup>
            )}

            <OptionGroup icon="eye" title="Exibição" description="Como a situação aparece nas telas.">
                {showInListing && (
                    <OptionToggle label={showInListing.label} description={showInListing.description} checked={valueOf(showInListing)} onChange={(checked) => setBehavior('show_in_listing', checked)} />
                )}
                <div className="grid gap-4 lg:grid-cols-2">
                    <FormField span={12} label="Ícone" hint="Opcional. Aparece ao lado do nome.">
                        <IconPicker value={form.data.icon} onChange={(icon) => form.setData('icon', icon)} color={form.data.color || base?.color} />
                    </FormField>
                    <FormField span={12} label="Descrição" hint="Aparece ao passar o mouse sobre a situação." error={getFieldError(form.errors, 'description')}>
                        <TextInput className="block w-full" maxLength={500} value={form.data.description ?? ''} onChange={(event) => form.setData('description', event.target.value)} />
                    </FormField>
                </div>
                {!isEdit && (
                    <FormField span={12} label="Código" hint="Gerado a partir do nome; usado em integrações." error={getFieldError(form.errors, 'key')}>
                        <TextInput className="block w-full max-w-sm font-mono text-sm" value={form.data.key} onChange={(event) => {
                            onKeyEdited?.();
                            form.setData('key', slugify(event.target.value));
                        }} />
                    </FormField>
                )}
            </OptionGroup>
        </div>
    );
}

export default function StatusForm({
    entityTypes = [],
    statusModules = [],
    record = null,
    workflow = null,
    usage = null,
    siblings = [],
    roleOptions = [],
    defaultEntityType = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);
    const initialEntity = record?.entity_type ?? defaultEntityType ?? entityTypes.find((type) => statusModules.find((module) => module.entity_type === type.value)?.allows_custom !== false)?.value ?? '';
    const modulesByType = useMemo(() => Object.fromEntries(statusModules.map((module) => [module.entity_type, module])), [statusModules]);
    const form = useForm(fromRecord(record, initialEntity, modulesByType[initialEntity]));
    const [keyTouched, setKeyTouched] = useState(isEdit);
    const [tab, setTab] = useState('general');
    const module = modulesByType[form.data.entity_type] ?? null;
    const bases = module?.bases ?? [];
    const base = bases.find((item) => item.key === form.data.base_status) ?? null;
    const category = base?.category ?? null;
    const basesInCategory = bases.filter((item) => item.category === category);
    const availableCategories = [...new Set(bases.map((item) => item.category))];

    const baseLocked = isEdit && (record?.is_system || ((record?.records_count ?? 0) > 0 && !record?.needs_review));

    useEffect(() => {
        form.setData(fromRecord(record, initialEntity, modulesByType[initialEntity]));
        form.clearErrors();
        setKeyTouched(isEdit);
        setTab('general');
    }, [record?.id]);

    const hasError = (prefixes) => Object.keys(form.errors ?? {}).some((key) => prefixes.some((prefix) => key === prefix || key.startsWith(`${prefix}.`)));
    const tabs = [
        { id: 'general', label: 'Geral', icon: 'pen', error: hasError(['label', 'entity_type', 'base_status', 'color']) },
        { id: 'options', label: 'Opções', icon: 'sliders', error: hasError(['behaviors', 'icon', 'description', 'key']) },
        ...(isEdit && workflow ? [{ id: 'flow', label: 'Fluxo', icon: 'diagram-project', error: false }] : []),
        ...(isEdit ? [{ id: 'usage', label: 'Uso', icon: 'chart-simple', error: false }] : []),
    ];

    const pickBase = (candidates) => candidates.find((item) => !item.system_only) ?? candidates[0];

    const changeModule = (entityType) => {
        const next = modulesByType[entityType];
        const nextBase = next?.bases?.find((item) => item.is_initial) ?? next?.bases?.[0];
        form.setData((data) => ({ ...data, entity_type: entityType, base_status: nextBase?.key ?? '', behaviors: {} }));
    };

    const changeCategory = (nextCategory) => {
        const nextBase = pickBase(bases.filter((item) => item.category === nextCategory));
        form.setData((data) => ({ ...data, base_status: nextBase?.key ?? '' }));
    };

    const submit = (event) => {
        event?.preventDefault();

        form.transform((data) => ({
            ...data,
            key: isEdit ? undefined : (data.key || undefined),
            base_status: baseLocked ? undefined : data.base_status,
            color: data.color || base?.color || null,
        }));

        const options = { preserveScroll: true, onSuccess: () => onSuccess?.() };

        if (isEdit) {
            form.put(route('settings.statuses.update', record.id), options);

            return;
        }

        form.post(route('settings.statuses.store'), options);
    };

    const creatableTypes = entityTypes.filter((type) => isEdit || modulesByType[type.value]?.allows_custom !== false);
    const previewColor = form.data.color || base?.color || '#6B7280';

    return (
        <form
            id="status-form"
            onSubmit={submit}
            onKeyDown={(event) => {
                if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
                    submit(event);
                }
            }}
            className="space-y-6"
        >
            <FormModalTabBar>
                <nav className="-mb-px flex gap-1 overflow-x-auto" role="tablist">
                    {tabs.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            role="tab"
                            aria-selected={tab === item.id}
                            onClick={() => setTab(item.id)}
                            className={`inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition ${
                                tab === item.id ? 'border-indigo-500 text-indigo-700 dark:text-indigo-300' : 'border-transparent text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'
                            }`}
                        >
                            <Icon name={item.icon} />
                            {item.label}
                            {item.error && <span className="h-2 w-2 rounded-full bg-red-500" aria-label="Contém erros" />}
                        </button>
                    ))}
                </nav>
            </FormModalTabBar>

            <div className="grid gap-8 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <div className="min-w-0 space-y-6">
            {tab === 'general' && (<>
            {record?.needs_review && (
                <p className="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                    <Icon name="circle-exclamation" />
                    Confirme em que etapa esta situação fica e salve.
                </p>
            )}

            <div className="grid gap-4 sm:grid-cols-2">
                <FormField span={12} label="Nome" required error={getFieldError(form.errors, 'label')}>
                    <TextInput
                        autoFocus
                        className="block w-full"
                        maxLength={100}
                        placeholder="Ex.: Aguardando pagamento"
                        value={form.data.label}
                        onChange={(event) => {
                            const label = event.target.value;
                            form.setData((data) => ({ ...data, label, key: keyTouched ? data.key : slugify(label) }));
                        }}
                        hasError={Boolean(getFieldError(form.errors, 'label'))}
                    />
                </FormField>
                <FormField span={12} label="Usada em" required error={getFieldError(form.errors, 'entity_type')}>
                    {isEdit ? (
                        <p className="flex h-11 items-center text-sm text-gray-700 dark:text-gray-200">{module?.label ?? record.entity_type}</p>
                    ) : (
                        <Select className="block w-full" value={form.data.entity_type} onChange={(event) => changeModule(event.target.value)}>
                            {creatableTypes.map((type) => (
                                <option key={type.value} value={type.value}>{type.label}</option>
                            ))}
                        </Select>
                    )}
                </FormField>
            </div>

            <FormField span={12} label="Em que etapa ela fica?" required error={getFieldError(form.errors, 'base_status')}>
                <CategoryPicker value={category} onChange={changeCategory} available={availableCategories} disabled={baseLocked} />

                {base && (
                    <div className="mt-3 rounded-lg bg-gray-50 px-3 py-2.5 text-sm text-gray-600 dark:bg-gray-900 dark:text-gray-300">
                        {basesInCategory.length > 1 && !baseLocked ? (
                            <label className="flex flex-wrap items-center gap-2">
                                <span>Para o sistema, equivale a</span>
                                <Select className="w-auto py-1 text-sm" value={form.data.base_status} onChange={(event) => form.setData('base_status', event.target.value)}>
                                    {basesInCategory.map((item) => (
                                        <option key={item.key} value={item.key}>{item.label}{item.system_only ? ' (automático)' : ''}</option>
                                    ))}
                                </Select>
                            </label>
                        ) : (
                            <p>Para o sistema, equivale a <strong className="text-gray-800 dark:text-gray-100">{base.label}</strong>.</p>
                        )}
                        {base.description && <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{base.description}</p>}
                        {baseLocked && (
                            <p className="mt-1 text-xs text-gray-500"><Icon name="lock" className="mr-1" />
                                {record?.is_system ? 'Situação padrão do sistema: a etapa não muda.' : 'Já existem registros nesta situação: a etapa não muda.'}
                            </p>
                        )}
                    </div>
                )}
            </FormField>

            <FormField span={12} label="Cor" error={getFieldError(form.errors, 'color')}>
                <ColorPicker value={form.data.color} onChange={(color) => form.setData('color', color)} error={getFieldError(form.errors, 'color')} />
            </FormField>

            </>)}

            {tab === 'options' && <OptionsTab form={form} module={module} base={base} record={record} roleOptions={roleOptions} onKeyEdited={() => setKeyTouched(true)} />}

            {tab === 'flow' && isEdit && workflow && (
                <StatusSituationFlow
                    workflow={workflow}
                    situationId={record.id}
                    onSaved={() => reloadModalProps({ _modal: 'edit', _record: record.id }, ['modalProps'])}
                />
            )}

            {tab === 'usage' && isEdit && (
                <StatusSituationUsage record={record} usage={usage} siblings={siblings} onDeleted={onSuccess} />
            )}
            </div>

            <PreviewAside
                label={form.data.label}
                color={previewColor}
                icon={form.data.icon}
                base={base}
                moduleLabel={module?.label}
                category={category}
            />
            </div>

            <FormActions formId="status-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
