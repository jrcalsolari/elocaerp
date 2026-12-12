import Icon from '@/Components/Icon';
import { groupTargets } from '@/utils/inboundMapping';

/**
 * Destinos curados em cards, agrupados (Cadastros, Comercial, Financeiro…). Destinos sem permissão ficam desabilitados.
 */
export default function TargetPicker({ targets, value, onChange, compact = false }) {
    return (
        <div className="space-y-3">
            {groupTargets(targets).map(([group, items]) => (
                <div key={group}>
                    <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400">{group}</p>
                    <div className={`grid gap-2 ${compact ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5' : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4'}`}>
                        {items.map((target) => {
                            const active = value === target.key;

                            return (
                                <button
                                    key={target.key}
                                    type="button"
                                    disabled={target.allowed === false}
                                    onClick={() => onChange(target.key)}
                                    title={target.allowed === false ? 'Sem permissão para este destino' : target.description}
                                    className={`group flex items-center gap-2.5 rounded-xl border px-3 py-2 text-left transition disabled:cursor-not-allowed disabled:opacity-40 ${
                                        active
                                            ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-500/20 dark:bg-indigo-950/40'
                                            : 'border-gray-200 bg-white hover:border-indigo-200 hover:shadow-sm dark:border-gray-700 dark:bg-gray-900'
                                    }`}
                                >
                                    <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${active ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-500 group-hover:text-indigo-600 dark:bg-gray-800'}`}>
                                        <Icon name={target.icon} />
                                    </span>
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{target.label}</span>
                                        {!compact && target.description && <span className="block truncate text-[11px] text-gray-500">{target.description}</span>}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}
