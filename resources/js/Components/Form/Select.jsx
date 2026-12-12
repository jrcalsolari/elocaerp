import { selectClasses, inputErrorClasses, selectEmptyLabel } from '@/config/formClasses';
import { Children, isValidElement } from 'react';

function hasEmptyOption(children) {
    let found = false;

    Children.forEach(children, (child) => {
        if (!isValidElement(child)) {
            return;
        }

        if (child.type === 'option' && String(child.props.value ?? '') === '') {
            found = true;
        }
    });

    return found;
}

export default function Select({
    id,
    value,
    onChange,
    children,
    options = null,
    className = '',
    hasError = false,
    allowEmpty = false,
    required = false,
    emptyLabel = null,
    ...props
}) {
    const resolvedEmptyLabel = selectEmptyLabel(allowEmpty, emptyLabel, required);
    const optionNodes = Array.isArray(options)
        ? options.map((option) => (
            <option key={String(option.value ?? option.id)} value={option.value ?? option.id}>
                {option.label ?? option.name}
            </option>
        ))
        : children;
    const showEmptyOption = allowEmpty && !hasEmptyOption(optionNodes);

    return (
        <select
            id={id}
            value={value ?? ''}
            onChange={onChange}
            required={required || undefined}
            className={`${selectClasses} ${hasError ? inputErrorClasses : ''} ${className}`}
            aria-invalid={hasError || undefined}
            {...props}
        >
            {showEmptyOption && <option value="">{resolvedEmptyLabel}</option>}
            {optionNodes}
        </select>
    );
}
