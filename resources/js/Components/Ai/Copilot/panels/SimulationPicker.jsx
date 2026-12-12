import Icon from '@/Components/Icon';

export default function SimulationPicker({ options, onPick, disabled }) {
    const simulations = options?.simulations ?? [];

    if (simulations.length === 0) {
        return <p className="px-3 py-4 text-center text-xs text-gray-500">Nenhuma simulação se aplica a este contexto.</p>;
    }

    return (
        <ul className="space-y-0.5 p-1.5">
            {simulations.map((simulation) => (
                <li key={simulation.key}>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() => onPick({ simulation_key: simulation.key })}
                        className="group flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-amber-50 focus:bg-amber-50 focus:outline-none disabled:opacity-50 dark:hover:bg-amber-950/30 dark:focus:bg-amber-950/30"
                    >
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300">
                            <Icon name="sliders" className="text-xs" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-medium text-gray-900 dark:text-gray-100">{simulation.label}</span>
                            {simulation.description && <span className="block truncate text-xs text-gray-500">{simulation.description}</span>}
                        </span>
                        <Icon name="chevron-right" className="text-[10px] text-gray-300 group-hover:text-amber-600" />
                    </button>
                </li>
            ))}
        </ul>
    );
}
