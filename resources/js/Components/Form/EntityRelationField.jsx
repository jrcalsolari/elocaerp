import DropdownSelect from '@/Components/Form/DropdownSelect';
import SearchSelect from '@/Components/Form/SearchSelect';
import TextInput from '@/Components/TextInput';
import { useRelationModal } from '@/contexts/RelationModalContext';
import { useState } from 'react';
import {
    entityRelations,
    getOptionLabel,
    getOptionValue,
    resolveEntityRelation,
    resolveRecordId,
} from '@/config/entityRelations';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';
import axios from 'axios';

function relationValue(raw, numericValue) {
    if (raw === '' || raw == null || !numericValue || typeof raw !== 'string' || !/^-?\d+$/.test(raw)) {
        return raw;
    }

    return Number(raw);
}

function RelationInlineButton({ label, icon, disabled, onClick }) {
    return (
        <button
            type="button"
            onMouseDown={(event) => event.preventDefault()}
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            title={label}
            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-gray-400 transition hover:bg-gray-100 hover:text-indigo-600 disabled:cursor-not-allowed disabled:opacity-30 dark:hover:bg-gray-700 dark:hover:text-indigo-400"
        >
            <i className={`fa-solid ${icon} text-xs`} />
        </button>
    );
}

export default function EntityRelationField({
    relationKey,
    value,
    onChange,
    options = [],
    hasError = false,
    allowEmpty = false,
    emptyLabel = null,
    placeholder,
    required = false,
    disabled = false,
    optionsProp = null,
    className = '',
    id,
    numericValue = false,
    onSelectOption = null,
    searchParams = null,
}) {
    const { openCreate, openEdit, loading: relationModalLoading } = useRelationModal();
    const relation = resolveEntityRelation(relationKey);
    const [remembered, setRemembered] = useState([]);
    const canCreate = relation.canCreate !== false;
    const canEdit = relation.canEdit !== false;

    const emitValue = (raw) => {
        if (raw === '' || raw == null) {
            onChange(allowEmpty ? (numericValue ? null : '') : raw ?? '');
            return;
        }

        onChange(relationValue(raw, numericValue));
    };

    const remember = (record) => {
        if (!record || getOptionValue(record, relation) == null) {
            return;
        }

        setRemembered((current) => {
            const id = String(getOptionValue(record, relation));
            const without = current.filter((item) => String(getOptionValue(item, relation)) !== id);

            return [...without, record];
        });
        onSelectOption?.(record);
    };

    const handleCreate = () => {
        if (relationModalLoading) {
            return;
        }
        openCreate(relationKey, {
            optionsProp: optionsProp ?? relation.optionsProp,
            onSaved: (newValue, record) => {
                if (record) {
                    remember(record);
                }
                onChange(relationValue(newValue, numericValue));
            },
        });
    };

    const handleEdit = () => {
        if (relationModalLoading) {
            return;
        }
        const recordId = resolveRecordId(value, [...options, ...remembered], relation);
        if (!recordId) {
            return;
        }
        openEdit(relationKey, recordId, {
            optionsProp: optionsProp ?? relation.optionsProp,
            onSaved: (newValue) => {
                onChange(relationValue(newValue, numericValue));
            },
        });
    };

    const selectValue = value ?? '';
    const mergedOptions = [...options];
    remembered.forEach((record) => {
        const id = String(getOptionValue(record, relation));

        if (!mergedOptions.some((opt) => String(getOptionValue(opt, relation)) === id)) {
            mergedOptions.push(record);
        }
    });
    const recordId = resolveRecordId(selectValue, mergedOptions, relation);
    const hasValue = value !== null && value !== undefined && value !== '';

    if (hasValue && recordId == null && !mergedOptions.some((opt) => String(getOptionValue(opt, relation)) === String(selectValue))) {
        mergedOptions.push({
            [relation.valueKey ?? 'id']: selectValue,
            label: String(selectValue),
        });
    }

    const visibleOptions = allowEmpty
        ? mergedOptions.filter((opt) => {
            const optValue = getOptionValue(opt, relation);
            return optValue !== null && optValue !== undefined && String(optValue) !== '';
        })
        : mergedOptions;

    const actionCount = (canCreate ? 1 : 0) + (canEdit ? 1 : 0);
    const inputPadClass = actionCount === 2 ? '!pr-[4.75rem]' : actionCount === 1 ? '!pr-10' : '';
    const isSearch = Boolean(relation.search && relation.searchEntity);
    const fieldClassName = `min-w-0 ${className}`.trim();

    const endAdornment = actionCount > 0 ? (
        <div className="flex items-center">
            <span className="mx-0.5 h-5 w-px bg-gray-200 dark:bg-gray-600" aria-hidden />
            {canCreate && (
                <RelationInlineButton
                    label={resolveNewEntityLabel(relation.label)}
                    icon="fa-plus"
                    disabled={disabled || relationModalLoading}
                    onClick={handleCreate}
                />
            )}
            {canEdit && (
                <RelationInlineButton
                    label={`Editar ${relation.label.toLowerCase()}`}
                    icon="fa-pen"
                    disabled={disabled || relationModalLoading || !recordId}
                    onClick={handleEdit}
                />
            )}
        </div>
    ) : null;

    if (isSearch) {
        return (
            <SearchSelect
                id={id}
                value={selectValue}
                onChange={emitValue}
                onSelectOption={remember}
                options={mergedOptions}
                placeholder={placeholder}
                hasError={hasError}
                disabled={disabled}
                className={fieldClassName}
                inputClassName={inputPadClass}
                endAdornment={endAdornment}
                getOptionLabel={(opt) => getOptionLabel(opt, relation)}
                getOptionValue={(opt) => getOptionValue(opt, relation)}
                asyncSearch={async (query) => {
                    const { data } = await axios.get(route('api.lookup.search', relation.searchEntity), {
                        params: { ...(searchParams ?? {}), q: query },
                    });

                    return Array.isArray(data) ? data : [];
                }}
            />
        );
    }

    if (options.length === 0) {
        return (
            <div className={`relative ${fieldClassName}`}>
                <TextInput
                    id={id}
                    className={inputPadClass}
                    value={selectValue}
                    onChange={(e) => onChange(e.target.value)}
                    hasError={hasError}
                    disabled={disabled}
                />
                {endAdornment && (
                    <div className="absolute inset-y-0 right-0 z-10 flex items-center pr-1">
                        {endAdornment}
                    </div>
                )}
            </div>
        );
    }

    return (
        <DropdownSelect
            id={id}
            value={selectValue}
            onChange={emitValue}
            options={visibleOptions}
            hasError={hasError}
            disabled={disabled}
            allowEmpty={allowEmpty}
            emptyLabel={emptyLabel}
            required={required}
            className={fieldClassName}
            buttonClassName={inputPadClass}
            endAdornment={endAdornment}
            getOptionLabel={(opt) => getOptionLabel(opt, relation)}
            getOptionValue={(opt) => getOptionValue(opt, relation)}
        />
    );
}

export { entityRelations };
