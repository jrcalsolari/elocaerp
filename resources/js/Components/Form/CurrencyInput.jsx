import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import TextInput from '@/Components/TextInput';
import { formatCurrencyDisplay, parseCurrencyInput } from '@/utils/formErrors';

function canonicalAmount(value) {
    if (value === '' || value == null) {
        return '';
    }

    const num = Number(value);

    return Number.isNaN(num) ? '' : num.toFixed(2);
}

export default function CurrencyInput({
    value,
    onChange,
    hasError = false,
    className = '',
    size = 'md',
    onFocus,
    onBlur,
    ...props
}) {
    const [editing, setEditing] = useState(false);
    const [draft, setDraft] = useState('');
    const rootRef = useRef(null);
    const selectOnFocus = useRef(false);
    const keepSelection = useRef(false);

    const lastEmitted = useRef(null);

    const emit = (event, raw) => {
        const parsed = parseCurrencyInput(raw);
        lastEmitted.current = canonicalAmount(parsed);
        onChange?.({
            ...event,
            target: { ...event.target, value: parsed },
        });
    };

    /*
     * QA2-COM-034: valor trocado por fora enquanto o campo está em edição (ex.: destino do item muda o preço)
     * atualiza o rascunho; senão o blur devolveria o valor antigo e a linha gravaria outro preço.
     */
    useEffect(() => {
        if (!editing) {
            lastEmitted.current = null;

            return;
        }

        const external = canonicalAmount(value);

        if (lastEmitted.current !== null && external === lastEmitted.current) {
            return;
        }

        if (external !== canonicalAmount(parseCurrencyInput(draft))) {
            setDraft(formatCurrencyDisplay(value));
        }
    }, [value]);

    useLayoutEffect(() => {
        if (!selectOnFocus.current || !editing) {
            return;
        }

        selectOnFocus.current = false;
        rootRef.current?.querySelector('input')?.select();
    }, [editing, draft]);

    const handleFocus = (event) => {
        selectOnFocus.current = true;
        keepSelection.current = true;
        setDraft(formatCurrencyDisplay(value));
        setEditing(true);
        onFocus?.(event);
    };

    const handleMouseUp = (event) => {
        if (keepSelection.current) {
            keepSelection.current = false;
            event.preventDefault();
        }

        props.onMouseUp?.(event);
    };

    const handleChange = (event) => {
        setDraft(event.target.value);
        emit(event, event.target.value);
    };

    const handleBlur = (event) => {
        const parsed = parseCurrencyInput(event.target.value);
        setEditing(false);

        if (parsed !== canonicalAmount(value)) {
            emit(event, event.target.value);
        }

        onBlur?.(event);
    };

    const large = size === 'lg';

    return (
        <div ref={rootRef} className="relative w-full">
            <span className={`pointer-events-none absolute inset-y-0 left-0 flex items-center text-gray-500 dark:text-gray-400 ${large ? 'pl-4 text-base' : 'pl-3 text-sm'}`}>
                R$
            </span>
            <TextInput
                {...props}
                type="text"
                inputMode="decimal"
                className={`${large ? '!py-3 !pl-12 !text-base font-medium tabular-nums' : 'pl-10'} text-right ${className}`}
                value={editing ? draft : formatCurrencyDisplay(value)}
                onFocus={handleFocus}
                onMouseUp={handleMouseUp}
                onChange={handleChange}
                onBlur={handleBlur}
                hasError={hasError}
            />
        </div>
    );
}
