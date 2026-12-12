import TextInput from '@/Components/TextInput';
import { inputErrorClasses } from '@/config/formClasses';

export const COLOR_PRESETS = [
    '#6B7280',
    '#EF4444',
    '#F97316',
    '#F59E0B',
    '#EAB308',
    '#22C55E',
    '#10B981',
    '#14B8A6',
    '#06B6D4',
    '#3B82F6',
    '#6366F1',
    '#8B5CF6',
    '#A855F7',
    '#EC4899',
    '#0F172A',
    '#0850F2',
];

const TOKEN_TO_HEX = {
    gray: '#6B7280',
    grey: '#6B7280',
    red: '#EF4444',
    orange: '#F97316',
    amber: '#F59E0B',
    yellow: '#EAB308',
    green: '#22C55E',
    emerald: '#10B981',
    teal: '#14B8A6',
    cyan: '#06B6D4',
    blue: '#3B82F6',
    indigo: '#6366F1',
    violet: '#8B5CF6',
    purple: '#A855F7',
    pink: '#EC4899',
    slate: '#0F172A',
};

export function normalizeHexColor(value, fallback = '#3B82F6') {
    const raw = String(value ?? '').trim();

    if (/^#[0-9A-Fa-f]{6}$/.test(raw)) {
        return raw.toUpperCase();
    }

    if (/^#[0-9A-Fa-f]{3}$/.test(raw)) {
        return `#${raw[1]}${raw[1]}${raw[2]}${raw[2]}${raw[3]}${raw[3]}`.toUpperCase();
    }

    return TOKEN_TO_HEX[raw.toLowerCase()] ?? fallback;
}

export default function ColorInput({
    id,
    value,
    onChange,
    hasError = false,
    presets = COLOR_PRESETS,
    className = '',
}) {
    const hex = normalizeHexColor(value);

    const setColor = (next) => {
        onChange?.(normalizeHexColor(next, hex));
    };

    return (
        <div className={className}>
            <div className="flex items-center gap-2">
                <input
                    id={id}
                    type="color"
                    value={hex}
                    onChange={(event) => setColor(event.target.value)}
                    aria-label="Selecionar cor"
                    className={`h-11 w-14 shrink-0 cursor-pointer rounded-lg border p-1 ${
                        hasError ? inputErrorClasses : 'border-gray-300 dark:border-gray-600'
                    }`}
                />
                <TextInput
                    className="block w-full font-mono uppercase"
                    value={hex}
                    maxLength={7}
                    onChange={(event) => {
                        const next = event.target.value.trim();
                        if (next === '' || next.startsWith('#')) {
                            onChange?.(next === '' ? hex : next);
                            return;
                        }
                        onChange?.(`#${next}`);
                    }}
                    onBlur={(event) => setColor(event.target.value)}
                    hasError={hasError}
                    spellCheck={false}
                    autoComplete="off"
                />
            </div>
            <div className="mt-2 flex flex-wrap gap-1.5">
                {presets.map((preset) => {
                    const selected = hex === preset;
                    return (
                        <button
                            key={preset}
                            type="button"
                            title={preset}
                            aria-label={`Cor ${preset}`}
                            aria-pressed={selected}
                            onClick={() => setColor(preset)}
                            className={`h-7 w-7 rounded-full border-2 transition ${
                                selected
                                    ? 'border-indigo-600 ring-2 ring-indigo-500/30 dark:border-indigo-400'
                                    : 'border-white shadow-sm ring-1 ring-gray-200 hover:scale-105 dark:border-gray-800 dark:ring-gray-600'
                            }`}
                            style={{ backgroundColor: preset }}
                        />
                    );
                })}
            </div>
        </div>
    );
}
