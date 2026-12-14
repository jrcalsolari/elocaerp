import { useEffect, useState } from 'react';
import { resolveFormTone } from '@/config/formVisual';

const STORAGE_PREFIX = 'form-section:';

function readPersistedOpen(persistKey, fallback) {
    if (!persistKey || typeof window === 'undefined') {
        return fallback;
    }

    try {
        const stored = window.localStorage.getItem(STORAGE_PREFIX + persistKey);

        return stored === null ? fallback : stored === '1';
    } catch {
        return fallback;
    }
}

function writePersistedOpen(persistKey, open) {
    if (!persistKey || typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(STORAGE_PREFIX + persistKey, open ? '1' : '0');
    } catch {
        // localStorage indisponível (modo privado): estado fica só na sessão do componente.
    }
}

/**
 * Bloco visual de formulário.
 *
 * - `summary`: texto mostrado no cabeçalho quando a seção está fechada (resumo dos valores atuais).
 * - `forceOpen`: quando passa a `true`, abre a seção (ex.: erro de validação dentro dela).
 * - `persistKey`: lembra aberta/fechada no localStorage.
 */
export default function FormSection({
    title,
    icon = null,
    description = null,
    summary = null,
    tone = 'indigo',
    defaultOpen = true,
    forceOpen = false,
    persistKey = null,
    collapsible = true,
    dataTourSection = null,
    children,
    className = '',
}) {
    const [open, setOpen] = useState(() => readPersistedOpen(persistKey, defaultOpen));
    const visual = resolveFormTone(tone);
    const HeaderTag = collapsible ? 'button' : 'div';
    const isOpen = !collapsible || open;

    useEffect(() => {
        if (forceOpen) {
            setOpen(true);
        }
    }, [forceOpen]);

    const toggle = () => {
        setOpen((value) => {
            writePersistedOpen(persistKey, !value);

            return !value;
        });
    };

    const subtitle = !isOpen && summary ? summary : description;

    return (
        <section
            className={`overflow-hidden rounded-xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900 ${className}`}
            {...(dataTourSection ? { 'data-tour-section': dataTourSection } : {})}
        >
            <HeaderTag
                type={collapsible ? 'button' : undefined}
                onClick={collapsible ? toggle : undefined}
                aria-expanded={collapsible ? isOpen : undefined}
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
                        {subtitle && (
                            <p
                                className={`mt-0.5 truncate text-xs ${
                                    !isOpen && summary
                                        ? 'text-gray-600 dark:text-gray-300'
                                        : 'text-gray-500 dark:text-gray-400'
                                }`}
                                data-section-summary={!isOpen && summary ? 'true' : undefined}
                            >
                                {subtitle}
                            </p>
                        )}
                    </div>
                </div>
                {collapsible && (
                    <i
                        className={`fa-solid fa-chevron-${isOpen ? 'up' : 'down'} text-xs text-gray-400`}
                        aria-hidden
                    />
                )}
            </HeaderTag>
            <div className={`border-t border-gray-100 px-4 py-4 dark:border-gray-800 ${isOpen ? '' : 'hidden'}`}>
                {children}
            </div>
        </section>
    );
}
