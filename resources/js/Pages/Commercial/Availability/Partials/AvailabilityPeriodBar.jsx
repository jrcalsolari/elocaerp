import CompactFormModal from '@/Components/CompactFormModal';
import { addCalendarDays, toCalendarDateInput } from '@/utils/datetime';
import FormModalFooter from '@/Components/Form/FormModalFooter';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { useEffect, useState } from 'react';

const presets = [
    { key: '7', label: '7 dias', days: 7 },
    { key: '14', label: '14 dias', days: 14 },
    { key: '30', label: '30 dias', days: 30 },
];

function formatRange(start, end) {
    if (!start || !end) {
        return null;
    }

    const from = new Date(`${start}T12:00:00`).toLocaleDateString('pt-BR');
    const to = new Date(`${end}T12:00:00`).toLocaleDateString('pt-BR');

    return `${from} – ${to}`;
}

function daysBetween(start, end) {
    if (!start || !end) {
        return null;
    }

    const from = new Date(`${start}T12:00:00`);
    const to = new Date(`${end}T12:00:00`);

    return Math.round((to - from) / 86400000) + 1;
}

const inputClass = 'rounded-md border-gray-300 py-1.5 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100';

export default function AvailabilityPeriodBar({
    startDate,
    endDate,
    rentStart,
    rentEnd,
    showConsultedPeriod = true,
    onConsultedPeriod,
    onConsultedStart,
    onConsultedEnd,
    onApplyRental,
    onClearRental,
}) {
    const [open, setOpen] = useState(false);
    const [draftStart, setDraftStart] = useState(rentStart || startDate || toCalendarDateInput());
    const [draftEnd, setDraftEnd] = useState(rentEnd || endDate || addCalendarDays(new Date(), 6));

    useEffect(() => {
        if (open) {
            setDraftStart(rentStart || startDate || toCalendarDateInput());
            setDraftEnd(rentEnd || endDate || addCalendarDays(new Date(), 6));
        }
    }, [open, rentStart, rentEnd, startDate, endDate]);

    const draftInvalid = Boolean(draftStart && draftEnd && draftEnd < draftStart);
    const [consultedError, setConsultedError] = useState('');
    const consultedDays = daysBetween(startDate, endDate);
    const activeConsulted = presets.find((preset) => preset.days === consultedDays)?.key ?? null;
    const rentalLabel = formatRange(rentStart, rentEnd);

    const applyDraftPreset = (days) => {
        const start = toCalendarDateInput();
        setDraftStart(start);
        setDraftEnd(addCalendarDays(start, days - 1));
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            {showConsultedPeriod && (
            <span className="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                Período consultado
            </span>
            )}
            {showConsultedPeriod && presets.map((preset) => (
                <button
                    key={preset.key}
                    type="button"
                    onClick={() => onConsultedPeriod(preset.days)}
                    className={`rounded-full border px-3 py-1 text-xs font-medium transition ${
                        activeConsulted === preset.key
                            ? 'border-indigo-300 bg-indigo-50 text-indigo-700 dark:border-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300'
                            : 'border-gray-200 bg-white text-gray-700 hover:border-indigo-300 hover:text-indigo-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:border-indigo-700 dark:hover:text-indigo-300'
                    }`}
                >
                    {preset.label}
                </button>
            ))}
            {showConsultedPeriod && (
                <>
                    <input
                        type="date"
                        value={startDate ?? ''}
                        onChange={(event) => {
                            const value = event.target.value;

                            if (value && endDate && value > endDate) {
                                setConsultedError('O início não pode ser depois do fim do período consultado.');
                                return;
                            }

                            setConsultedError('');
                            onConsultedStart(value);
                        }}
                        className="rounded-md border-gray-300 py-1 text-xs shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                        aria-label="Início do período consultado"
                    />
                    <input
                        type="date"
                        value={endDate ?? ''}
                        onChange={(event) => {
                            const value = event.target.value;

                            if (value && startDate && value < startDate) {
                                setConsultedError('O fim deve ser igual ou posterior ao início do período consultado.');
                                return;
                            }

                            setConsultedError('');
                            onConsultedEnd(value);
                        }}
                        className="rounded-md border-gray-300 py-1 text-xs shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                        aria-label="Fim do período consultado"
                    />
                    {consultedError ? (
                        <span role="alert" className="text-xs font-medium text-rose-600 dark:text-rose-400">
                            {consultedError}
                        </span>
                    ) : null}
                </>
            )}

            <SecondaryButton type="button" icon="calendar" onClick={() => setOpen(true)}>
                {rentalLabel ? `Locação ${rentalLabel}` : 'Período da locação'}
            </SecondaryButton>

            {open && (
                <CompactFormModal
                    title="Período da locação"
                    subtitle="Informe o intervalo que deseja locar. Os dias entram em evidência na listagem e no calendário."
                    icon="calendar"
                    maxWidth="md"
                    onClose={() => setOpen(false)}
                    tourOverlay="create"
                >
                    <div className="space-y-3">
                        <div className="flex flex-wrap gap-2">
                            {presets.map((preset) => (
                                <button
                                    key={preset.key}
                                    type="button"
                                    onClick={() => applyDraftPreset(preset.days)}
                                    className="rounded-full border border-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:border-indigo-300 hover:text-indigo-700 dark:border-gray-700 dark:text-gray-200"
                                >
                                    {preset.label}
                                </button>
                            ))}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="block text-sm">
                                <span className="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Início</span>
                                <input
                                    type="date"
                                    value={draftStart}
                                    onChange={(event) => setDraftStart(event.target.value)}
                                    className={`w-full ${inputClass}`}
                                />
                            </label>
                            <label className="block text-sm">
                                <span className="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Fim</span>
                                <input
                                    type="date"
                                    value={draftEnd}
                                    onChange={(event) => setDraftEnd(event.target.value)}
                                    className={`w-full ${inputClass}`}
                                />
                            </label>
                        </div>
                        {draftInvalid ? (
                            <p role="alert" className="text-sm text-rose-600 dark:text-rose-400">
                                O fim da locação deve ser igual ou posterior ao início.
                            </p>
                        ) : null}
                    </div>
                    <FormModalFooter>
                        <div className="flex w-full flex-wrap items-center justify-between gap-3">
                            <button
                                type="button"
                                onClick={() => {
                                    onClearRental();
                                    setOpen(false);
                                }}
                                className="text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200"
                            >
                                Limpar
                            </button>
                            <div className="flex gap-2">
                                <SecondaryButton type="button" onClick={() => setOpen(false)}>
                                    Cancelar
                                </SecondaryButton>
                                <PrimaryButton
                                    type="button"
                                    disabled={draftInvalid}
                                    onClick={() => {
                                        if (draftStart && draftEnd && !draftInvalid) {
                                            onApplyRental(draftStart, draftEnd);
                                        }
                                        setOpen(false);
                                    }}
                                >
                                    Aplicar
                                </PrimaryButton>
                            </div>
                        </div>
                    </FormModalFooter>
                </CompactFormModal>
            )}
        </div>
    );
}
