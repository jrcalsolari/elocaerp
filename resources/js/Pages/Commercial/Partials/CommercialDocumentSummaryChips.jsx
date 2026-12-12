import ListSummaryChips from '@/Components/ListSummaryChips';
import { useStatusCatalog } from '@/Components/StatusBadge';
import { reloadListData } from '@/hooks/useWorkspaceModal';

const chipTones = new Set([
    'red',
    'amber',
    'orange',
    'sky',
    'indigo',
    'green',
    'rose',
    'gray',
    'slate',
    'blue',
]);

function chipTone(color) {
    if (color && chipTones.has(color)) {
        return color;
    }

    return 'gray';
}

export default function CommercialDocumentSummaryChips({
    summary = {},
    filters = {},
    listOnly = ['items', 'filters', 'summary'],
    entityType,
    money = true,
}) {
    const catalog = useStatusCatalog(entityType);
    const options = (catalog.formOptions?.length ? catalog.formOptions : catalog.options) ?? [];
    const activeCard = filters.summary_card ?? null;

    const applyCard = (key) => {
        reloadListData(
            {
                ...filters,
                summary_card: activeCard === key ? null : key,
                page: 1,
            },
            listOnly,
        );
    };

    const items = options.map((option) => {
        const key = option.value ?? option.key;
        const data = summary[key] ?? { count: 0, total: 0 };

        return {
            key,
            label: option.label ?? catalog.labels?.[key] ?? key,
            tone: chipTone(catalog.tones?.[key] ?? option.color),
            money,
            value: money ? data.total : data.count,
            count: data.count,
            active: activeCard === key,
            onClick: () => applyCard(key),
        };
    });

    return <ListSummaryChips items={items} />;
}
