import Icon from '@/Components/Icon';

export default function PrimaryButton({
    className = '',
    disabled,
    icon,
    children,
    ...props
}) {
    const iconOnly = Boolean(icon) && (children === undefined || children === null || children === '');

    return (
        <button
            {...props}
            className={
                `inline-flex items-center rounded-lg border border-transparent bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-indigo-500/20 transition duration-150 ease-in-out hover:bg-indigo-500 focus:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 active:bg-indigo-800 ${
                    iconOnly ? 'justify-center' : ''
                } ${disabled && 'opacity-25'} ` + className
            }
            disabled={disabled}
        >
            {icon && <Icon name={icon} className={iconOnly ? 'shrink-0' : 'mr-1.5 shrink-0'} />}
            {children}
        </button>
    );
}
