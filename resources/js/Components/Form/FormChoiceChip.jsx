import Checkbox from '@/Components/Checkbox';
import { resolveFormTone } from '@/config/formVisual';

export default function FormChoiceChip({
    checked,
    onChange,
    label,
    icon = null,
    tone = 'indigo',
    disabled = false,
    title,
}) {
    const visual = resolveFormTone(tone);

    return (
        <label
            title={title}
            className={`flex items-center gap-2.5 rounded-xl border px-3 py-2.5 text-sm transition ${
                disabled ? 'cursor-not-allowed opacity-80' : 'cursor-pointer'
            } ${
                checked
                    ? `${visual.chip} shadow-sm`
                    : 'border-gray-200 bg-white text-gray-700 hover:border-indigo-200 hover:bg-indigo-50/50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:border-indigo-800 dark:hover:bg-indigo-950/30'
            }`}
        >
            <Checkbox checked={Boolean(checked)} onChange={onChange} disabled={disabled} />
            {icon && <i className={`fa-solid fa-${icon} text-xs opacity-80`} aria-hidden />}
            <span className="font-medium">{label}</span>
        </label>
    );
}
