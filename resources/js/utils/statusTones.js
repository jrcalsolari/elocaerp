export const statusToneClasses = {
    green: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    blue: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
    indigo: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
    red: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    emerald: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
    purple: 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-300',
    gray: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
};

export const statusToneBar = {
    green: 'bg-green-500',
    amber: 'bg-amber-500',
    blue: 'bg-blue-500',
    indigo: 'bg-indigo-500',
    red: 'bg-red-500',
    emerald: 'bg-emerald-500',
    purple: 'bg-violet-500',
    gray: 'bg-gray-400',
};

export const statusToneBorder = {
    green: 'border-l-green-500',
    amber: 'border-l-amber-500',
    blue: 'border-l-blue-500',
    indigo: 'border-l-indigo-500',
    red: 'border-l-red-500',
    emerald: 'border-l-emerald-500',
    purple: 'border-l-violet-500',
    gray: 'border-l-gray-400',
};

export const statusToneSoft = {
    green: 'bg-green-50/80 dark:bg-green-950/30',
    amber: 'bg-amber-50/80 dark:bg-amber-950/30',
    blue: 'bg-blue-50/80 dark:bg-blue-950/30',
    indigo: 'bg-indigo-50/80 dark:bg-indigo-950/30',
    red: 'bg-red-50/80 dark:bg-red-950/30',
    emerald: 'bg-emerald-50/80 dark:bg-emerald-950/30',
    purple: 'bg-violet-50/80 dark:bg-violet-950/30',
    gray: 'bg-gray-50/90 dark:bg-gray-900/40',
};

export function resolveStatusTone(tone) {
    return statusToneClasses[tone] ? tone : 'gray';
}
