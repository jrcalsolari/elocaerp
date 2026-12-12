import FormField from '@/Components/Form/FormField';
import { inputClasses, inputErrorClasses } from '@/config/formClasses';
import { forwardRef, useEffect, useId, useImperativeHandle, useRef } from 'react';

/**
 * Campo de texto do kit ERP.
 *
 * Sem `label` renderiza só o `<input>` (uso dentro de FormField/InputLabel próprios).
 * Com `label` (e opcionalmente `hint`, `error`, `span`) já entrega o campo completo com rótulo
 * associado via `htmlFor`, asterisco de obrigatório e mensagem de erro.
 */
export default forwardRef(function TextInput(
    { type = 'text', className = '', isFocused = false, hasError = false, label, hint, error, span, ...props },
    ref,
) {
    const localRef = useRef(null);
    const generatedId = useId();

    useImperativeHandle(ref, () => ({
        focus: () => localRef.current?.focus(),
        select: () => localRef.current?.select(),
    }));

    useEffect(() => {
        if (isFocused) {
            localRef.current?.focus();
        }
    }, [isFocused]);

    const wrapped = Boolean(label || hint || error);
    const id = props.id ?? (wrapped ? generatedId : undefined);
    const invalid = hasError || Boolean(error);

    const input = (
        <input
            {...props}
            id={id}
            type={type}
            aria-invalid={invalid || undefined}
            className={`${inputClasses} ${invalid ? inputErrorClasses : ''} ${className}`}
            ref={localRef}
        />
    );

    if (!wrapped || type === 'hidden') {
        return input;
    }

    return (
        <FormField label={label} htmlFor={id} hint={hint} error={error} required={Boolean(props.required)} span={span ?? 12}>
            {input}
        </FormField>
    );
});
