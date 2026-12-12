import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { createPortal } from 'react-dom';

export default function FiscalRejectionAgentPicker({
    open,
    catalog = [],
    suggested = [],
    selectedKey = 'fiscal-nfe-rejection',
    onSelect,
    onConfirm,
    onCancel,
    loading = false,
}) {
    if (! open) {
        return null;
    }

    const suggestedKeys = new Set(suggested.map((row) => row.key));
    const ordered = [
        ...catalog.filter((row) => row.key === 'fiscal-nfe-rejection'),
        ...catalog.filter((row) => row.key !== 'fiscal-nfe-rejection' && suggestedKeys.has(row.key)),
        ...catalog.filter((row) => row.key !== 'fiscal-nfe-rejection' && ! suggestedKeys.has(row.key)),
    ];

    return createPortal(
        <div className="fixed inset-0 z-[70] flex items-center justify-center bg-gray-900/50 p-4">
            <div
                className="w-full max-w-lg rounded-xl border border-gray-200 bg-white p-5 shadow-xl dark:border-gray-700 dark:bg-gray-900"
                role="dialog"
                aria-modal="true"
                aria-labelledby="fiscal-rejection-agent-picker-title"
            >
                <h2 id="fiscal-rejection-agent-picker-title" className="text-lg font-semibold text-gray-900 dark:text-gray-100">
                    Assistente IA — rejeição NF-e
                </h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    Escolha o agente. O analista de rejeição é recomendado para diagnóstico completo.
                </p>

                <ul className="mt-4 max-h-72 space-y-2 overflow-y-auto">
                    {ordered.map((row) => {
                        const isSelected = row.key === selectedKey;
                        const suggestion = suggested.find((item) => item.key === row.key);

                        return (
                            <li key={row.key}>
                                <button
                                    type="button"
                                    onClick={() => onSelect?.(row.key)}
                                    className={`w-full rounded-lg border px-3 py-2 text-left text-sm transition ${
                                        isSelected
                                            ? 'border-indigo-500 bg-indigo-50 dark:border-indigo-400 dark:bg-indigo-950/40'
                                            : 'border-gray-200 hover:border-gray-300 dark:border-gray-700 dark:hover:border-gray-600'
                                    }`}
                                >
                                    <span className="font-medium text-gray-900 dark:text-gray-100">{row.label}</span>
                                    {row.key === 'fiscal-nfe-rejection' && (
                                        <span className="ms-2 text-xs text-indigo-600 dark:text-indigo-300">Recomendado</span>
                                    )}
                                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                        {suggestion?.reason ?? row.description}
                                    </p>
                                </button>
                            </li>
                        );
                    })}
                </ul>

                <div className="mt-5 flex justify-end gap-2">
                    <SecondaryButton type="button" onClick={onCancel} disabled={loading}>
                        Cancelar
                    </SecondaryButton>
                    <PrimaryButton type="button" onClick={onConfirm} disabled={loading}>
                        Continuar
                    </PrimaryButton>
                </div>
            </div>
        </div>,
        document.body,
    );
}
