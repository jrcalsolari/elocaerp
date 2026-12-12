import { useState } from 'react';
import { resolveFormTone } from '@/config/formVisual';

export default function FormSection({
    title,
    icon = null,
    description = null,
    tone = 'indigo',
    defaultOpen = true,
    collapsible = true,
    dataTourSection = null,
    children,
    className = '',
}) {
    const [open, setOpen] = useState(defaultOpen);
    const visual = resolveFormTone(tone);
    const HeaderTag = collapsible ? 'button' : 'div';

    return (
        <section
            className={`overflow-hidden rounded-xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900 ${className}`}
            {...(dataTourSection ? { 'data-tour-section': dataTourSection } : {})}
        >
            <HeaderTag
                type={collapsible ? 'button' : undefined}
                onClick={collapsible ? () => setOpen((value) => !value) : undefined}
                className={`flex w-full items-center justify-between gap-3 px-4 py-3 text-left ${visual.header} ${
                    collapsible ? 'hover:brightness-[0.99] dark:hover:bg-gray-800/40' : ''
                }`}
            >
                <div className="flex min-w-0 items-center gap-3">
                    <span className={`h-8 w-1 shrink-0 rounded-full ${visual.accent}`} aria-hidden />
                    {icon && (
                        <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${visual.icon}`}>
                            <i className={`fa-solid fa-${icon}`} aria-hidden />
                        </span>
                    )}
                    <div className="min-w-0">
                        <h5 className="text-sm font-semibold text-gray-800 dark:text-gray-100">{title}</h5>
                        {description && (
                            <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{description}</p>
                        )}
                    </div>
                </div>
                {collapsible && (
                    <i
                        className={`fa-solid fa-chevron-${open ? 'up' : 'down'} text-xs text-gray-400`}
                        aria-hidden
                    />
                )}
            </HeaderTag>
            <div className={`border-t border-gray-100 px-4 py-4 dark:border-gray-800 ${open ? '' : 'hidden'}`}>
                {children}
            </div>
        </section>
    );
}
