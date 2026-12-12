/** Classes compartilhadas para campos de formulário (light + dark). */
export const fieldBaseClasses =
    'block w-full rounded-lg border text-sm shadow-sm transition duration-150 px-3 py-2.5 ' +
    'border-gray-300 bg-white text-gray-900 placeholder:text-gray-400 ' +
    'hover:border-indigo-300 ' +
    'focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 ' +
    'dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:placeholder:text-gray-500 ' +
    'dark:hover:border-indigo-500 ' +
    'dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';

export const inputClasses = fieldBaseClasses;

export const inputErrorClasses =
    'border-red-500 hover:border-red-500 focus:border-red-500 focus:ring-red-500/20 ' +
    'dark:border-red-500 dark:hover:border-red-500 dark:focus:border-red-500 dark:focus:ring-red-500/30';

export const selectClasses = fieldBaseClasses;

export const textareaClasses =
    'block w-full rounded-lg border text-sm shadow-sm transition duration-150 px-3 py-2.5 ' +
    'border-gray-300 bg-white text-gray-900 placeholder:text-gray-400 ' +
    'hover:border-indigo-300 ' +
    'focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 ' +
    'dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:placeholder:text-gray-500 ' +
    'dark:hover:border-indigo-500 ' +
    'dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';

export const checkboxClasses =
    'rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 ' +
    'dark:border-gray-600 dark:bg-gray-800 dark:focus:ring-indigo-400';

export const dropdownPanelClasses =
    'z-[400] overflow-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg ' +
    'dark:border-gray-600 dark:bg-gray-800';

export const dropdownEmptyClasses = 'px-3 py-2 text-sm text-gray-500 dark:text-gray-400';

export const SELECT_EMPTY_REQUIRED = 'Selecione';
export const SELECT_EMPTY_OPTIONAL = 'Nenhum(a)';

export function selectEmptyLabel(allowEmpty = false, emptyLabel = null, required = false) {
    if (emptyLabel != null && String(emptyLabel).trim() !== '') {
        return emptyLabel;
    }

    if (required || !allowEmpty) {
        return SELECT_EMPTY_REQUIRED;
    }

    return SELECT_EMPTY_OPTIONAL;
}

export function codedOptionLabel(code, description) {
    const resolvedCode = String(code ?? '').trim();
    const resolvedDescription = String(description ?? '').trim();

    if (resolvedCode && resolvedDescription) {
        return `${resolvedCode} - ${resolvedDescription}`;
    }

    return resolvedDescription || resolvedCode;
}

export function dropdownOptionClassName({ focus = false, selected = false } = {}) {
    return [
        'cursor-pointer px-3 py-2 text-sm leading-snug transition-colors duration-100',
        'hover:bg-indigo-100 hover:text-indigo-950 dark:hover:bg-indigo-600 dark:hover:text-white',
        focus
            ? 'bg-indigo-100 text-indigo-950 dark:bg-indigo-600 dark:text-white'
            : 'text-gray-800 dark:text-gray-100',
        selected ? 'font-medium' : '',
    ].filter(Boolean).join(' ');
}
