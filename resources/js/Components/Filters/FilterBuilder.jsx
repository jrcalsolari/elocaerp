import FilterPanel from '@/Components/Filters/FilterPanel';

export default function FilterBuilder({
    value = '',
    schema,
    fieldLabels = {},
    onChange,
    onApply,
}) {
    return (
        <FilterPanel
            schema={schema}
            fieldLabels={fieldLabels}
            value={value}
            onChange={onChange}
            onApply={onApply}
        />
    );
}
