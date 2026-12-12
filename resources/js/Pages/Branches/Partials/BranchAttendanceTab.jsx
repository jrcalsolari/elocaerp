import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import SecondaryButton from '@/Components/SecondaryButton';

const weekdayLabels = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

/** Segunda → domingo. 0 = domingo, 6 = sábado (mesmo índice do Carbon). */
export const attendanceWeekdays = [1, 2, 3, 4, 5, 6, 0];

const defaultActiveWeekdays = new Set([1, 2, 3, 4, 5]);

export function defaultAttendanceWindows() {
    return attendanceWeekdays.map((weekday) => ({
        weekday,
        start_time: '08:00',
        end_time: '18:00',
        active: defaultActiveWeekdays.has(weekday),
    }));
}

export function mergeAttendanceWindows(existing = []) {
    if (!existing?.length) {
        return defaultAttendanceWindows();
    }

    const byDay = new Map(existing.map((window) => [Number(window.weekday), window]));

    return attendanceWeekdays.map((weekday) => {
        const current = byDay.get(weekday);
        if (!current) {
            return {
                weekday,
                start_time: '08:00',
                end_time: '18:00',
                active: false,
            };
        }

        return {
            weekday,
            start_time: String(current.start_time ?? '08:00').slice(0, 5),
            end_time: String(current.end_time ?? '18:00').slice(0, 5),
            active: Boolean(current.active),
        };
    });
}

export function defaultAttendancePayload(existing = null) {
    return {
        timezone: existing?.timezone ?? 'America/Sao_Paulo',
        attendance_24x7: existing?.attendance_24x7 ?? false,
        windows: mergeAttendanceWindows(existing?.windows),
        holidays: existing?.holidays ?? [],
    };
}

export default function BranchAttendanceTab({ attendance, onChange, errors = {} }) {
    const windows = mergeAttendanceWindows(attendance.windows);

    const updateWindow = (index, patch) => {
        const next = windows.map((window, i) => (i === index ? { ...window, ...patch } : window));
        onChange({ ...attendance, windows: next });
    };

    const addHoliday = () => {
        onChange({
            ...attendance,
            holidays: [...attendance.holidays, { date: '', name: '', recurring: false }],
        });
    };

    const updateHoliday = (index, patch) => {
        const holidays = attendance.holidays.map((holiday, i) => (i === index ? { ...holiday, ...patch } : holiday));
        onChange({ ...attendance, holidays });
    };

    const removeHoliday = (index) => {
        onChange({
            ...attendance,
            holidays: attendance.holidays.filter((_, i) => i !== index),
        });
    };

    return (
        <div className="space-y-6">
            <FormGrid>
                <FormField label="Fuso horário" span={6} error={errors['attendance.timezone']}>
                    <Select
                        value={attendance.timezone}
                        onChange={(e) => onChange({ ...attendance, timezone: e.target.value })}
                    >
                        <option value="America/Sao_Paulo">America/Sao_Paulo (Brasília)</option>
                        <option value="America/Manaus">America/Manaus</option>
                        <option value="America/Belem">America/Belem</option>
                        <option value="America/Fortaleza">America/Fortaleza</option>
                    </Select>
                </FormField>
                <div className="col-span-12">
                    <ToggleGroup>
                        <ToggleOption
                            label="Atendimento 24/7"
                            description="SLA conta minutos corridos, sem janela comercial"
                            checked={attendance.attendance_24x7}
                            onChange={(checked) => onChange({ ...attendance, attendance_24x7: checked })}
                        />
                    </ToggleGroup>
                </div>
            </FormGrid>

            {!attendance.attendance_24x7 && (
                <div className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                    <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                        <thead className="bg-gray-50 dark:bg-gray-800/60">
                            <tr>
                                <th className="px-3 py-2 text-left font-medium">Dia</th>
                                <th className="px-3 py-2 text-left font-medium">Ativo</th>
                                <th className="px-3 py-2 text-left font-medium">Início</th>
                                <th className="px-3 py-2 text-left font-medium">Fim</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                            {windows.map((window, index) => (
                                <tr key={window.weekday}>
                                    <td className="px-3 py-2">{weekdayLabels[window.weekday] ?? window.weekday}</td>
                                    <td className="px-3 py-2">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(window.active)}
                                            onChange={(e) => updateWindow(index, { active: e.target.checked })}
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <TextInput
                                            type="time"
                                            className="block w-full"
                                            value={window.start_time}
                                            disabled={!window.active}
                                            onChange={(e) => updateWindow(index, { start_time: e.target.value })}
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <TextInput
                                            type="time"
                                            className="block w-full"
                                            value={window.end_time}
                                            disabled={!window.active}
                                            onChange={(e) => updateWindow(index, { end_time: e.target.value })}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <div>
                <div className="mb-2 flex items-center justify-between gap-2">
                    <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Feriados</h4>
                    <SecondaryButton type="button" onClick={addHoliday}>
                        Adicionar feriado
                    </SecondaryButton>
                </div>
                {attendance.holidays.length === 0 && (
                    <p className="text-sm text-gray-500">Nenhum feriado cadastrado para esta filial.</p>
                )}
                <div className="space-y-2">
                    {attendance.holidays.map((holiday, index) => (
                        <FormGrid key={`holiday-${index}`} className="items-end">
                            <FormField label="Data" span={3}>
                                <TextInput
                                    type="date"
                                    className="block w-full"
                                    value={holiday.date ?? ''}
                                    onChange={(e) => updateHoliday(index, { date: e.target.value })}
                                />
                            </FormField>
                            <FormField label="Nome" span={5}>
                                <TextInput
                                    className="block w-full"
                                    value={holiday.name ?? ''}
                                    onChange={(e) => updateHoliday(index, { name: e.target.value })}
                                />
                            </FormField>
                            <FormField label="Recorrente" span={2}>
                                <label className="inline-flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(holiday.recurring)}
                                        onChange={(e) => updateHoliday(index, { recurring: e.target.checked })}
                                    />
                                    Anual
                                </label>
                            </FormField>
                            <div className="col-span-2 pb-1">
                                <SecondaryButton type="button" onClick={() => removeHoliday(index)}>
                                    Remover
                                </SecondaryButton>
                            </div>
                        </FormGrid>
                    ))}
                </div>
            </div>
        </div>
    );
}
