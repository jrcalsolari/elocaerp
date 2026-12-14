import EntityRelationField from '@/Components/Form/EntityRelationField';
import { getOptionLabel, getOptionValue, resolveEntityRelation } from '@/config/entityRelations';
import { useEffect, useRef, useState } from 'react';

function selectedLabel(item) {
    if (item.displayValue) {
        return item.displayValue;
    }

    if (item.value === '' || item.value === null || item.value === undefined) {
        return null;
    }

    const relation = resolveEntityRelation(item.relationKey);
    const match = (item.options ?? []).find(
        (option) => String(getOptionValue(option, relation)) === String(item.value),
    );

    return match ? getOptionLabel(match, relation) : null;
}

function ContextChip({ item, open, onToggle, onClose }) {
    const containerRef = useRef(null);
    const label = selectedLabel(item);
    const hasError = Boolean(item.error);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const handleKey = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        document.addEventListener('keydown', handleKey);

        return () => document.removeEventListener('keydown', handleKey);
    }, [open, onClose]);

    const tone = hasError
        ? 'border-rose-300 bg-rose-50 text-rose-800 dark:border-rose-700 dark:bg-rose-950/50 dark:text-rose-200'
        : item.notice
            ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200'
            : open
            ? 'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200'
            : 'border-gray-200 bg-white text-gray-700 hover:border-gray-300 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800';

    return (
        <div ref={containerRef} className="relative" data-context-chip={item.key}>
            <button
                type="button"
                id={item.id ?? item.key}
                onClick={onToggle}
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-label={`${item.label}: ${label ?? 'não definido'}`}
                data-field-error={hasError ? 'true' : undefined}
                className={`inline-flex max-w-[16rem] items-center gap-2 rounded-full border px-3 py-1.5 text-sm shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 ${tone}`}
            >
                {item.icon && <i className={`fa-solid fa-${item.icon} text-xs opacity-70`} aria-hidden />}
                <span className="text-xs font-medium uppercase tracking-wide opacity-60">{item.label}</span>
                <span className="truncate font-medium">{label ?? item.emptyLabel ?? 'Selecionar'}</span>
                <i className="fa-solid fa-chevron-down text-[10px] opacity-60" aria-hidden />
            </button>

            {open && (
                <>
                    <div className="fixed inset-0 z-40" onClick={onClose} aria-hidden />
                    <div
                        role="dialog"
                        aria-label={item.label}
                        className="absolute left-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-gray-200 bg-white p-3 shadow-lg dark:border-gray-700 dark:bg-gray-900"
                    >
                        <p className="mb-2 text-xs font-semibold text-gray-600 dark:text-gray-300">{item.label}</p>
                        <EntityRelationField
                            relationKey={item.relationKey}
                            value={item.value ?? ''}
                            onChange={(value) => {
                                item.onChange(value);
                                onClose();
                            }}
                            options={item.options}
                            allowEmpty={item.allowEmpty ?? false}
                            emptyLabel={item.emptyLabel ?? null}
                            placeholder={item.placeholder}
                            hasError={hasError}
                        />
                        {item.hint && <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">{item.hint}</p>}
                        {hasError && <p className="mt-2 text-xs text-rose-600 dark:text-rose-400">{item.error}</p>}
                    </div>
                </>
            )}
        </div>
    );
}

/**
 * Barra de contexto (§17.2): primeira decisão da tela — filial, depósito, tabela de preço.
 * Sempre visível (create e edit), compacta em chips; clicar abre o seletor.
 *
 * @param {{ items: Array<{
 *   key: string, label: string, icon?: string, relationKey: string,
 *   value: any, options: any[], onChange: (value: any) => void,
 *   error?: string, hidden?: boolean, allowEmpty?: boolean,
 *   displayValue?: string, emptyLabel?: string, placeholder?: string, hint?: string, notice?: string, id?: string,
 * }>, className?: string }} props
 */
export default function FormContextBar({ items = [], className = '' }) {
    const [openKey, setOpenKey] = useState(null);
    const visible = items.filter((item) => item && !item.hidden);

    useEffect(() => {
        const errored = visible.find((item) => item.error);

        if (errored) {
            setOpenKey(errored.key);
        }
        // Abre automaticamente só quando o conjunto de erros muda.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [visible.map((item) => (item.error ? item.key : '')).join('|')]);

    if (visible.length === 0) {
        return null;
    }

    const notices = visible.filter((item) => item.notice);

    return (
        <div className={className} data-form-context-bar="true" data-tour-section="contexto">
            <div className="flex flex-wrap items-center gap-2">
                {visible.map((item) => (
                    <ContextChip
                        key={item.key}
                        item={item}
                        open={openKey === item.key}
                        onToggle={() => setOpenKey((current) => (current === item.key ? null : item.key))}
                        onClose={() => setOpenKey(null)}
                    />
                ))}
            </div>
            {notices.map((item) => (
                <p
                    key={`${item.key}-notice`}
                    role="status"
                    data-context-notice={item.key}
                    className="mt-2 text-xs text-amber-700 dark:text-amber-300"
                >
                    <i className="fa-solid fa-triangle-exclamation mr-1" aria-hidden />
                    {item.notice}
                </p>
            ))}
        </div>
    );
}
